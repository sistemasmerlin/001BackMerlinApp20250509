<?php

namespace App\Services\Inventario;

use App\Models\InventarioErp;
use App\Models\InventarioSincronizacion;
use App\Models\MeliPublicacion;
use App\Models\SincronizacionCorrida;
use App\Services\Erp\InventarioSqlServer;
use App\Services\MercadoLibre\Api\Publicaciones;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Throwable;

// La corrida diaria. Lee el inventario del ERP y lo impone en
// Mercado Libre.
//
// Reglas acordadas con el equipo:
//   · El ERP manda. Lo que diga su consulta SQL es lo que queda en MELI, sin topes.
//   · Solo se escribe donde hay diferencia.
//   · Una escritura por BOLSILLO (user_product): las publicaciones sincronizadas entre
//     sí las propaga Mercado Libre, los bolsillos distintos no se hablan.
//   · Full nunca se toca: su stock lo gestiona MELI en su bodega.
//   · Una referencia del ERP que no está publicada se ignora; no se crea nada.
//   · Una publicación cuyo SKU no viene en la consulta se deja como está, pero se cuenta.
//
// La comparación se hace contra el catálogo local, no contra MELI en vivo: la corrida
// refresca el catálogo justo antes (lo hace el comando), y así son ~50 llamadas en vez
// de dos por cada una de las 300 referencias.
class SincronizadorDiario
{
   
    public const ESCRIBIR_EN_MELI = false;

   
    // Desactivado: por ahora solo se actualizan unidades en Mercado Libre.
    public const ESCRIBIR_PRECIO_EN_MELI = false;

    public function __construct(
        private readonly InventarioSqlServer $erp,
        private readonly Publicaciones $meli,
    ) {}

