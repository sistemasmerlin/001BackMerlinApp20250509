<?php

namespace App\Services\MercadoLibre\Api;

use App\Models\MeliCuenta;
use App\Services\MercadoLibre\Cliente;
use Illuminate\Support\Facades\Log;
use RuntimeException;

// Base de los servicios de API. Cada recurso (publicaciones,
// usuarios, órdenes) hereda de aquí y expone métodos con nombre propio donde el
// endpoint, el verbo, los parámetros y el token quedan a la vista.
//
// El Cliente sigue debajo ocupándose del 401, el 429 y los reintentos; esta capa solo
// declara QUÉ se llama. La separación existe para que leer un método no obligue a
// entender el manejo de errores.
abstract class RecursoApi
{
    /**
     * ┌───────────────────────────────────────────────────────────────────────┐
     * │  CONTRA QUÉ CUENTA SE OPERA                                           │
     * │                                                                       │
     * │  true  → cuenta real de la tienda (GEES_GLOBAL_SAS_MERLIN)            │
     * │  false → usuario de prueba de Mercado Libre                           │
     * │                                                                       │
     * │  Cambiar esta línea cambia el destino de TODAS las llamadas de TODOS  │
     * │  los servicios que heredan de esta clase.                             │
     * │                                                                       │
     * │  Ojo: Mercado Libre no tiene un host de pruebas. api.mercadolibre.com │
     * │  es el mismo siempre; lo único que cambia es el token, o sea la       │
     * │  cuenta. Por eso el flag conmuta cuenta y no URL.                     │
     * └───────────────────────────────────────────────────────────────────────┘
     */
    protected bool $usarProduccion = true;

    protected Cliente $cliente;

    protected MeliCuenta $cuenta;

    /**
     * @param  MeliCuenta|null  $cuenta  Fuerza una cuenta concreta e ignora el flag.
     *                                   Solo para casos puntuales; lo normal es dejarlo nulo.
     */
    public function __construct(?MeliCuenta $cuenta = null)
    {
        $this->cuenta = $cuenta ?? $this->cuentaDelEntorno();
        $this->cliente = Cliente::para($this->cuenta);
    }

    public function cuenta(): MeliCuenta
    {
        return $this->cuenta;
    }

    public function entorno(): string
    {
        return $this->usarProduccion
            ? MeliCuenta::ENTORNO_PRODUCCION
            : MeliCuenta::ENTORNO_PRUEBAS;
    }

    protected function baseUrl(): string
    {
        return config('services.mercadolibre.api_url');
    }

    protected function cuentaDelEntorno(): MeliCuenta
    {
        $cuenta = MeliCuenta::delEntorno($this->entorno());

        if (! $cuenta) {
            throw new RuntimeException(
                'No hay ninguna cuenta activa de Mercado Libre para el entorno "'.$this->entorno().'". '
                .($this->usarProduccion
                    ? 'Conecta la cuenta real con php artisan meli:conectar.'
                    : 'Crea un usuario de prueba y conéctalo antes de usar $usarProduccion = false.')
            );
        }

        return $cuenta;
    }

    /**
     * Token recortado para los logs. El completo no se imprime nunca: quien lo tenga
     * puede modificar el catálogo de la tienda.
     */
    protected function tokenEnmascarado(): string
    {
        $token = $this->cuenta->access_token;

        return substr($token, 0, 12).'...'.substr($token, -6);
    }

    /**
     * Deja en el log la llamada completa, tal como se envía.
     *
     * @param  array<string, mixed>  $params
     */
    protected function registrar(string $operacion, string $metodo, string $endpoint, array $params = []): void
    {
        Log::debug('MELI '.$operacion, [
            'entorno' => $this->entorno(),
            'seller_id' => $this->cuenta->seller_id,
            'metodo' => $metodo,
            'endpoint' => $this->baseUrl().$endpoint,
            'params' => $params,
            'token' => $this->tokenEnmascarado(),
        ]);
    }
}