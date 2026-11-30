<?php

namespace App\Services\MercadoLibre;

use App\Models\MeliCuenta;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

// Única puerta de salida hacia la API de Mercado Libre.
// Centraliza lo que no se puede olvidar en ninguna llamada: token vigente, un solo
// reintento tras 401, backoff ante 429 y lectura del code individual de cada elemento
// en las respuestas multiget.
class Cliente
{
    /** Máximo de IDs que admite el multiget de /items/bulk. */
    private const LOTE_MULTIGET = 20;

    /** Reintentos ante 429 antes de rendirse. */
    private const INTENTOS_MAXIMOS = 4;

    public function __construct(
        private MeliCuenta $cuenta,
        private Autorizador $autorizador,
    ) {}

    public static function para(MeliCuenta $cuenta): self
    {
        return new self($cuenta, app(Autorizador::class));
    }

    public function cuenta(): MeliCuenta
    {
        return $this->cuenta;
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<mixed>
     */
    public function get(string $ruta, array $query = []): array
    {
        return $this->enviar('get', $ruta, $query)->json();
    }

    /**
     * @param  array<string, mixed>  $datos
     * @param  array<string, string>  $encabezados
     * @return array<mixed>
     */
    public function put(string $ruta, array $datos = [], array $encabezados = []): array
    {
        return $this->enviar('put', $ruta, $datos, $encabezados)->json();
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<mixed>
     */
    public function post(string $ruta, array $datos = []): array
    {
        return $this->enviar('post', $ruta, $datos)->json();
    }

    /**
     * Trae el detalle de varias publicaciones en lotes de 20.
     *
     *   GET https://api.mercadolibre.com/items/bulk?ids=MCO111,MCO222&attributes=id,status_code,error,body.id,body.title
     *
     * La respuesta viene en formato verbose: cada elemento trae su propio status_code.
     * Un ítem puede fallar mientras los otros 19 responden 200, así que el status global
     * no sirve para nada — hay que mirar elemento por elemento. Los que fallen se
     * registran y se descartan en vez de tumbar el lote entero.
     *
     * Tres exigencias del endpoint:
     *   · los atributos del ítem llevan el prefijo body.; sin él MELI los ignora.
     *   · con attributes, MELI omite id, status_code y error si no se piden, así que se
     *     piden siempre.
     *   · el tope es de 20 IDs: con 21 responde 400 "Too many IDs".
     *
     * @param  array<int, string>  $ids
     * @param  array<int, string>  $atributos  Nombres del ítem, sin prefijo: el prefijo body. lo pone este método
     * @return Collection<int, array<string, mixed>>
     */
    public function multiget(array $ids, array $atributos = []): Collection
    {
        return collect($ids)
            ->chunk(self::LOTE_MULTIGET)
            ->flatMap(function (Collection $lote) use ($atributos) {
                $query = ['ids' => $lote->implode(',')];

                if ($atributos !== []) {
                    $query['attributes'] = collect(['id', 'status_code', 'error'])
                        ->merge(collect($atributos)->map(fn (string $atributo) => 'body.'.$atributo))
                        ->implode(',');
                }

                return collect($this->get('/items/bulk', $query))
                    ->filter(function (array $elemento) {
                        if (($elemento['status_code'] ?? 0) === 200) {
                            return true;
                        }

                        Log::warning('MELI: un ítem del multiget falló', [
                            'id' => $elemento['id'] ?? null,
                            'status_code' => $elemento['status_code'] ?? null,
                            'error' => $elemento['error'] ?? null,
                        ]);

                        return false;
                    })
                    ->pluck('body');
            })
            ->values();
    }

    /**
     * Ejecuta la llamada resolviendo token, 401 y 429.
     *
     * @param  array<string, mixed>  $datos
     * @param  array<string, string>  $encabezados
     *
     * @throws RuntimeException
     */
    private function enviar(string $metodo, string $ruta, array $datos = [], array $encabezados = []): Response
    {
        $reintentoTrasRefresco = false;

        for ($intento = 1; $intento <= self::INTENTOS_MAXIMOS; $intento++) {
            $respuesta = Http::withToken($this->tokenVigente())
                ->acceptJson()
                ->withHeaders($encabezados)
                ->{$metodo}(config('services.mercadolibre.api_url').$ruta, $datos);

            if ($respuesta->successful()) {
                return $respuesta;
            }

            // 401 con refresco proactivo activo significa que MELI revocó por su cuenta.
            // Se intenta refrescar una vez; si el segundo 401 llega, la conexión está
            // caída de verdad y hace falta que un humano vuelva a autorizar.
            if ($respuesta->status() === 401 && ! $reintentoTrasRefresco) {
                $reintentoTrasRefresco = true;
                $this->cuenta = $this->autorizador->refrescar($this->cuenta);

                continue;
            }

            if ($respuesta->status() === 401) {
                $this->cuenta->marcarParaReautorizar('MELI devolvió 401 después de refrescar el token.');

                throw new RuntimeException(
                    'La conexión con Mercado Libre dejó de ser válida. Hace falta reconectar la cuenta.'
                );
            }

            // El 429 llega con el cuerpo vacío. El jitter evita que varios jobs que
            // toparon el límite a la vez vuelvan a chocar todos en el mismo instante.
            if ($respuesta->status() === 429 && $intento < self::INTENTOS_MAXIMOS) {
                $espera = (2 ** $intento) + (random_int(0, 1000) / 1000);

                Log::warning('MELI: 429, esperando antes de reintentar', [
                    'seller_id' => $this->cuenta->seller_id,
                    'intento' => $intento,
                    'espera' => $espera,
                ]);

                usleep((int) ($espera * 1_000_000));

                continue;
            }

            throw $this->error($metodo, $ruta, $respuesta);
        }

        throw new RuntimeException('Mercado Libre no respondió tras '.self::INTENTOS_MAXIMOS.' intentos: '.$ruta);
    }

    /**
     * Token listo para usar, refrescado antes de vencer y no cuando MELI ya dijo 401.
     */
    private function tokenVigente(): string
    {
        if (! $this->cuenta->estaActiva()) {
            throw new RuntimeException(
                'La cuenta '.$this->cuenta->seller_id.' está en estado "'.$this->cuenta->estado
                .'". Hay que reconectarla antes de operar.'
            );
        }

        if ($this->cuenta->necesitaRefresco()) {
            $this->cuenta = $this->autorizador->refrescar($this->cuenta);
        }

        return $this->cuenta->access_token;
    }

    private function error(string $metodo, string $ruta, Response $respuesta): RuntimeException
    {
        Log::error('MELI: la API devolvió un error', [
            'metodo' => strtoupper($metodo),
            'ruta' => $ruta,
            'status' => $respuesta->status(),
            'body' => $respuesta->json() ?? $respuesta->body(),
        ]);

        return new RuntimeException(
            'Mercado Libre respondió '.$respuesta->status().' en '.strtoupper($metodo).' '.$ruta
            .': '.($respuesta->json('message') ?? $respuesta->json('error') ?? 'sin detalle')
        );
    }
}