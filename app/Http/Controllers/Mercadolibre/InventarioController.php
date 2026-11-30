<?php

namespace App\Http\Controllers\Mercadolibre;

use App\Http\Controllers\Controller;

use App\Models\InventarioErp;
use App\Models\InventarioSincronizacion;
use App\Models\MeliPublicacion;
use App\Models\SincronizacionCorrida;
use App\Services\Inventario\FilasDeCorrida;
use App\Services\Inventario\PrecioMeli;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class InventarioController extends Controller
{
/** Filas por página. El catálogo del ERP crece sin techo y la tabla se volvía ilegible. */
    private const POR_PAGINA = 20;

    /**
     * Inventario: el catálogo cruzado, referencia por referencia. Reporte puro: sin columna
     * Diferencia, que es la de Pendientes (con dos fuentes los números podían no cuadrar).
     */
    public function index(Request $request): View
    {
        $busqueda = trim((string) $request->query('referencia', ''));
        $marca = trim((string) $request->query('marca', ''));
        $enMl = in_array($request->query('en_ml'), ['con', 'sin'], true) ? $request->query('en_ml') : '';

        $referencias = InventarioErp::query()
            ->with('ultimaSincronizacion')
            // Solo referencia: es lo que el operador tiene a mano y puede contrastar con el ERP.
            // % y _ se escapan: son comodines de LIKE.
            ->when($busqueda !== '', fn ($c) => $c->where('referencia', 'like', '%'.addcslashes($busqueda, '%_\\').'%'))
            ->when($marca !== '', fn ($c) => $c->where('marca', $marca))
            ->when($enMl === 'con', fn ($c) => $c->whereIn('referencia', $this->skusEnMeli()))
            ->when($enMl === 'sin', fn ($c) => $c->whereNotIn('referencia', $this->skusEnMeli()))
            ->orderBy('referencia')
            ->paginate(self::POR_PAGINA)
            ->withQueryString();

        return view('meli.inventario.index', [
            'referencias' => $referencias,
            'busqueda' => $busqueda,
            'marca' => $marca,
            'enMl' => $enMl,
            'marcas' => InventarioErp::query()
                ->whereNotNull('marca')
                ->where('marca', '!=', '')
                ->distinct()
                ->orderBy('marca')
                ->pluck('marca'),
            'enMeli' => $this->resumenDelCatalogo($referencias->pluck('referencia')),

            // El stock y el precio de MELI salen del catálogo local; se muestra la fecha
            // para que nadie lo tome como dato en vivo.
            'catalogoAl' => MeliPublicacion::query()->max('visto_en_meli_at'),
        ]);
    }

    /**
     * Pendientes: lo que sigue sin cuadrar entre Merlin y Mercado Libre, y por qué. Solo lo
     * que alguien tiene que mirar; lo ya escrito está en el Historial.
     *
     * Dos fuentes: lo que no se escribió (errores, omitidos,
     * precios) sale de la última corrida que comparó; lo que no se puede cruzar sale del
     * catálogo, que esa misma corrida refrescó.
     */
    public function pendientes(Request $request): View
    {
        $busqueda = trim((string) $request->query('referencia', ''));

        $corrida = $this->ultimaComparada();
        $masReciente = SincronizacionCorrida::query()->latest('id')->first();

        $todas = ($corrida ? FilasDeCorrida::pendientesDe($corrida) : collect())
            ->merge($this->filasSinEmparejar());

        // Lo escrito (stock o precio) nunca es pendiente; 'por escribir' solo existe tras
        // una simulación.
        $conteo = collect(FilasDeCorrida::conteoPorMotivo($todas))
            ->except([FilasDeCorrida::ESCRITO, FilasDeCorrida::PRECIO_ESCRITO])
            ->reject(fn (int $n, string $m) => $m === FilasDeCorrida::POR_ESCRIBIR && $n === 0)
            ->all();

        $motivo = array_key_exists((string) $request->query('motivo'), $conteo)
            ? (string) $request->query('motivo')
            : null;

        $filas = FilasDeCorrida::ordenar($todas
            ->when($motivo !== null, fn (Collection $c) => $c->filter(fn (array $f) => in_array($motivo, $f['motivos'], true)))
            ->when($busqueda !== '', fn (Collection $c) => $c->filter(
                fn (array $f) => str_contains(mb_strtolower($f['referencia']), mb_strtolower($busqueda))
            )));

        $pagina = $this->paginarColeccion($filas, $request, 'page');

        return view('meli.inventario.pendientes', [
            'corrida' => $corrida,
            // Solo cuando la más reciente no es la que se muestra: hay que decir por qué.
            'masReciente' => $masReciente && $masReciente->id !== $corrida?->id ? $masReciente : null,
            'filas' => $pagina,
            'total' => $todas->count(),
            'conteo' => $conteo,
            'motivo' => $motivo,
            'busqueda' => $busqueda,
            'productos' => InventarioErp::query()
                ->whereIn('referencia', $pagina->pluck('referencia')->unique())
                ->get(['referencia', 'descripcion', 'precio_mas_iva'])
                ->keyBy('referencia'),
            'catalogoAl' => MeliPublicacion::query()->max('visto_en_meli_at'),
        ]);
    }

    /**
     * Ficha de una referencia: lo de Merlin, cada publicación con su bolsillo, estado,
     * stock y precio, lo pendiente y lo que se le ha escrito. Un reclamo llega por una
     * referencia y aquí se entiende sin pasar por tres pantallas.
     *
     * Acepta también un SKU que solo existe en Mercado Libre (sin referencia en Merlin).
     */
    public function ficha(Request $request, string $referencia): View
    {
        $producto = InventarioErp::query()->where('referencia', $referencia)->first();
        $deLaReferencia = MeliPublicacion::query()->where('seller_sku', $referencia)->get();

        abort_if(! $producto && $deLaReferencia->isEmpty(), 404);

        $vigentes = $deLaReferencia->reject(fn (MeliPublicacion $p) => $this->desaparecida($p));
        $sincronizables = $vigentes->where('sincronizable', true);

        // Lo pendiente de la última corrida, más lo que no se puede cruzar.
        $corrida = $this->ultimaComparada();
        $motivos = ($corrida ? FilasDeCorrida::pendientesDe($corrida) : collect())
            ->where('referencia', $referencia)
            ->pluck('motivos')
            ->flatten()
            ->when(! $producto, fn (Collection $c) => $c->push(FilasDeCorrida::SIN_REFERENCIA))
            ->when($producto && $vigentes->isEmpty(), fn (Collection $c) => $c->push(FilasDeCorrida::SIN_PUBLICACION))
            ->when($producto && $vigentes->isNotEmpty() && $sincronizables->isEmpty(), fn (Collection $c) => $c->push(FilasDeCorrida::SOLO_EXCLUIDAS))
            ->unique()
            ->values();

        $aplicaPrecio = $producto !== null && PrecioMeli::aplicaA($producto->marca_atributo);

        return view('meli.inventario.ficha', [
            'referencia' => $referencia,
            'producto' => $producto,
            'motivos' => $motivos,
            'corrida' => $corrida,
            'aplicaPrecio' => $aplicaPrecio,
            'precioFormula' => $aplicaPrecio ? PrecioMeli::calcular($producto->precio_mas_iva) : null,
            'preciosMl' => $sincronizables->pluck('precio_meli')
                ->filter(fn ($p) => $p !== null)
                ->map(fn ($p) => (int) round((float) $p))
                ->unique()
                ->values(),
            'stockMl' => $sincronizables->groupBy('user_product_id')
                ->map(fn (Collection $b) => (int) $b->first()->cantidad_meli)
                ->values(),

            'publicaciones' => MeliPublicacion::query()
                ->where('seller_sku', $referencia)
                ->orderBy('user_product_id')
                ->orderBy('item_id')
                ->paginate(self::POR_PAGINA, ['*'], 'pag_publicaciones')
                ->withQueryString()
                ->fragment('publicaciones'),

            'actualizaciones' => InventarioSincronizacion::query()
                ->where('referencia', $referencia)
                ->with(['usuario', 'corrida.usuario'])
                ->latest('id')
                ->paginate(self::POR_PAGINA, ['*'], 'pag_actualizaciones')
                ->withQueryString()
                ->fragment('actualizaciones'),

            'catalogoAl' => MeliPublicacion::query()->max('visto_en_meli_at'),
        ]);
    }

    /**
     * Historial de actualizaciones en Mercado Libre: qué se actualizó, cuándo y desde dónde.
     *
     * - Una fila por referencia y por actualización. Los bolsillos van dentro de la fila.
     * - Entran las corridas (manual o programada) y las pruebas de meli:probar-escritura:
     *   las dos escribieron en Mercado Libre. Todos los resultados, también parcial y error.
     * - Sin fechas al entrar: todo, lo más reciente primero. Desde/Hasta acotan por días de
     *   Colombia (app.zona_visual), pasados a UTC porque así se guarda created_at;
     *   DATE(created_at) corría el día 5 horas.
     * - Orden: primero la referencia actualizada más recientemente y sus filas juntas, de la
     *   más nueva a la más vieja. Con dos corridas al día una referencia sale dos veces
     *   seguidas; la hora o el filtro de corrida las distingue.
     * - Los atajos de fecha (hoy, 7 días, este mes) los arma la vista con desde/hasta.
     */
    public function historial(Request $request): View
    {
        $desde = $this->fechaDelFiltro($request->query('desde'));
        $hasta = $this->fechaDelFiltro($request->query('hasta'));

        // Un rango al revés no tiene sentido; se corrige en vez de devolver vacío.
        if ($desde !== null && $hasta !== null && $desde > $hasta) {
            [$desde, $hasta] = [$hasta, $desde];
        }

        $busqueda = trim((string) $request->query('referencia', ''));
        // Número de corrida: solo enteros positivos, cualquier otra cosa se ignora.
        $corrida = filter_var($request->query('corrida'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
        $origen = in_array($request->query('origen'), ['corridas', 'pruebas'], true) ? $request->query('origen') : '';
        $resultado = in_array($request->query('resultado'), ['ok', 'error'], true) ? $request->query('resultado') : '';

        $zona = config('app.zona_visual');

        // Columnas calificadas: la consulta principal hace join con la subconsulta.
        $filtro = fn ($consulta) => $consulta
            ->when($desde !== null, fn ($c) => $c->where(
                'inventario_sincronizaciones.created_at', '>=', Carbon::createFromFormat('Y-m-d', $desde, $zona)->startOfDay()->utc()
            ))
            ->when($hasta !== null, fn ($c) => $c->where(
                'inventario_sincronizaciones.created_at', '<=', Carbon::createFromFormat('Y-m-d', $hasta, $zona)->endOfDay()->utc()
            ))
            ->when($busqueda !== '', fn ($c) => $c->where(
                'inventario_sincronizaciones.referencia', 'like', '%'.addcslashes($busqueda, '%_\\').'%'
            ))
            ->when($corrida !== null, fn ($c) => $c->where('inventario_sincronizaciones.corrida_id', $corrida))
            ->when($origen === 'corridas', fn ($c) => $c->whereNotNull('inventario_sincronizaciones.corrida_id'))
            ->when($origen === 'pruebas', fn ($c) => $c->whereNull('inventario_sincronizaciones.corrida_id'))
            ->when($resultado === 'ok', fn ($c) => $c->where('inventario_sincronizaciones.resultado', InventarioSincronizacion::RESULTADO_OK))
            ->when($resultado === 'error', fn ($c) => $c->whereIn('inventario_sincronizaciones.resultado', [
                InventarioSincronizacion::RESULTADO_ERROR,
                InventarioSincronizacion::RESULTADO_PARCIAL,
            ]));

        // La última actualización de cada referencia dentro del filtro: ordena los grupos.
        $ultimaPorReferencia = InventarioSincronizacion::query()
            ->tap($filtro)
            ->selectRaw('referencia, MAX(created_at) AS ultima_at')
            ->groupBy('referencia');

        $filas = InventarioSincronizacion::query()
            ->tap($filtro)
            ->with(['usuario', 'corrida.usuario'])
            ->joinSub($ultimaPorReferencia, 'ultimas', 'ultimas.referencia', '=', 'inventario_sincronizaciones.referencia')
            ->select('inventario_sincronizaciones.*')
            ->orderByDesc('ultimas.ultima_at')
            ->orderBy('inventario_sincronizaciones.referencia')
            ->orderByDesc('inventario_sincronizaciones.created_at')
            ->orderByDesc('inventario_sincronizaciones.id')
            ->paginate(self::POR_PAGINA)
            ->withQueryString();

        // Totales del conjunto filtrado, no de la página. Las publicaciones afectadas salen
        // del JSON de cada fila: se leen solo 'detalle' y 'resultado'.
        $delFiltro = InventarioSincronizacion::query()->tap($filtro)->get(['referencia', 'resultado', 'detalle']);

        return view('meli.inventario.historial', [
            'filas' => $filas,
            'desde' => $desde,
            'hasta' => $hasta,
            'busqueda' => $busqueda,
            'corrida' => $corrida,
            'origen' => $origen,
            'resultado' => $resultado,
            'hayFiltro' => $desde !== null || $hasta !== null || $busqueda !== '' || $corrida !== null || $origen !== '' || $resultado !== '',
            'ultima' => $this->ultimaActualizacion(),

            'referencias' => $delFiltro->pluck('referencia')->unique()->count(),
            'publicacionesAfectadas' => $delFiltro->sum(fn (InventarioSincronizacion $s) => $s->bolsillos()
                ->where('resultado', 'ok')
                ->sum(fn (array $b) => $this->publicacionesDelBolsillo($b))),
            'conError' => $delFiltro->filter(fn (InventarioSincronizacion $s) => $s->fallo())->count(),

            // Descripción por referencia y no por la relación: inventario_erp_id queda en
            // null si la referencia se borra del inventario.
            'productos' => InventarioErp::query()
                ->whereIn('referencia', $filas->pluck('referencia')->unique())
                ->get(['referencia', 'descripcion'])
                ->keyBy('referencia'),
        ]);
    }

    /**
     * Lo que no se puede cruzar, como filas de Pendientes. Son las dos puntas sueltas del
     * cruce y ninguna se resuelve sola: una referencia sin publicación se ignora en cada corrida, y
     * una publicación sin referencia en el ERP se queda con el stock que tenga.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function filasSinEmparejar(): Collection
    {
        $vigentes = MeliPublicacion::query()
            ->whereNotNull('seller_sku')
            ->get()
            ->reject(fn (MeliPublicacion $p) => $this->desaparecida($p));

        $escribibles = $vigentes->where('sincronizable', true)->pluck('seller_sku')->unique();
        $enMeli = $vigentes->pluck('seller_sku')->unique();
        $erp = InventarioErp::query()->get(['referencia', 'descripcion', 'unidades']);

        // $extra pisa los valores por defecto (item_id, publicaciones, stock).
        $fila = fn (string $referencia, ?string $descripcion, ?int $merlin, array $extra, string $motivo) => array_merge([
            'referencia' => $referencia,
            'descripcion' => $descripcion,
            'bolsillo' => null,
            'item_id' => null,
            'publicaciones' => 0,
            'stock' => ['merlin' => $merlin, 'ml' => null],
            'precio' => null,
            'otros_precios' => [],
            'motivos' => [$motivo],
            'error' => null,
        ], $extra);

        // El ERP la manda pero no existe publicación: no se crea nada, se ignora.
        $sinPublicacion = $erp->whereNotIn('referencia', $enMeli)
            ->map(fn (InventarioErp $p) => $fila($p->referencia, $p->descripcion, $p->unidades, [], FilasDeCorrida::SIN_PUBLICACION));

        // Publicada, pero todo lo suyo está en Full o dado de baja: tampoco se escribe.
        $soloExcluidas = $erp->whereIn('referencia', $enMeli->diff($escribibles))
            ->map(function (InventarioErp $p) use ($fila, $vigentes) {
                $suyas = $vigentes->where('seller_sku', $p->referencia);

                return $fila($p->referencia, $p->descripcion, $p->unidades, [
                    'item_id' => $suyas->first()?->item_id,
                    'publicaciones' => $suyas->count(),
                ], FilasDeCorrida::SOLO_EXCLUIDAS);
            });

        // Vive en MELI y el ERP no la nombra: nadie controla ese stock.
        $sinReferencia = $vigentes->where('sincronizable', true)
            ->whereNotIn('seller_sku', $erp->pluck('referencia'))
            ->groupBy('seller_sku')
            ->map(function (Collection $publicaciones, string $sku) use ($fila) {
                $bolsillos = $publicaciones->groupBy('user_product_id')
                    ->map(fn (Collection $b) => (int) $b->first()->cantidad_meli)
                    ->values();

                return $fila($sku, $publicaciones->first()->titulo, null, [
                    'item_id' => $publicaciones->first()->item_id,
                    'publicaciones' => $publicaciones->count(),
                    'stock' => [
                        'merlin' => null,
                        'ml' => $bolsillos->first(),
                        // Varios bolsillos con stock distinto: uno por bolsillo.
                        'ml_texto' => $bolsillos->implode(' · '),
                    ],
                ], FilasDeCorrida::SIN_REFERENCIA);
            });

        return $sinPublicacion->values()
            ->merge($soloExcluidas->values())
            ->merge($sinReferencia->values());
    }

    /** La última corrida que llegó a comparar (ok o con errores). */
    private function ultimaComparada(): ?SincronizacionCorrida
    {
        return SincronizacionCorrida::query()
            ->whereIn('estado', [SincronizacionCorrida::ESTADO_OK, SincronizacionCorrida::ESTADO_CON_ERRORES])
            ->with('usuario')
            ->latest('id')
            ->first();
    }

    /**
     * meli:catalogo marca así las publicaciones que ya no aparecen en MELI: siguen en la
     * tabla por traza, pero no existen y no deben contar.
     */
    private function desaparecida(MeliPublicacion $publicacion): bool
    {
        return str_starts_with((string) $publicacion->motivo_no_sincronizable, 'Ya no aparece');
    }

    /** SKUs con alguna publicación vigente en MELI. */
    private function skusEnMeli(): Collection
    {
        return MeliPublicacion::query()
            ->whereNotNull('seller_sku')
            ->get(['seller_sku', 'motivo_no_sincronizable'])
            ->reject(fn (MeliPublicacion $p) => $this->desaparecida($p))
            ->pluck('seller_sku')
            ->unique()
            ->values();
    }

    /**
     * Fecha Y-m-d válida del filtro, o null si viene vacía o mal formada. La URL se puede
     * editar a mano: una fecha inválida es "sin fecha", no un error.
     */
    private function fechaDelFiltro(mixed $valor): ?string
    {
        $valor = trim((string) $valor);

        if ($valor === '') {
            return null;
        }

        $fecha = \DateTime::createFromFormat('!Y-m-d', $valor);

        return $fecha && $fecha->format('Y-m-d') === $valor ? $valor : null;
    }

    /**
     * Cuántas publicaciones toca la escritura de un bolsillo.
     *
     * La corrida guarda cuántas publicaciones tiene el bolsillo; la prueba de escritura
     * guarda la lista de ids. Se normaliza a un conteo.
     */
    private function publicacionesDelBolsillo(array $bolsillo): int
    {
        return is_array($bolsillo['publicaciones'] ?? null)
            ? count($bolsillo['publicaciones'])
            : (int) ($bolsillo['publicaciones'] ?? 1);
    }

    /**
     * Resumen de la última tanda de escrituras: "el 18/09 se actualizaron 3 referencias".
     *
     * Una tanda es una corrida (mismo corrida_id) o una ejecución de meli:probar-escritura
     * (mismo 'mensaje', que lleva el lote). Por hora no se puede agrupar: las filas de una
     * misma tanda caen en segundos distintos.
     *
     * @return array{fecha: \Illuminate\Support\Carbon, origen: InventarioSincronizacion, referencias: int, bolsillos: int, publicaciones: int, con_error: int}|null
     */
    private function ultimaActualizacion(): ?array
    {
        $ultima = InventarioSincronizacion::query()->latest('id')->first();

        if (! $ultima) {
            return null;
        }

        $tanda = InventarioSincronizacion::query()
            ->when(
                $ultima->corrida_id !== null,
                fn ($c) => $c->where('corrida_id', $ultima->corrida_id),
                fn ($c) => $c->whereNull('corrida_id')->where('mensaje', $ultima->mensaje),
            )
            ->get(['referencia', 'detalle']);

        $bolsillos = $tanda->flatMap(fn (InventarioSincronizacion $s) => $s->bolsillos());
        $escritos = $bolsillos->where('resultado', 'ok');

        return [
            'fecha' => $ultima->created_at,
            'origen' => $ultima,
            'referencias' => $tanda->pluck('referencia')->unique()->count(),
            'bolsillos' => $escritos->count(),
            'publicaciones' => $escritos->sum(fn (array $b) => $this->publicacionesDelBolsillo($b)),
            'con_error' => $bolsillos->count() - $escritos->count(),
        ];
    }

    /**
     * Pagina una colección que ya está en memoria, con el mismo tamaño que las consultas.
     *
     * Pendientes sale de un JSON y del catálogo agrupado en PHP: no pasa por el query
     * builder, y sin esto se mostraría completo.
     */
    private function paginarColeccion(
        Collection $items,
        Request $request,
        string $nombrePagina,
        ?string $ancla = null,
    ): LengthAwarePaginator {
        $actual = Paginator::resolveCurrentPage($nombrePagina);

        $paginador = new LengthAwarePaginator(
            $items->forPage($actual, self::POR_PAGINA)->values(),
            $items->count(),
            self::POR_PAGINA,
            $actual,
            ['path' => $request->url(), 'pageName' => $nombrePagina],
        );

        $paginador->withQueryString();

        return $ancla ? $paginador->fragment($ancla) : $paginador;
    }

    /**
     * Stock y precio que MELI tiene hoy por referencia, según el catálogo local.
     *
     * @param  Collection<int, string>  $referencias
     * @return array<string, array{publicaciones: int, bolsillos: list<int>, precios: list<int>, full: int|null}>
     */
    private function resumenDelCatalogo(Collection $referencias): array
    {
        return MeliPublicacion::query()
            ->whereIn('seller_sku', $referencias)
            ->get()
            ->groupBy('seller_sku')
            ->map(function (Collection $publicaciones) {
                $vigentes = $publicaciones->reject(fn (MeliPublicacion $p) => $this->desaparecida($p));
                $propias = $vigentes->where('sincronizable', true);
                $full = $vigentes->filter(fn (MeliPublicacion $p) => $p->esFull());

                return [
                    'publicaciones' => $vigentes->count(),
                    'bolsillos' => $propias->groupBy('user_product_id')
                        ->map(fn (Collection $b) => (int) $b->first()->cantidad_meli)
                        ->values()
                        ->all(),
                    'precios' => $propias->pluck('precio_meli')
                        ->filter(fn ($p) => $p !== null)
                        ->map(fn ($p) => (int) round((float) $p))
                        ->unique()
                        ->values()
                        ->all(),
                    'full' => $full->isEmpty()
                        ? null
                        : (int) $full->groupBy('user_product_id')->sum(fn (Collection $b) => $b->first()->cantidad_meli),
                ];
            })
            ->all();
    }
}