    /**
     * @param  callable(int, int): void|null  $avance  Se llama con (procesadas, total)
     */
    public function ejecutar(
        bool $simular = false,
        string $origen = SincronizacionCorrida::ORIGEN_MANUAL,
        ?int $usuarioId = null,
        ?int $limite = null,
        ?callable $avance = null,
    ): SincronizacionCorrida {
        // La bandera decide; quien llama solo puede pedir simular.
        $aplicar = self::ESCRIBIR_EN_MELI && ! $simular;

        $aplicarPrecio = self::ESCRIBIR_PRECIO_EN_MELI && ! $simular;

        $corrida = SincronizacionCorrida::create([
            'iniciada_at' => now(),
            'origen' => $origen,
            'simulacion' => ! $aplicar,
            'usuario_id' => $usuarioId,
            'entorno' => $this->meli->entorno(),
        ]);

        // PASO 1.1 · Lee el inventario usando la conexión sqlsrv existente.
        try {
            $productos = $this->erp->inventario();
        } catch (Throwable $e) {
            Log::error('Sincronización: no se pudo leer el inventario del ERP', ['error' => $e->getMessage()]);

            $corrida->update([
                'estado' => SincronizacionCorrida::ESTADO_FALLIDA,
                'finalizada_at' => now(),
                'mensaje' => $e->getMessage(),
            ]);

            return $corrida;
        }

        $this->guardarFotoDelErp($productos);

        // Se guardan antes de recortar: el conteo de publicaciones huérfanas tiene que
        // mirar TODO lo que manda el ERP, aunque la corrida se limite para una prueba.
        $referenciasDelErp = $productos->pluck('referencia');

        if ($limite !== null) {
            $productos = $productos->take($limite);
        }

        // PASO 2.4 · Mercado Libre: carga meli_publicaciones agrupado por SKU. A diferencia
        // del ERP, aquí SÍ se lee la tabla (refrescada por meli:catalogo justo antes).
        $publicaciones = $this->publicacionesPorSku();
        $cambios = [];
        // Lo que la regla no deja escribir, con su motivo: sin esto la diferencia seguiría
        // ahí sin que nadie supiera por qué no se corrige.
        $omitidos = [];
        $precios = [];
        $preciosOmitidos = [];
        $preciosConError = 0;
        $totales = [
            'productos_erp' => $productos->count(),
            'referencias_sin_publicacion' => 0,
            'referencias_solo_excluidas' => 0,
            'referencias_sin_cambio' => 0,
            'referencias_con_cambio' => 0,
            'bolsillos_escritos' => 0,
            'bolsillos_con_error' => 0,
        ];

        foreach ($productos as $indice => $producto) {
            $resultado = $this->procesar($producto, $publicaciones, $corrida, $aplicar);

            $totales[$resultado['contador']]++;
            $totales['bolsillos_escritos'] += $resultado['escritos'];
            $totales['bolsillos_con_error'] += $resultado['con_error'];

            if ($resultado['cambios'] !== []) {
                $cambios = array_merge($cambios, $resultado['cambios']);
            }

            if ($resultado['omitidos'] !== []) {
                $omitidos = array_merge($omitidos, $resultado['omitidos']);
            }

            $precio = $this->compararPrecio($producto, $publicaciones);

            // Cada fila vuelve con su 'resultado' (y 'error' si MELI lo rechazó).
            if ($aplicarPrecio && $precio['diferencias'] !== []) {
                $precio['diferencias'] = $this->escribirPrecios($corrida, $producto, $precio['diferencias']);
                $preciosConError += collect($precio['diferencias'])->filter(fn (array $f) => isset($f['error']))->count();
            }

            $precios = array_merge($precios, $precio['diferencias']);
            $preciosOmitidos = array_merge($preciosOmitidos, $precio['omitidos']);

            if ($avance) {
                $avance($indice + 1, $productos->count());
            }
        }

        // Publicaciones vivas en MELI cuyo SKU no aparece en la consulta del ERP. No se tocan;
        // se cuentan para que ecommerce decida si darlas de alta en el ERP o despublicarlas.
        $sinReferenciaEnErp = $publicaciones['sincronizables']->keys()
            ->diff($referenciasDelErp)
            ->count();

        // PASO 3.6 · Sincronización: resumen, cambios y omitidos en sincronizacion_corridas,
        // que es lo que muestra el detalle de corrida y Reportes / Pendientes.
        $corrida->update($totales + [
            'publicaciones_sin_referencia_erp' => $sinReferenciaEnErp,
            // Un precio rechazado también deja la corrida "con errores"; si no, terminaría
            // en ok con precios sin escribir.
            'estado' => $totales['bolsillos_con_error'] > 0 || $preciosConError > 0
                ? SincronizacionCorrida::ESTADO_CON_ERRORES
                : SincronizacionCorrida::ESTADO_OK,
            'finalizada_at' => now(),
            // Las corridas anteriores al 13/10/2026 no traen 'precios' ni 'precios_omitidos'.
            'detalle' => [
                'cambios' => $cambios,
                'omitidos' => $omitidos,
                'precios' => $precios,
                'precios_omitidos' => $preciosOmitidos,
            ],
        ]);

        Log::info('Sincronización terminada', $totales + [
            'bolsillos_omitidos' => count($omitidos),
            'precios_con_diferencia' => count($precios),
            'precios_omitidos' => count($preciosOmitidos),
            'precios_escritos' => collect($precios)->where('resultado', 'ok')->count(),
            'precios_con_error' => $preciosConError,
            'corrida' => $corrida->id,
            'simulacion' => ! $aplicar,
            'simulacion_precio' => ! $aplicarPrecio,
        ]);

        return $corrida->refresh();
    }

