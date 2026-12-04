<?php

namespace App\Services\Inventario;

use App\Models\SincronizacionCorrida;
use Illuminate\Support\Collection;

// Las filas de una corrida para Pendientes y el detalle de corrida, una por bolsillo.
// Sale del JSON 'detalle' que deja SincronizadorDiario::ejecutar(): cambios, omitidos,
// precios y precios_omitidos. Las corridas anteriores al 13/10/2026 no traen los de precio.
class FilasDeCorrida
{
    /** Bolsillo escrito en esta corrida. No es pendiente: ya quedó en el Historial. */
    public const ESCRITO = 'escrito';

    /** Corrida en simulación: tenía diferencia y no se escribió porque no escribía. */
    public const POR_ESCRIBIR = 'por_escribir';

    /** Se intentó escribir y MELI respondió con error. La próxima corrida lo reintenta. */
    public const ERROR = 'error_escritura';

    public const PAUSADA = SincronizadorDiario::OMITIDO_PAUSADA;

    public const ERP_EN_CERO = SincronizadorDiario::OMITIDO_ERP_EN_CERO;

    /**
     * Precio distinto del calculado que no se escribió: ESCRIBIR_PRECIO_EN_MELI en false o
     * corrida simulada.
     */
    public const PRECIO_DISTINTO = 'precio_distinto';

    /** Precio escrito en esta corrida. Como ESCRITO, no es pendiente. */
    public const PRECIO_ESCRITO = 'precio_escrito';

    public const PRECIO_EN_CERO = SincronizadorDiario::OMITIDO_PRECIO_EN_CERO;

    // Las tres de "Sin emparejar". No salen de la corrida sino del catálogo; se declaran
    // aquí para que Pendientes tenga todas las etiquetas en un solo sitio.
    public const SIN_PUBLICACION = 'sin_publicacion';

    public const SOLO_EXCLUIDAS = 'solo_excluidas';

    public const SIN_REFERENCIA = 'sin_referencia';

    /**
     * Etiqueta de cada motivo, en el orden en que se muestran: primero lo que se puede
     * corregir solo en la próxima corrida, después lo que decide una persona.
     *
     * @var array<string, string>
     */
    public const ETIQUETAS = [
        self::ESCRITO => 'escrito',
        self::PRECIO_ESCRITO => 'precio escrito',
        self::ERROR => 'falló la escritura',
        self::POR_ESCRIBIR => 'por escribir (simulación)',
        self::PAUSADA => 'pausada por el vendedor',
        self::ERP_EN_CERO => 'Merlin en 0',
        self::PRECIO_DISTINTO => 'precio distinto',
        self::PRECIO_EN_CERO => 'precio $0 en Merlin',
        self::SIN_PUBLICACION => 'sin publicación',
        self::SOLO_EXCLUIDAS => 'solo Full o de baja',
        self::SIN_REFERENCIA => 'sin referencia en Merlin',
    ];

