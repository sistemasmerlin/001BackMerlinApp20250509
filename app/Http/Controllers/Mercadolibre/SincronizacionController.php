<?php

namespace App\Http\Controllers\Mercadolibre;

use App\Http\Controllers\Controller;

use App\Models\InventarioErp;
use App\Models\SincronizacionCorrida;
use App\Services\Inventario\FilasDeCorrida;
use App\Services\Inventario\SincronizadorDiario;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\View\View;

class SincronizacionController extends Controller
{
private const POR_PAGINA = 20;

    // El margen absorbe una corrida programada que arranca unos minutos tarde.
    private const MINUTOS_DE_MARGEN = 15;

    public function index(): View
    {
        // La última que llegó a comparar: una en curso o fallida no tiene totales.
        $ultima = SincronizacionCorrida::query()
            ->whereIn('estado', [SincronizacionCorrida::ESTADO_OK, SincronizacionCorrida::ESTADO_CON_ERRORES])
            ->with('usuario')
            ->latest('id')
            ->first();

        $masReciente = SincronizacionCorrida::query()->latest('id')->first();

        // "Coinciden" sin las referencias cuyas diferencias quedaron todas omitidas: el
        // contador de la corrida las suma a "sin cambio" porque no hubo nada que escribir.
        $omitidos = collect($ultima?->detalle['omitidos'] ?? []);
        $soloOmitidas = $omitidos->pluck('referencia')->unique()
            ->diff(collect($ultima?->detalle['cambios'] ?? [])->pluck('referencia')->unique())
            ->count();

        return view('meli.sincronizacion.index', [
            'ultima' => $ultima,
            // Solo cuando la más reciente no es la que se muestra (en curso o fallida).
            'masReciente' => $masReciente && $masReciente->id !== $ultima?->id ? $masReciente : null,
            'omitidos' => $omitidos->count(),
            'coinciden' => $ultima ? $ultima->referencias_sin_cambio - $soloOmitidas : 0,
            'proxima' => $this->proximaProgramada(),
            'programadaDeHoy' => $this->programadaDeHoy(),
            'corridaEnCurso' => $this->corridaEnCurso() !== null,

            // Qué escribe hoy. Se lee de las constantes y no se escribe a mano en ningún
            // lado: el CLAUDE.md llegó a decir false con el código en true.
            'escribeStock' => SincronizadorDiario::ESCRIBIR_EN_MELI,
            'escribePrecio' => SincronizadorDiario::ESCRIBIR_PRECIO_EN_MELI,

            'corridas' => SincronizacionCorrida::query()
                ->with('usuario')
                ->latest('id')
                ->paginate(self::POR_PAGINA)
                ->withQueryString(),
        ]);
    }

    /**
     * Detalle de una corrida: la foto completa, con lo escrito, lo omitido y los errores.
     * De cualquier corrida, no solo la última: así se ven las diferencias de días pasados.
     */
    public function show(Request $request, SincronizacionCorrida $corrida): View
    {
        $busqueda = trim((string) $request->query('referencia', ''));
        $todas = FilasDeCorrida::de($corrida);
        $conteo = FilasDeCorrida::conteoPorMotivo($todas);
        $motivo = array_key_exists((string) $request->query('motivo'), FilasDeCorrida::ETIQUETAS)
            ? (string) $request->query('motivo')
            : null;

        $filas = FilasDeCorrida::ordenar($todas
            ->when($motivo !== null, fn (Collection $c) => $c->filter(fn (array $f) => in_array($motivo, $f['motivos'], true)))
            ->when($busqueda !== '', fn (Collection $c) => $c->filter(
                fn (array $f) => str_contains(mb_strtolower($f['referencia']), mb_strtolower($busqueda))
            )));

        $pagina = $this->paginar($filas, $request);

        return view('meli.sincronizacion.show', [
            'corrida' => $corrida->load('usuario'),
            'filas' => $pagina,
            'total' => $todas->count(),
            'conteo' => array_filter($conteo),
            'motivo' => $motivo,
            'busqueda' => $busqueda,
            'productos' => InventarioErp::query()
                ->whereIn('referencia', $pagina->pluck('referencia')->unique())
                ->get(['referencia', 'descripcion', 'precio_mas_iva'])
                ->keyBy('referencia'),
        ]);
    }

