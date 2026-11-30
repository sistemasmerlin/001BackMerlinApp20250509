<?php

namespace App\Livewire\Admin\Meli;

use App\Models\InventarioErp;
use App\Models\MeliPublicacion;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Mercado Libre - Inventario')]
class InventarioIndex extends Component
{
    use WithPagination;

    #[Url(as: 'referencia', except: '')]
    public string $busqueda = '';

    #[Url(except: '')]
    public string $marca = '';

    #[Url(as: 'en_ml', except: '')]
    public string $enMl = '';

    #[Url(except: 20)]
    public int $perPage = 20;

    public function mount(): void
    {
        Gate::authorize('inventario.ver');
    }

    /**
     * Reiniciar la paginación cuando cambia un filtro.
     */
    public function updatedBusqueda(): void
    {
        $this->resetPage();
    }

    public function updatedMarca(): void
    {
        $this->resetPage();
    }

    public function updatedEnMl(): void
    {
        $this->resetPage();
    }

    public function updatedPerPage(): void
    {
        if (! in_array($this->perPage, [20, 50, 100, 250], true)) {
            $this->perPage = 20;
        }

        $this->resetPage();
    }

    /**
     * Limpiar los filtros.
     */
    public function limpiarFiltros(): void
    {
        Gate::authorize('inventario.ver');

        $this->reset([
            'busqueda',
            'marca',
            'enMl',
        ]);

        $this->resetPage();
    }

    /**
     * Actualizar la información desde la base de datos local.
     *
     * No ejecuta sincronizaciones ni escribe en Mercado Libre.
     */
    public function actualizar(): void
    {
        Gate::authorize('inventario.ver');
    }

    /**
     * Identificar publicaciones que ya no existen en MELI.
     */
    private function desaparecida(MeliPublicacion $publicacion): bool
    {
        return str_starts_with(
            (string) $publicacion->motivo_no_sincronizable,
            'Ya no aparece'
        );
    }

    /**
     * SKUs con alguna publicación vigente en Mercado Libre.
     */
    private function skusEnMeli(): Collection
    {
        return MeliPublicacion::query()
            ->whereNotNull('seller_sku')
            ->get([
                'seller_sku',
                'motivo_no_sincronizable',
            ])
            ->reject(
                fn (MeliPublicacion $p) => $this->desaparecida($p)
            )
            ->pluck('seller_sku')
            ->unique()
            ->values();
    }

    /**
     * Stock y precio de Mercado Libre según el catálogo local.
     *
     * Se consulta únicamente para las referencias
     * de la página actual.
     */
    private function resumenDelCatalogo(
        Collection $referencias
    ): array {
        return MeliPublicacion::query()
            ->whereIn('seller_sku', $referencias)
            ->get()
            ->groupBy('seller_sku')
            ->map(function (Collection $publicaciones) {

                // Excluir publicaciones desaparecidas.
                $vigentes = $publicaciones->reject(
                    fn (MeliPublicacion $p) =>
                        $this->desaparecida($p)
                );

                // Publicaciones de inventario propio.
                $propias = $vigentes->where(
                    'sincronizable',
                    true
                );

                // Publicaciones con inventario Full.
                $full = $vigentes->filter(
                    fn (MeliPublicacion $p) => $p->esFull()
                );

                return [

                    'publicaciones' => $vigentes->count(),

                    // Un valor por bolsillo.
                    // No sumar publicaciones que comparten stock.
                    'bolsillos' => $propias
                        ->groupBy('user_product_id')
                        ->map(
                            fn (Collection $b) =>
                                (int) $b->first()->cantidad_meli
                        )
                        ->values()
                        ->all(),

                    // Precios diferentes de las publicaciones.
                    'precios' => $propias
                        ->pluck('precio_meli')
                        ->filter(fn ($p) => $p !== null)
                        ->map(fn ($p) => (int) round((float) $p))
                        ->unique()
                        ->values()
                        ->all(),

                    // Inventario Full separado.
                    'full' => $full->isEmpty()
                        ? null
                        : (int) $full
                            ->groupBy('user_product_id')
                            ->sum(
                                fn (Collection $b) =>
                                    $b->first()->cantidad_meli
                            ),

                ];
            })
            ->all();
    }

    public function render()
    {
        Gate::authorize('inventario.ver');

        $busqueda = trim($this->busqueda);

        $marca = trim($this->marca);

        $enMl = in_array($this->enMl, ['con', 'sin'], true)
            ? $this->enMl
            : '';

        $porPagina = in_array(
            $this->perPage,
            [20, 50, 100, 250],
            true
        ) ? $this->perPage : 20;

        /*
        |--------------------------------------------------------------------------
        | Consulta del inventario
        |--------------------------------------------------------------------------
        */

        $referencias = InventarioErp::query()
            ->with('ultimaSincronizacion')

            ->when(
                $busqueda !== '',
                fn ($consulta) => $consulta->where(
                    'referencia',
                    'like',
                    '%'.addcslashes($busqueda, '%_\\').'%'
                )
            )

            ->when(
                $marca !== '',
                fn ($consulta) => $consulta->where(
                    'marca',
                    $marca
                )
            )

            ->when(
                $enMl === 'con',
                fn ($consulta) => $consulta->whereIn(
                    'referencia',
                    $this->skusEnMeli()
                )
            )

            ->when(
                $enMl === 'sin',
                fn ($consulta) => $consulta->whereNotIn(
                    'referencia',
                    $this->skusEnMeli()
                )
            )

            ->orderBy('referencia')
            ->paginate($porPagina);

        /*
        |--------------------------------------------------------------------------
        | Marcas disponibles
        |--------------------------------------------------------------------------
        */

        $marcas = InventarioErp::query()
            ->whereNotNull('marca')
            ->where('marca', '!=', '')
            ->distinct()
            ->orderBy('marca')
            ->pluck('marca');

        /*
        |--------------------------------------------------------------------------
        | Catálogo local de Mercado Libre
        |--------------------------------------------------------------------------
        */

        $enMeli = $this->resumenDelCatalogo(
            $referencias->pluck('referencia')
        );

        $catalogoAl = MeliPublicacion::query()
            ->max('visto_en_meli_at');

        /*
        |--------------------------------------------------------------------------
        | Estado de los filtros
        |--------------------------------------------------------------------------
        */

        $hayFiltros = $busqueda !== ''
            || $marca !== ''
            || $enMl !== '';

        return view('livewire.admin.meli.inventario-index', [

            'referencias' => $referencias,

            'marcas' => $marcas,

            'enMeli' => $enMeli,

            'catalogoAl' => $catalogoAl,

            'hayFiltros' => $hayFiltros,

            'totalInventario' => InventarioErp::query()->count(),

        ]);
    }
}