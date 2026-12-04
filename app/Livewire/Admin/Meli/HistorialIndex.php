<?php
namespace App\Livewire\Admin\Meli;

use App\Models\{InventarioErp, InventarioSincronizacion, MeliPublicacion, SincronizacionCorrida};
use App\Services\Inventario\{FilasDeCorrida, PrecioMeli};
use Illuminate\Support\{Carbon, Collection};
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\{Title, Url, Locked};
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Mercado Libre - Historial')]
class HistorialIndex extends Component
{
    use WithPagination;
    private const POR_PAGINA = 20;
    public function boot(): void { Gate::authorize('inventario.ver'); }
    public function actualizar(): void { Gate::authorize('inventario.ver'); }
    #[Url(except: '')] public string $desde = '';
    #[Url(except: '')] public string $hasta = '';
    #[Url(as: 'referencia', except: '')] public string $busqueda = '';
    #[Url(as: 'corrida', except: '')] public string $numeroCorrida = '';
    #[Url(except: '')] public string $origen = '';
    #[Url(except: '')] public string $resultado = '';
    public function updated($property): void { if (in_array($property, ['desde','hasta','busqueda','numeroCorrida','origen','resultado'], true)) $this->resetPage(); }
    public function limpiarFiltros(): void { $this->reset(['desde','hasta','busqueda','numeroCorrida','origen','resultado']); $this->resetPage(); }
    public function rango(string $tipo): void {
        $hoy = now(config('app.zona_visual') ?: 'America/Bogota');
        [$this->desde, $this->hasta] = match($tipo) {
            'hoy' => [$hoy->toDateString(), $hoy->toDateString()],
            'semana' => [$hoy->copy()->subDays(6)->toDateString(), ''],
            'mes' => [$hoy->copy()->startOfMonth()->toDateString(), ''],
            default => ['', ''],
        };
        $this->resetPage();
    }

    public function render()
    {
        Gate::authorize('inventario.ver');
        $desde = $this->fechaDelFiltro($this->desde);
        $hasta = $this->fechaDelFiltro($this->hasta);

        // Un rango al revés no tiene sentido; se corrige en vez de devolver vacío.
        if ($desde !== null && $hasta !== null && $desde > $hasta) {
            [$desde, $hasta] = [$hasta, $desde];
        }

        $busqueda = trim((string) $this->busqueda);
        // Número de corrida: solo enteros positivos, cualquier otra cosa se ignora.
        $corrida = filter_var($this->numeroCorrida, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
        $origen = in_array($this->origen, ['corridas', 'pruebas'], true) ? $this->origen : '';
        $resultado = in_array($this->resultado, ['ok', 'error'], true) ? $this->resultado : '';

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
            ;

        // Totales del conjunto filtrado, no de la página. Las publicaciones afectadas salen
        // del JSON de cada fila: se leen solo 'detalle' y 'resultado'.
        $delFiltro = InventarioSincronizacion::query()->tap($filtro)->get(['referencia', 'resultado', 'detalle']);

        return view('livewire.admin.meli.historial-index', [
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
    private function fechaDelFiltro(mixed $valor): ?string
    {
        $valor = trim((string) $valor);

        if ($valor === '') {
            return null;
        }

        $fecha = \DateTime::createFromFormat('!Y-m-d', $valor);

        return $fecha && $fecha->format('Y-m-d') === $valor ? $valor : null;
    }

    private function publicacionesDelBolsillo(array $bolsillo): int
    {
        return is_array($bolsillo['publicaciones'] ?? null)
            ? count($bolsillo['publicaciones'])
            : (int) ($bolsillo['publicaciones'] ?? 1);
    }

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
}
