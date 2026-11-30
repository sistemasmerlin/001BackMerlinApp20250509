<?php

namespace App\Services\MercadoLibre;

use App\Models\MeliCuenta;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

// Todo lo que toca los tokens de Mercado Libre vive aquí.
// El canje y el refresco comparten reglas delicadas (el refresh_token es de un solo
// uso, ambos tokens se escriben juntos) y tenerlas repetidas en el controlador y en
// el comando de consola era la forma segura de que se desincronizaran.
class Autorizador
{
    /**
     * URL a la que se manda al vendedor para que autorice la aplicación.
     */
    public function urlDeAutorizacion(string $state): string
    {
        return config('services.mercadolibre.auth_url').'?'.http_build_query([
            'response_type' => 'code',
            'client_id' => config('services.mercadolibre.app_id'),
            'redirect_uri' => config('services.mercadolibre.redirect_uri'),
            'state' => $state,
        ]);
    }

    /**
     * Canjea el code de un solo uso por los tokens y deja la cuenta conectada.
     *
     * @throws RuntimeException si MELI rechaza el code
     */
    public function canjearCode(string $code, ?int $conectadoPor = null): MeliCuenta
    {
        $datos = $this->pedirToken([
            'grant_type' => 'authorization_code',
            'code' => $code,
            // Idéntico al enviado al autorizar o MELI responde invalid_grant.
            'redirect_uri' => config('services.mercadolibre.redirect_uri'),
        ]);

        $cuenta = $this->guardar($datos, $conectadoPor);

        // Una llamada a /users/me confirma que el token sirve de verdad y de paso
        // trae el nickname para que la pantalla de conexión no muestre solo un número.
        $this->completarDatosDelVendedor($cuenta);

        Log::info('MELI: cuenta conectada', ['seller_id' => $cuenta->seller_id]);

        return $cuenta;
    }

    /**
     * Renueva el access_token de una cuenta.
     *
     * El lock evita el escenario que rompe estas integraciones: dos jobs detectan el
     * token vencido a la vez, ambos refrescan, y el segundo invalida el refresh_token
     * que acababa de guardar el primero. La segunda comprobación dentro del lock evita
     * además el refresco redundante del que llegó tarde.
     *
     * @throws RuntimeException si el refresh_token ya no sirve
     */
    public function refrescar(MeliCuenta $cuenta): MeliCuenta
    {
        return Cache::lock('meli:refresh:'.$cuenta->seller_id, 15)->block(10, function () use ($cuenta) {
            $cuenta->refresh();

            if (! $cuenta->necesitaRefresco()) {
                return $cuenta;
            }

            try {
                $datos = $this->pedirToken([
                    'grant_type' => 'refresh_token',
                    'refresh_token' => $cuenta->refresh_token,
                ]);
            } catch (RuntimeException $e) {
                // Un refresh rechazado no se reintenta: el token es de un solo uso y ya
                // no hay forma de recuperarlo sin que un humano vuelva a autorizar.
                $cuenta->marcarParaReautorizar($e->getMessage());

                throw $e;
            }

            Log::info('MELI: token renovado', ['seller_id' => $cuenta->seller_id]);

            return $this->guardar($datos, $cuenta->conectado_por);
        });
    }

    /**
     * Llamada al endpoint de tokens. Devuelve el cuerpo ya decodificado.
     *
     * @param  array<string, string>  $parametros
     * @return array<string, mixed>
     *
     * @throws RuntimeException
     */
    private function pedirToken(array $parametros): array
    {
        $respuesta = Http::asForm()
            ->acceptJson()
            ->post(config('services.mercadolibre.api_url').'/oauth/token', array_merge([
                'client_id' => config('services.mercadolibre.app_id'),
                'client_secret' => config('services.mercadolibre.secret_key'),
            ], $parametros));

        if ($respuesta->failed()) {
            // El cuerpo del error trae el motivo (invalid_grant, invalid_client...) y
            // nunca el token, así que es seguro registrarlo completo.
            Log::error('MELI: el endpoint de tokens rechazó la petición', [
                'grant_type' => $parametros['grant_type'],
                'status' => $respuesta->status(),
                'body' => $respuesta->json(),
            ]);

            throw new RuntimeException(
                'Mercado Libre rechazó la petición de token: '
                .($respuesta->json('error') ?? 'HTTP '.$respuesta->status())
                .' — '.($respuesta->json('message') ?? $respuesta->json('error_description') ?? 'sin detalle')
            );
        }

        return $respuesta->json();
    }

    /**
     * Crea o actualiza la cuenta con los tokens recién emitidos.
     *
     * Los dos tokens se escriben siempre juntos. Guardar el access_token y conservar el
     * refresh_token viejo deja la integración muerta en 6 horas, sin más salida que una
     * re-autorización manual.
     *
     * @param  array<string, mixed>  $datos
     */
    private function guardar(array $datos, ?int $conectadoPor): MeliCuenta
    {
        return MeliCuenta::updateOrCreate(
            ['seller_id' => $datos['user_id']],
            [
                'access_token' => $datos['access_token'],
                'refresh_token' => $datos['refresh_token'],
                'expires_at' => now()->addSeconds($datos['expires_in']),
                'scopes' => $datos['scope'] ?? null,
                'estado' => MeliCuenta::ESTADO_ACTIVA,
                'ultimo_error' => null,
                'conectado_por' => $conectadoPor,
            ]
        );
    }

    /**
     * Trae el nickname del vendedor. Si falla no se interrumpe la conexión: es un dato
     * de presentación y el token ya quedó guardado.
     */
    private function completarDatosDelVendedor(MeliCuenta $cuenta): void
    {
        $respuesta = Http::withToken($cuenta->access_token)
            ->acceptJson()
            ->get(config('services.mercadolibre.api_url').'/users/me');

        if ($respuesta->successful()) {
            $cuenta->forceFill(['nickname' => $respuesta->json('nickname')])->save();
        }
    }
}