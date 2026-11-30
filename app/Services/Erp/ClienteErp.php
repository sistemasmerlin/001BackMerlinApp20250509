<?php

namespace App\Services\Erp;

use App\Services\Inventario\PrecioMeli;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

// Cliente del API del ERP.
//
// Expone una sola operación útil —inventario()— que resuelve el token por su cuenta:
// quien la llama no tiene que autenticarse antes ni saber que existe un login.
class ClienteErp
{

     
    private const RUTA_LOGIN = '/api/login';

    private const RUTA_INVENTARIO = '/api/productos-tienda';

    /** El inventario completo pesa ~1,4 MB, así que la espera por defecto se queda corta. */
    private const SEGUNDOS_DE_ESPERA = 90;

    /** Clave de caché del token, compartida entre corridas del mismo día. */
    private const CLAVE_TOKEN = 'erp:token';

    /**
     * Inventario de la tienda, normalizado a lo que necesita la sincronización.
     *
     *   GET https://aplicacion.merlinrod.com/api/productos-tienda
     *   Authorization: Bearer 17839|...
     *
     * La respuesta trae mucho más (descripción en HTML, imágenes, atributos): se descarta
     * aquí para que ese peso no se propague al resto del sistema.
     *
     * @return Collection<int, array{referencia: string, nombre: ?string, marca: ?string, marca_atributo: ?string, unidades: int, precio_mas_iva: ?float}>
     */
    public function inventario(): Collection
    {
        $respuesta = Http::withToken($this->token())
            ->acceptJson()
            ->timeout(self::SEGUNDOS_DE_ESPERA)
            ->get($this->urlBase().self::RUTA_INVENTARIO);

        if ($respuesta->failed()) {
            throw new RuntimeException(
                'El API del ERP respondió '.$respuesta->status().' al consultar el inventario: '
                .($respuesta->json('message') ?? 'sin detalle')
            );
        }

        // PASO 1.2 · Merlin Admin: respuesta JSON; se descartan los productos sin referencia.
        $crudo = collect($respuesta->json('data') ?? []);

        // Sin referencia no hay forma de emparejar con Mercado Libre. Hoy no pasa, pero
        // si algún día pasa conviene que quede en el log y no que reviente la corrida.
        [$validos, $sinReferencia] = $crudo->partition(fn (array $p) => filled($p['referencia'] ?? null));

        if ($sinReferencia->isNotEmpty()) {
            Log::warning('ERP: productos sin referencia, se omiten', [
                'cantidad' => $sinReferencia->count(),
                'ids' => $sinReferencia->pluck('id')->take(20)->all(),
            ]);
        }

        Log::info('ERP: inventario consultado', [
            'productos' => $validos->count(),
            'omitidos' => $sinReferencia->count(),
        ]);

        // PASO 1.3 · Merlin Admin: se quedan 6 campos (referencia, nombre, marca, marca del
        // atributo, unidades y precio con IVA); el resto se descarta. 'unidades' sale de
        // 'disponible' y 'referencia' es la llave que cruza con el seller_sku de MELI.
        $productos = $validos->map(fn (array $producto) => [
            'referencia' => trim((string) $producto['referencia']),
            'nombre' => $producto['nombre'] ?? null,
            'marca' => $producto['marca'] ?? null,

            // cambio --- 13/10/2026: valor del atributo MARCA ("CST", "Pirelli", "RINOVA
            // BATTERY"). Es lo que decide si la referencia entra en precio; el campo
            // 'marca' de arriba trae otro dato ("CST TIRES") y no sirve para eso.
            'marca_atributo' => PrecioMeli::marcaDe($producto['atributos'] ?? null),

            'unidades' => (int) ($producto['disponible'] ?? 0),

            // cambio --- 13/10/2026: la llave pasa de precio_marketplace_con_iva a
            // precio_mas_iva, el nombre con que llega. Es el precio real del ERP, con IVA;
            // el de Mercado Libre se calcula aparte (PrecioMeli::calcular) y este cliente
            // no lo conoce.
            'precio_mas_iva' => isset($producto['precio_mas_iva'])
                ? (float) $producto['precio_mas_iva']
                : null,
        ])->values();

        $this->registrarRespuesta($productos);

        return $productos;
    }