    /**
     * Todas las filas de la corrida, escritas incluidas.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public static function de(SincronizacionCorrida $corrida): Collection
    {
        $detalle = $corrida->detalle ?? [];
        $clave = fn (array $f) => (string) ($f['user_product_id'] ?? $f['item_id'] ?? $f['referencia']);

        // Parte de stock: un cambio (se escribió, falló o era simulación) o un omitido.
        $stock = collect($detalle['cambios'] ?? [])
            ->map(fn (array $c) => [
                'referencia' => $c['referencia'],
                'bolsillo' => $c['user_product_id'] ?? null,
                'item_id' => $c['item_id'] ?? null,
                'publicaciones' => (int) ($c['publicaciones'] ?? 1),
                'merlin' => (int) $c['nueva'],
                'ml' => (int) $c['actual'],
                'motivo' => match (true) {
                    isset($c['error']) => self::ERROR,
                    $corrida->simulacion => self::POR_ESCRIBIR,
                    default => self::ESCRITO,
                },
                'error' => $c['error'] ?? null,
            ])
            ->merge(collect($detalle['omitidos'] ?? [])->map(fn (array $o) => [
                'referencia' => $o['referencia'],
                'bolsillo' => $o['user_product_id'] ?? null,
                'item_id' => null,
                'publicaciones' => (int) ($o['publicaciones'] ?? 1),
                'merlin' => (int) $o['erp'],
                'ml' => (int) $o['actual'],
                'motivo' => $o['motivo'],
                'error' => null,
            ]))
            // Ya transformadas, el bolsillo está en 'bolsillo' y no en 'user_product_id': con
            // $clave, dos bolsillos omitidos de la misma referencia se pisaban y el stock no
            // se juntaba con el precio de su bolsillo.
            ->keyBy(fn (array $f) => (string) ($f['bolsillo'] ?? $f['item_id'] ?? $f['referencia']));

        // Parte de precio: por publicación, agrupada por bolsillo. Escrita ('resultado' ok),
        // rechazada ('error') o, sin ninguna de las dos, no escrita.
        $precios = collect($detalle['precios'] ?? [])
            ->map(fn (array $p) => $p + ['motivo' => match (true) {
                isset($p['error']) => self::ERROR,
                ($p['resultado'] ?? null) === 'ok' => self::PRECIO_ESCRITO,
                default => self::PRECIO_DISTINTO,
            }])
            ->merge($detalle['precios_omitidos'] ?? [])
            ->groupBy($clave);

        return $stock->keys()
            ->merge($precios->keys())
            ->unique()
            ->map(function (string $bolsillo) use ($stock, $precios) {
                $s = $stock->get($bolsillo);
                $delBolsillo = $precios->get($bolsillo, collect());
                $itemId = $s['item_id'] ?? $delBolsillo->first()['item_id'] ?? null;
                // El precio que se muestra es el de la publicación de la fila; si otra del
                // mismo bolsillo tiene otro precio va en 'otros_precios'.
                $p = $delBolsillo->firstWhere('item_id', $itemId) ?? $delBolsillo->first();

                return [
                    'referencia' => (string) ($s['referencia'] ?? $p['referencia']),
                    'descripcion' => null,
                    'bolsillo' => $s['bolsillo'] ?? $p['user_product_id'] ?? null,
                    'item_id' => $itemId,
                    'publicaciones' => $s['publicaciones'] ?? $delBolsillo->count(),
                    'stock' => $s ? ['merlin' => $s['merlin'], 'ml' => $s['ml']] : null,
                    'precio' => $p ? [
                        'nuevo' => isset($p['nuevo']) ? (int) $p['nuevo'] : null,
                        'ml' => (int) $p['actual'],
                        'promocion' => $p['promocion'] ?? null,
                    ] : null,
                    'otros_precios' => $delBolsillo
                        ->reject(fn (array $x) => $x['item_id'] === ($p['item_id'] ?? null))
                        ->map(fn (array $x) => ['item_id' => $x['item_id'], 'ml' => (int) $x['actual']])
                        ->values()
                        ->all(),
                    'motivos' => collect([$s['motivo'] ?? null])
                        ->merge($delBolsillo->pluck('motivo'))
                        ->filter()
                        ->unique()
                        ->values()
                        ->all(),
                    'error' => $s['error'] ?? $delBolsillo->first(fn (array $x) => isset($x['error']))['error'] ?? null,
                    // Todas las publicaciones del bolsillo con diferencia de precio quedaron
                    // escritas: Pendientes quita la parte de precio, como con el stock escrito.
                    'precio_escrito' => $delBolsillo->isNotEmpty()
                        && $delBolsillo->every(fn (array $x) => $x['motivo'] === self::PRECIO_ESCRITO),
                ];
            })
            ->values();
    }

    /**
     * Solo lo que sigue sin cuadrar: se quita lo escrito.
     *
     * Un bolsillo escrito en stock pero con el precio distinto se queda, sin la parte de
     * stock: esa ya está resuelta y en el Historial.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public static function pendientesDe(SincronizacionCorrida $corrida): Collection
    {
        return self::de($corrida)
            ->map(function (array $fila) {
                if (in_array(self::ESCRITO, $fila['motivos'], true)) {
                    $fila['stock'] = null;
                }

                // Lo mismo con el precio, salvo que otra publicación del bolsillo siga distinta.
                if ($fila['precio_escrito']) {
                    $fila['precio'] = null;
                    $fila['otros_precios'] = [];
                }

                $fila['motivos'] = array_values(array_diff($fila['motivos'], [self::ESCRITO, self::PRECIO_ESCRITO]));

                return $fila;
            })
            ->filter(fn (array $fila) => $fila['motivos'] !== [])
            ->values();
    }

    /**
     * Orden de las tablas: la mayor diferencia de unidades primero, después la de precio y,
     * a igual diferencia, por referencia para que el orden no cambie entre recargas.
     *
     * @param  Collection<int, array<string, mixed>>  $filas
     * @return Collection<int, array<string, mixed>>
     */
    public static function ordenar(Collection $filas): Collection
    {
        $unidades = fn (array $f) => isset($f['stock']['merlin'], $f['stock']['ml'])
            ? abs($f['stock']['merlin'] - $f['stock']['ml'])
            : 0;
        $precio = fn (array $f) => isset($f['precio']['nuevo'])
            ? abs($f['precio']['nuevo'] - $f['precio']['ml'])
            : 0;

        return $filas->sortBy([
            fn (array $a, array $b) => $unidades($b) <=> $unidades($a),
            fn (array $a, array $b) => $precio($b) <=> $precio($a),
            fn (array $a, array $b) => strcmp($a['referencia'], $b['referencia']),
        ])->values();
    }

    /**
     * Cuántas filas tiene cada motivo, en el orden de ETIQUETAS. Una fila con dos motivos
     * cuenta en los dos.
     *
     * @param  Collection<int, array<string, mixed>>  $filas
     * @return array<string, int>
     */
    public static function conteoPorMotivo(Collection $filas): array
    {
        $conteo = [];

        foreach (array_keys(self::ETIQUETAS) as $motivo) {
            $conteo[$motivo] = $filas->filter(fn (array $f) => in_array($motivo, $f['motivos'], true))->count();
        }

        return $conteo;
    }
}