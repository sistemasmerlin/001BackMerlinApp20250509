<?php

namespace App\Livewire\Admin\Meli;

use App\Models\InventarioErp;
use App\Models\SincronizacionCorrida;
use App\Services\Inventario\FilasDeCorrida;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class SincronizacionDetalle extends Component
{
    use WithPagination;

    #[Locked]
    public int $corridaId;

    #[Url(as: 'referencia', except: '')]
    public string $busqueda = '';

    #[Url(except: '')]
    public string $motivo = '';

    public int $perPage = 20;

    public function mount(SincronizacionCorrida $corrida): void
    {
        Gate::authorize('inventario.ver');

        $this->corridaId = $corrida->id;
    }

    public function updatedBusqueda(): void
    {
        $this->resetPage();
    }

    public function updatedMotivo(): void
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

    public function filtrarMotivo(string $motivo = ''): void
    {
        Gate::authorize('inventario.ver');

        $this->motivo = array_key_exists(
            $motivo,
            FilasDeCorrida::ETIQUETAS
        ) ? $motivo : '';

        $this->resetPage();
    }

    public function limpiarFiltros(): void
    {
        Gate::authorize('inventario.ver');

        $this->reset([
            'busqueda',
            'motivo',
        ]);

        $this->resetPage();
    }

    public function actualizar(): void
    {
        Gate::authorize('inventario.ver');
    }

    private function paginar(Collection $filas): LengthAwarePaginator
    {
        $porPagina = in_array(
            $this->perPage,
            [20, 50, 100, 250],
            true
        ) ? $this->perPage : 20;

        $pagina = max(1, $this->getPage());

        return new LengthAwarePaginator(
            $filas->forPage($pagina, $porPagina)->values(),
            $filas->count(),
            $porPagina,
            $pagina,
            [
                'path' => route(
                    'meli.sincronizacion.show',
                    $this->corridaId
                ),
                'pageName' => 'page',
            ]
        );
    }

    public function render()
    {
        Gate::authorize('inventario.ver');

        /*
        |--------------------------------------------------------------------------
        | Corrida seleccionada
        |--------------------------------------------------------------------------
        */

        $corrida = SincronizacionCorrida::query()
            ->with('usuario')
            ->findOrFail($this->corridaId);

        /*
        |--------------------------------------------------------------------------
        | Todas las diferencias de la corrida
        |--------------------------------------------------------------------------
        |
        | A diferencia de Pendientes, aquí se incluyen también
        | las diferencias que fueron escritas correctamente.
        |
        */

        $todas = FilasDeCorrida::de($corrida);

        $conteo = array_filter(
            FilasDeCorrida::conteoPorMotivo($todas)
        );

        $busqueda = trim($this->busqueda);

        $motivo = array_key_exists(
            $this->motivo,
            FilasDeCorrida::ETIQUETAS
        ) ? $this->motivo : null;

        /*
        |--------------------------------------------------------------------------
        | Aplicar filtros
        |--------------------------------------------------------------------------
        */

        $filas = $todas

            ->when(
                $motivo !== null,
                fn (Collection $c) => $c->filter(
                    fn (array $fila) => in_array(
                        $motivo,
                        $fila['motivos'],
                        true
                    )
                )
            )

            ->when(
                $busqueda !== '',
                fn (Collection $c) => $c->filter(
                    fn (array $fila) => str_contains(
                        mb_strtolower($fila['referencia']),
                        mb_strtolower($busqueda)
                    )
                )
            );

        /*
        |--------------------------------------------------------------------------
        | Ordenar y paginar
        |--------------------------------------------------------------------------
        */

        $filas = FilasDeCorrida::ordenar($filas);

        $pagina = $this->paginar($filas);

        /*
        |--------------------------------------------------------------------------
        | Información de productos
        |--------------------------------------------------------------------------
        */

        $productos = InventarioErp::query()
            ->whereIn(
                'referencia',
                $pagina->pluck('referencia')->unique()
            )
            ->get([
                'referencia',
                'descripcion',
                'precio_mas_iva',
            ])
            ->keyBy('referencia');

        return view(
            'livewire.admin.meli.sincronizacion-detalle',
            [
                'corrida' => $corrida,
                'filas' => $pagina,
                'total' => $todas->count(),
                'conteo' => $conteo,
                'motivoActivo' => $motivo,
                'productos' => $productos,
                'hayFiltros' => $busqueda !== ''
                    || $motivo !== null,
            ]
        )->title('Corrida #'.$corrida->id);
    }
}