    /**
     * Deja en el log lo que trajo Merlin Admin, para poder auditar después qué respondió.
     *
     * cambio --- 01/10/2026: auditoría de la consulta al ERP. Una línea por cada 50
     * productos (424 ≈ 9 líneas) con solo referencia, unidades y precio, en texto compacto
     * para que el log no crezca. Nivel info y no debug: con LOG_LEVEL=info en producción
     * la auditoría tiene que seguir escribiéndose.
     *
     * @param  Collection<int, array<string, mixed>>  $productos
     */
    private function registrarRespuesta(Collection $productos): void
    {
        $productos->chunk(50)->values()->each(function (Collection $lote, int $indice) use ($productos) {
            Log::info('ERP: respuesta de inventario', [
                'lote' => ($indice + 1).'/'.(int) ceil($productos->count() / 50),
                'productos' => $lote->map(fn (array $p) => 'ref='.$p['referencia']
                    .' qty='.$p['unidades']
                    .' $'.($p['precio_mas_iva'] !== null
                        ? number_format($p['precio_mas_iva'], 0, ',', '.')
                        : '—')
                )->values()->all(),
            ]);
        });
    }

    /**
     * Token vigente. Se autentica solo la primera vez y lo reutiliza hasta que vence.
     *
     * El API devuelve expires_at (las 5 am del día siguiente), así que el token se guarda
     * en caché hasta un poco antes de esa hora en vez de pedir uno nuevo en cada llamada.
     */
    public function token(): string
    {
        $guardado = Cache::get(self::CLAVE_TOKEN);

        if (is_string($guardado) && $guardado !== '') {
            return $guardado;
        }

        [$email, $password] = $this->credenciales();

        $respuesta = Http::acceptJson()
            ->timeout(self::SEGUNDOS_DE_ESPERA)
            ->post($this->urlBase().self::RUTA_LOGIN, [
                'email' => $email,
                'password' => $password,
                // El API pide la ubicación del cliente; desde Merlin no hay ninguna.
                'ubicacion' => [
                    'lat' => 0,
                    'lng' => 0,
                    'accuracy' => null,
                    'ciudad' => 'Web',
                    'departamento' => '',
                    'pais' => '',
                ],
            ]);

        if ($respuesta->failed()) {
            // Nunca se registra el cuerpo enviado: lleva la contraseña.
            throw new RuntimeException(
                'El API del ERP rechazó el login ('.$respuesta->status().'): '
                .($respuesta->json('message') ?? 'sin detalle')
            );
        }

        $token = $respuesta->json('token');

        if (! is_string($token) || $token === '') {
            throw new RuntimeException('El API del ERP no devolvió token en la respuesta del login.');
        }

        Cache::put(self::CLAVE_TOKEN, $token, $this->vigencia($respuesta->json('expires_at')));

        return $token;
    }

    /**
     * Olvida el token guardado. Útil si el ERP lo revoca antes de tiempo.
     */
    public function olvidarToken(): void
    {
        Cache::forget(self::CLAVE_TOKEN);
    }

    // la URL y las credenciales se leen de configuración. Si faltan,
    // el error lo dice por su nombre: un 401 del ERP con el .env a medio llenar cuesta
    // media hora de diagnóstico.
    private function urlBase(): string
    {
        return rtrim((string) config('services.merlin_admin.url'), '/');
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function credenciales(): array
    {
        $email = (string) config('services.merlin_admin.email');
        $password = (string) config('services.merlin_admin.password');

        if ($email === '' || $password === '') {
            throw new RuntimeException(
                'Faltan MERLIN_ADMIN_EMAIL o MERLIN_ADMIN_PASSWORD en el .env: sin ellos no se puede leer el inventario de Merlin Admin.'
            );
        }

        return [$email, $password];
    }

    /**
     * Segundos que se conserva el token: hasta 5 minutos antes de su vencimiento, para no
     * quedarse con uno que expira en mitad de una corrida. Si la fecha no viene o ya
     * pasó, se guarda por poco tiempo y la siguiente llamada vuelve a autenticarse.
     */
    private function vigencia(?string $expiraEn): int
    {
        if (blank($expiraEn)) {
            return 300;
        }

        $segundos = now()->diffInSeconds($expiraEn, false) - 300;

        return $segundos > 0 ? (int) $segundos : 300;
    }
}