    /**
     * Deja en la tabla local la última lectura del ERP.
     *
     * PASO 1.4 · Merlin Admin: copia a inventario_erp para las vistas y el historial. La
     * comparación (PASO 3) NO lee esta tabla: usa $productos, que sigue en memoria.
     *
     * @param  Collection<int, array<string, mixed>>  $productos
     */
    private function guardarFotoDelErp(Collection $productos): void
    {
        foreach ($productos as $producto) {
            InventarioErp::updateOrCreate(
                ['referencia' => $producto['referencia']],
                [
                    'descripcion' => $producto['nombre'],
                    'marca' => $producto['marca'],
                    'unidades' => $producto['unidades'],

                    // precio_mas_iva es el precio real del ERP; precio_meli_calculado, el de
                    // la fórmula, solo para las marcas de PrecioMeli::MARCAS_CON_PRECIO. Nunca
                    // se mezclan.
                    'marca_atributo' => $producto['marca_atributo'],
                    'precio_mas_iva' => $producto['precio_mas_iva'],
                    'precio_meli_calculado' => PrecioMeli::aplicaA($producto['marca_atributo'])
                        ? PrecioMeli::calcular($producto['precio_mas_iva'])
                        : null,

                    'visto_en_erp_at' => now(),
                ]
            );
        }
    }

    /**
     * Publicaciones del catálogo local, agrupadas por SKU.
     *
     * Se devuelven dos mapas: las escribibles y todas. La diferencia entre ambos permite
     * distinguir "esta referencia no está publicada" de "está publicada pero solo en Full".
     *
     * @return array{sincronizables: Collection<string, Collection<int, MeliPublicacion>>, todas: Collection<string, Collection<int, MeliPublicacion>>}
     */
    private function publicacionesPorSku(): array
    {

    //PUNTO 3, SE CARGA EL CATALOGO AGRUPADO POR SKU PARA COMPARARLO CON EL INVENTARIO DEL ERP
        $todas = MeliPublicacion::query()
            ->where('meli_cuenta_id', $this->meli->cuenta()->id)
            ->whereNotNull('seller_sku')
            ->get();

        return [
            'sincronizables' => $todas->where('sincronizable', true)->groupBy('seller_sku'),
            'todas' => $todas->groupBy('seller_sku'),
        ];
    }