    /**
     * Corrida manual, la misma de la tarea programada lanzada a pedido.
     *
     * Corre dentro de la petición: son unas 50 llamadas a MELI y termina en menos de un
     * minuto, así que no justifica una cola ni un proceso aparte. Obedece a
     * ESCRIBIR_EN_MELI y ESCRIBIR_PRECIO_EN_MELI igual que la tarea programada.
     */
    public function ejecutar(Request $request): RedirectResponse
    {
        // Dos corridas a la vez refrescarían el mismo catálogo y dejarían dos reportes
        // cruzados; la segunda no aporta nada.
        if ($this->corridaEnCurso() !== null) {
            return back()->with('error', 'Ya hay una corrida en curso. Espera a que termine y recarga la página.');
        }

        // El max_execution_time del servidor es 120 s; un MELI lento o unos 429 con
        // reintentos pueden estirar la corrida, y cortarla a mitad la dejaría "en curso".
        set_time_limit(300);

        // Se busca la corrida por encima de este id: si el catálogo falla, el comando
        // termina antes de crearla y sin este corte se leería una corrida vieja.
        $ultimaAntes = (int) SincronizacionCorrida::query()->max('id');

        $codigo = Artisan::call('meli:sincronizar', ['--usuario' => $request->user()->id]);

        $corrida = SincronizacionCorrida::query()
            ->where('id', '>', $ultimaAntes)
            ->where('usuario_id', $request->user()->id)
            ->latest('id')
            ->first();

        // Sin corrida nueva o fallida: el fallo fue antes de comparar (catálogo o ERP).
        if (! $corrida || $corrida->estado === SincronizacionCorrida::ESTADO_FALLIDA) {
            return back()->with('error', $corrida?->mensaje
                ?? 'No se pudo completar la corrida. Revisa la conexión con Mercado Libre y el ERP.');
        }

        // Stock y precio por separado: con solo bolsillos, una corrida con precios fallidos
        // decía "con errores: 0 con error".
        $precios = collect($corrida->detalle['precios'] ?? []);
        $preciosEscritos = $precios->where('resultado', 'ok')->count();
        $preciosConError = $precios->filter(fn (array $f) => isset($f['error']))->count();

        $resumen = 'stock: '.$corrida->bolsillos_escritos.' bolsillos escritos, '.$corrida->bolsillos_con_error.' con error'
            .' · precio: '.$preciosEscritos.' publicaciones escritas, '.$preciosConError.' con error';

        if ($codigo !== 0 || $corrida->bolsillos_con_error > 0 || $preciosConError > 0) {
            return back()->with('error', 'Corrida terminada con errores ('.$resumen.'). El detalle queda en la corrida #'.$corrida->id.'.');
        }

        return back()->with('estado', $corrida->simulacion
            ? 'Corrida terminada: '.$corrida->referencias_con_cambio.' con diferencia.'
            : 'Corrida terminada ('.$resumen.').');
    }

    /**
     * La corrida que sigue marcada en curso, si la hay.
     *
     * Solo cuenta si empezó hace menos de 15 minutos: una corrida que el servidor cortó a
     * la mitad se queda "en curso" para siempre y bloquearía el botón.
     */
    private function corridaEnCurso(): ?SincronizacionCorrida
    {
        return SincronizacionCorrida::query()
            ->where('estado', SincronizacionCorrida::ESTADO_EN_CURSO)
            ->where('iniciada_at', '>=', now()->subMinutes(15))
            ->latest('id')
            ->first();
    }

    /**
     * Estado de la corrida programada de hoy, si ya debió ocurrir.
     *
     * Null cuando no hay nada que avisar: todavía no es la hora más el margen, o la
     * corrida existe y comparó. 'faltante' es que no arrancó (casi siempre schedule:run
     * apagado en el servidor); 'fallida' es que arrancó y no pudo leer el ERP o MELI.
     *
     * @return array{estado: 'faltante'|'fallida', corrida: SincronizacionCorrida|null}|null
     */
    private function programadaDeHoy(): ?array
    {
        $ahora = now(config('services.mercadolibre.sincronizacion.zona'));
        $hoyALaHora = $ahora->copy()->setTimeFromTimeString(config('services.mercadolibre.sincronizacion.hora'));

        if ($ahora->lt($hoyALaHora->copy()->addMinutes(self::MINUTOS_DE_MARGEN))) {
            return null;
        }

        // iniciada_at se guarda en UTC; se compara en esa zona.
        $corrida = SincronizacionCorrida::query()
            ->where('origen', SincronizacionCorrida::ORIGEN_PROGRAMADA)
            ->where('iniciada_at', '>=', $hoyALaHora->copy()->utc())
            ->latest('id')
            ->first();

        if (! $corrida) {
            return ['estado' => 'faltante', 'corrida' => null];
        }

        if ($corrida->estado === SincronizacionCorrida::ESTADO_FALLIDA) {
            return ['estado' => 'fallida', 'corrida' => $corrida];
        }

        return null;
    }

    /** La próxima corrida programada, en hora de Colombia: hoy si no ha pasado la hora, si no mañana. */
    private function proximaProgramada(): Carbon
    {
        $ahora = now(config('services.mercadolibre.sincronizacion.zona'));
        $hoy = $ahora->copy()->setTimeFromTimeString(config('services.mercadolibre.sincronizacion.hora'));

        return $ahora->lt($hoy) ? $hoy : $hoy->addDay();
    }

    private function paginar(Collection $filas, Request $request): LengthAwarePaginator
    {
        $actual = Paginator::resolveCurrentPage();

        return (new LengthAwarePaginator(
            $filas->forPage($actual, self::POR_PAGINA)->values(),
            $filas->count(),
            self::POR_PAGINA,
            $actual,
            ['path' => $request->url()],
        ))->withQueryString();
    }
}
