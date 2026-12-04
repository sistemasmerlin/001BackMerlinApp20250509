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

#[Title('Mercado Libre - Referencia')]
class InventarioDetalle extends Component
{
    use WithPagination;
    private const POR_PAGINA = 20;
    public function boot(): void { Gate::authorize('inventario.ver'); }
    public function actualizar(): void { Gate::authorize('inventario.ver'); }
    #[Locked] public string $referencia;
    public function mount(string $referencia): void { Gate::authorize('inventario.ver'); $this->referencia = $referencia; }

    public function render()
    {
        Gate::authorize('inventario.ver');
        $referencia = $this->referencia;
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

        return view('livewire.admin.meli.inventario-detalle', [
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
                
                ->fragment('publicaciones'),

            'actualizaciones' => InventarioSincronizacion::query()
                ->where('referencia', $referencia)
                ->with(['usuario', 'corrida.usuario'])
                ->latest('id')
                ->paginate(self::POR_PAGINA, ['*'], 'pag_actualizaciones')
                
                ->fragment('actualizaciones'),

            'catalogoAl' => MeliPublicacion::query()->max('visto_en_meli_at'),
        ]);
    }
    private function desaparecida(MeliPublicacion $publicacion): bool
    {
        return str_starts_with((string) $publicacion->motivo_no_sincronizable, 'Ya no aparece');
    }

    private function ultimaComparada(): ?SincronizacionCorrida
    {
        return SincronizacionCorrida::query()
            ->whereIn('estado', [SincronizacionCorrida::ESTADO_OK, SincronizacionCorrida::ESTADO_CON_ERRORES])
            ->with('usuario')
            ->latest('id')
            ->first();
    }
}