    /**
     * Sincroniza una referencia.
     *
     * @param  array<string, mixed>  $producto
     * @param  array{sincronizables: Collection, todas: Collection}  $publicaciones
     * @return array{contador: string, escritos: int, con_error: int, cambios: list<array<string, mixed>>}
     */
    private function procesar(
        array $producto,
        array $publicaciones,
        SincronizacionCorrida $corrida,
        bool $aplicar,
    ): array {
        $referencia = $producto['referencia'];
        $unidades = $producto['unidades'];
        $vacio = ['escritos' => 0, 'con_error' => 0, 'cambios' => [], 'omitidos' => []];

        // PASO 3.1 · Sincronización: cruce referencia del ERP == seller_sku de MELI. Sin
        // publicación se ignora; no se crea nada.
        if (! $publicaciones['sincronizables']->has($referencia)) {
            return $vacio + [
                'contador' => $publicaciones['todas']->has($referencia)
                    // Publicada, pero todo lo suyo está en Full o ya no existe en MELI.
                    ? 'referencias_solo_excluidas'
                    : 'referencias_sin_publicacion',
            ];
        }

        // PASO 3.2 · Sincronización: comparación por bolsillo (user_product), no por
        // publicación: cantidad_meli != unidades del ERP.
        $bolsillos = $publicaciones['sincronizables'][$referencia]->groupBy('user_product_id');
        $conDiferencia = $bolsillos->filter(
            fn (Collection $grupo) => (int) $grupo->first()->cantidad_meli !== $unidades
        );

        // No todo bolsillo con diferencia se escribe. Se separan los
        // que la regla deja fuera, con su motivo (ver puedeRecibirStock()).
        $omitidos = [];
        $aEscribir = collect();

        foreach ($conDiferencia as $userProductId => $grupo) {
            // PASO 3.3 · Sincronización: reglas. Solo activas o pausadas out_of_stock; lo
            // omitido va al reporte con su motivo.
            $permitidas = $grupo->filter(
                fn (MeliPublicacion $p) => self::puedeRecibirStock($p->status, $p->sub_status)
            );

            // El ERP en 0 se escribe: dejar el stock de MELI vendía lo que no hay. MELI la
            // pausa como out_of_stock y se reactiva sola cuando vuelvan unidades. Sin tope
            // de ceros por corrida: mejor no vender que vender sin tener.
            $motivo = match (true) {
                // Todas pausadas a mano (o pausadas sin motivo): alguien decidió que no se
                // venda. Escribirles stock iría contra esa decisión.
                $permitidas->isEmpty() => self::OMITIDO_PAUSADA,
                default => null,
            };

            if ($motivo !== null) {
                $omitidos[] = [
                    'referencia' => $referencia,
                    'user_product_id' => $userProductId,
                    'publicaciones' => $grupo->count(),
                    'actual' => (int) $grupo->first()->cantidad_meli,
                    'erp' => $unidades,
                    'motivo' => $motivo,
                ];

                continue;
            }

            $aEscribir->put($userProductId, $permitidas);
        }

        if ($aEscribir->isEmpty()) {
            return ['omitidos' => $omitidos] + $vacio + ['contador' => 'referencias_sin_cambio'];
        }

        $detalle = [];
        $cambios = [];
        $escritos = 0;
        $conError = 0;

        foreach ($aEscribir as $userProductId => $grupo) {
            // Cualquiera del bolsillo sirve: MELI propaga al resto. Se prefiere una activa
            // para que el log sea más fácil de seguir.
            $destino = $grupo->firstWhere('status', 'active') ?? $grupo->first();
            $actual = (int) $grupo->first()->cantidad_meli;

            $fila = [
                'referencia' => $referencia,
                'user_product_id' => $userProductId,
                'item_id' => $destino->item_id,
                'publicaciones' => $grupo->count(),
                'actual' => $actual,
                'nueva' => $unidades,
            ];

            // PASO 3.4 · Sincronización: llave ESCRIBIR_EN_MELI. En false se reporta y no se
            // escribe.
            if (! $aplicar) {
                $detalle[] = $fila + ['resultado' => 'simulado'];
                $cambios[] = $fila;

                continue;
            }

            // PASO 3.5 · Sincronización: PUT /items/{id}, una escritura por bolsillo y MELI
            // propaga al resto. Un error no detiene la corrida: se cuenta y se sigue.
            try {
                $this->meli->actualizarStock($destino->item_id, $unidades);

                MeliPublicacion::query()
                    ->whereIn('item_id', $grupo->pluck('item_id'))
                    ->update(['cantidad_meli' => $unidades]);

                $escritos++;
                $detalle[] = $fila + ['resultado' => 'ok'];
                $cambios[] = $fila;
            } catch (Throwable $e) {
                $conError++;
                $detalle[] = $fila + ['resultado' => $e->getMessage()];
                $cambios[] = $fila + ['error' => $e->getMessage()];

                Log::error('Sincronización: falló la escritura de un bolsillo', [
                    'referencia' => $referencia,
                    'item_id' => $destino->item_id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        // En simulación no se ensucia el historial: solo queda el detalle de la corrida.
        if ($aplicar) {
            $this->registrar($corrida, $referencia, $unidades, $escritos, $conError, $bolsillos->count(), $detalle, count($omitidos));
        }

        return [
            'contador' => 'referencias_con_cambio',
            'escritos' => $escritos,
            'con_error' => $conError,
            'cambios' => $cambios,
            'omitidos' => $omitidos,
        ];
    }

    /**
     * Compara el precio calculado de una referencia contra el de cada una de sus
     * publicaciones. Las 'diferencias' las escribe escribirPrecios().
     *
     * Reglas acordadas el 13/10/2026:
     *   · Solo las marcas de PrecioMeli::MARCAS_CON_PRECIO. El resto ni se compara.
     *   · Gana el valor de la consulta, sin tope de variación.
     *   · Por PUBLICACIÓN y no por bolsillo: MELI propaga el precio de una propia a su par
     *     de catálogo enlazado, pero entre dos propias del mismo bolsillo no está probado.
     *   · Se omiten Full, pausadas por el vendedor y referencias con el ERP en 0 unidades
     *     (esa se pausa sin stock; no hace falta cambiarle el precio).
     *   · Nunca un precio $0: si el ERP lo manda en 0 y hay unidades, se reporta.
     *
     * @param  array<string, mixed>  $producto
     * @param  array{sincronizables: Collection, todas: Collection}  $publicaciones
     * @return array{diferencias: list<array<string, mixed>>, omitidos: list<array<string, mixed>>}
     */
    private function compararPrecio(array $producto, array $publicaciones): array
    {
        $referencia = $producto['referencia'];
        $resultado = ['diferencias' => [], 'omitidos' => []];

        if (! PrecioMeli::aplicaA($producto['marca_atributo'])
            || ! $publicaciones['sincronizables']->has($referencia)) {
            return $resultado;
        }

        $calculado = PrecioMeli::calcular($producto['precio_mas_iva']);

        foreach ($publicaciones['sincronizables'][$referencia] as $publicacion) {
            // Sin precio en el catálogo local no hay contra qué comparar. Pasa con
            // --sin-catalogo antes del primer refresco que trae precios.
            if ($publicacion->precio_meli === null) {
                continue;
            }

            $enMeli = (int) round((float) $publicacion->precio_meli);

            if ($calculado !== null && $enMeli === $calculado) {
                continue;
            }

            $recibe = self::puedeRecibirStock($publicacion->status, $publicacion->sub_status);

            // Sin precio calculado (ERP en $0) no hay diferencia que mostrar. Solo se
            // reporta el caso que importa: tiene unidades, se vendería, y no se le puede
            // mandar precio. Una pausada o sin unidades en $0 es lo normal y no se lista.
            if ($calculado === null && (! $recibe || $producto['unidades'] === 0)) {
                continue;
            }

            $fila = [
                'referencia' => $referencia,
                'user_product_id' => $publicacion->user_product_id,
                'item_id' => $publicacion->item_id,
                'actual' => $enMeli,
                'nuevo' => $calculado,
                // Lo que ve el comprador mientras dura la promoción; null si no hay.
                'promocion' => $publicacion->precio_promocion_meli !== null
                    ? (int) round((float) $publicacion->precio_promocion_meli)
                    : null,
            ];

            $motivo = match (true) {
                // Alguien la pausó a propósito: no se toca, igual que con el stock. Si
                // pasa a activa, la siguiente corrida ya la compara.
                ! $recibe => self::OMITIDO_PAUSADA,
                $producto['unidades'] === 0 => self::OMITIDO_ERP_EN_CERO,
                $calculado === null => self::OMITIDO_PRECIO_EN_CERO,
                default => null,
            };

            if ($motivo !== null) {
                $resultado['omitidos'][] = $fila + ['motivo' => $motivo];

                continue;
            }

            $resultado['diferencias'][] = $fila;
        }

        return $resultado;
    }

    /**
     * Escribe en Mercado Libre el precio de las publicaciones con diferencia de una
     * referencia, y deja el historial.
     *
     * Una llamada por publicación (ver compararPrecio()). Un error no detiene la corrida:
     * se anota en la fila y se sigue. El catálogo local se actualiza solo con lo que MELI
     * aceptó.
     *
     * Con promoción activa, mañana el catálogo vuelve a traer el regular anterior en
     * original_price y esta publicación se reescribe con el mismo valor. Es lo decidido.
     *
     * @param  array<string, mixed>  $producto
     * @param  list<array<string, mixed>>  $diferencias  Las filas de compararPrecio()
     * @return list<array<string, mixed>>  Las mismas filas, con 'resultado' y, si falló, 'error'
     */
    private function escribirPrecios(SincronizacionCorrida $corrida, array $producto, array $diferencias): array
    {
        $filas = [];

        foreach ($diferencias as $fila) {
            try {
                $this->meli->actualizarPrecio($fila['item_id'], (int) $fila['nuevo']);

                MeliPublicacion::query()
                    ->where('item_id', $fila['item_id'])
                    ->update(['precio_meli' => $fila['nuevo']]);

                $filas[] = $fila + ['resultado' => 'ok'];
            } catch (Throwable $e) {
                // Un 409 en la segunda de un par enlazado suele ser MELI pasándole el precio
                // desde la primera (corrida #18). Si al releer ya es el nuevo, cuenta como
                // escrita.
                if ($this->llegoPorPropagacion($e, $fila)) {
                    MeliPublicacion::query()
                        ->where('item_id', $fila['item_id'])
                        ->update(['precio_meli' => $fila['nuevo']]);

                    $filas[] = $fila + ['resultado' => 'ok', 'propagado' => true];

                    Log::info('Sincronización: precio recibido por propagación desde su publicación enlazada', [
                        'referencia' => $fila['referencia'],
                        'item_id' => $fila['item_id'],
                        'precio' => $fila['nuevo'],
                    ]);

                    continue;
                }

                $filas[] = $fila + ['resultado' => $e->getMessage(), 'error' => $e->getMessage()];

                Log::error('Sincronización: falló la escritura de un precio', [
                    'referencia' => $fila['referencia'],
                    'item_id' => $fila['item_id'],
                    'precio' => $fila['nuevo'],
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $conError = collect($filas)->filter(fn (array $f) => isset($f['error']))->count();
        $escritos = count($filas) - $conError;

        // Un registro aparte del de stock, con las claves que espera el historial
        // (InventarioSincronizacion::precioAntes() y precioDespues()): una entrada por
        // publicación con 'precio_actual' y 'precio_nuevo'. Sin 'nueva', el historial la
        // muestra como cambio de precio y deja las unidades en "—".
        InventarioSincronizacion::create([
            'inventario_erp_id' => InventarioErp::query()->where('referencia', $producto['referencia'])->value('id'),
            'corrida_id' => $corrida->id,
            'referencia' => $producto['referencia'],
            'cantidad' => $producto['unidades'],
            'usuario_id' => $corrida->usuario_id,
            'entorno' => $corrida->entorno,
            'resultado' => match (true) {
                $conError === 0 => InventarioSincronizacion::RESULTADO_OK,
                $escritos === 0 => InventarioSincronizacion::RESULTADO_ERROR,
                default => InventarioSincronizacion::RESULTADO_PARCIAL,
            },
            // Las columnas dicen "bolsillos" porque nacieron con el stock; en un registro de
            // precio cuentan publicaciones.
            'bolsillos_escritos' => $escritos,
            'bolsillos_con_error' => $conError,
            'mensaje' => collect($filas)->pluck('error')->filter()->unique()->implode(' | ') ?: null,
            'detalle' => collect($filas)->map(fn (array $f) => [
                'user_product_id' => $f['user_product_id'],
                'item_id' => $f['item_id'],
                'publicaciones' => 1,
                'precio_actual' => $f['actual'],
                'precio_nuevo' => $f['nuevo'],
                'resultado' => $f['resultado'],
                // true si el precio llegó desde la publicación enlazada tras un 409.
                'propagado' => $f['propagado'] ?? false,
            ])->all(),
        ]);

        return $filas;
    }

    /**
     * ¿Este error es un 409 de una publicación que ya recibió el precio desde su pareja?
     *
     * Solo para 409; cualquier otro código sigue siendo un error. La propagación tarda
     * entre 1 y 8 s, así que se relee hasta 3 veces con 3 s de pausa.
     *
     * El código se lee del mensaje porque el Cliente lanza RuntimeException sin código:
     * "Mercado Libre respondió 409 en PUT /items/…".
     *
     * @param  array<string, mixed>  $fila
     */
    private function llegoPorPropagacion(Throwable $error, array $fila): bool
    {
        if (! str_contains($error->getMessage(), 'respondió 409')) {
            return false;
        }

        for ($intento = 1; $intento <= 3; $intento++) {
            sleep(3);

            if ($this->meli->precioEstandar($fila['item_id']) === (int) $fila['nuevo']) {
                return true;
            }
        }

        return false;
    }

    /** Motivos por los que un bolsillo con diferencia no se escribe. */
    public const OMITIDO_PAUSADA = 'pausada_por_el_vendedor';

    // Solo el precio; el stock escribe el 0. Las corridas anteriores al 16/10/2026 lo
    // traen también en 'omitidos'.
    public const OMITIDO_ERP_EN_CERO = 'erp_en_cero';

    // Solo precio: el ERP manda $0 en una referencia con unidades. Nunca se escribe $0.
    public const OMITIDO_PRECIO_EN_CERO = 'precio_erp_en_cero';

    /**
     * ¿Esta publicación puede recibir stock desde el ERP? Activas y pausadas solo por
     * out_of_stock, que MELI reactiva al llegarles stock.
     *
     * No se escribe en pausadas por el vendedor (paused_by_seller, aunque además estén sin
     * stock): alguien de ecommerce las pausó a propósito. Tampoco en una pausada sin
     * motivo: si no se sabe por qué está pausada, no se toca.
     *
     * Es pública y estática porque meli:probar-escritura aplica la misma regla sobre datos
     * leídos en vivo, donde sub_status llega como arreglo y no como texto separado por comas.
     *
     * @param  array<int, string>|string|null  $subStatus
     */
    public static function puedeRecibirStock(?string $status, array|string|null $subStatus): bool
    {
        if ($status === 'active') {
            return true;
        }

        $motivos = is_array($subStatus)
            ? $subStatus
            : array_filter(array_map('trim', explode(',', (string) $subStatus)));

        return $status === 'paused' && array_values($motivos) === ['out_of_stock'];
    }

    /**
     * @param  list<array<string, mixed>>  $detalle
     */
    private function registrar(
        SincronizacionCorrida $corrida,
        string $referencia,
        int $unidades,
        int $escritos,
        int $conError,
        int $bolsillos,
        array $detalle,
        int $excluidos = 0,
    ): void {
        $inventario = InventarioErp::query()->where('referencia', $referencia)->first();

        InventarioSincronizacion::create([
            'inventario_erp_id' => $inventario?->id,
            'corrida_id' => $corrida->id,
            'referencia' => $referencia,
            'cantidad' => $unidades,
            'usuario_id' => $corrida->usuario_id,
            'entorno' => $corrida->entorno,
            'resultado' => match (true) {
                $conError === 0 => InventarioSincronizacion::RESULTADO_OK,
                $escritos === 0 => InventarioSincronizacion::RESULTADO_ERROR,
                default => InventarioSincronizacion::RESULTADO_PARCIAL,
            },
            'bolsillos_escritos' => $escritos,
            // Los omitidos van a bolsillos_excluidos; si no, contarían como "sin cambio" y
            // el historial diría que coincidían cuando no.
            'bolsillos_sin_cambio' => $bolsillos - $escritos - $conError - $excluidos,
            'bolsillos_excluidos' => $excluidos,
            'bolsillos_con_error' => $conError,
            'mensaje' => collect($detalle)->pluck('resultado')->reject(fn ($r) => $r === 'ok')->unique()->implode(' | ') ?: null,
            'detalle' => $detalle,
        ]);
    }
}