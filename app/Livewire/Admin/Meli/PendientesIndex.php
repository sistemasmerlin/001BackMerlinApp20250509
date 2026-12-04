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

#[Title('Mercado Libre - Pendientes')]
class PendientesIndex extends Component
{
    use WithPagination;
    private const POR_PAGINA = 20;
    public function boot(): void { Gate::authorize('inventario.ver'); }
    public function actualizar(): void { Gate::authorize('inventario.ver'); }
    #[Url(as: 'referencia', except: '')] public string $busqueda = '';
    #[Url(except: '')] public string $motivo = '';
    public function updated($property): void { if (in_array($property, ['busqueda','motivo'], true)) $this->resetPage(); }
    public function filtrarMotivo(string $motivo): void { $this->motivo = $motivo; $this->resetPage(); }
    public function limpiarFiltros(): void { $this->reset(['busqueda','motivo']); $this->resetPage(); }

    public function render()
    {
        Gate::authorize('inventario.ver');
        $busqueda = trim((string) $this->busqueda);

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

        $motivo = array_key_exists((string) $this->motivo, $conteo)
            ? (string) $this->motivo
            : null;

        $filas = FilasDeCorrida::ordenar($todas
            ->when($motivo !== null, fn (Collection $c) => $c->filter(fn (array $f) => in_array($motivo, $f['motivos'], true)))
            ->when($busqueda !== '', fn (Collection $c) => $c->filter(
                fn (array $f) => str_contains(mb_strtolower($f['referencia']), mb_strtolower($busqueda))
            )));

        $pagina = new LengthAwarePaginator($filas->forPage($this->getPage(), 20)->values(), $filas->count(), 20, $this->getPage(), ['path' => route('meli.inventario.pendientes')]);

        return view('livewire.admin.meli.pendientes-index', [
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

    private function ultimaComparada(): ?SincronizacionCorrida
    {
        return SincronizacionCorrida::query()
            ->whereIn('estado', [SincronizacionCorrida::ESTADO_OK, SincronizacionCorrida::ESTADO_CON_ERRORES])
            ->with('usuario')
            ->latest('id')
            ->first();
    }

    private function desaparecida(MeliPublicacion $publicacion): bool
    {
        return str_starts_with((string) $publicacion->motivo_no_sincronizable, 'Ya no aparece');
    }
}
