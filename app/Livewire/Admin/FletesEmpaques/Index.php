<?php

namespace App\Livewire\Admin\FletesEmpaques;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    public string $busqueda = '';
    public string $fechaInicial = '';
    public string $fechaFinal = '';
    public string $ayuda = 'todos';
    public int $porPagina = 50;

    // Solo Buscar cambia los filtros aplicados a la tabla y sus totales.
    #[Locked]
    public array $filtros = [];

    private function autorizar(): void
    {
        Gate::authorize('Logistica');
        Gate::authorize('Administrar fletes');
    }

    public function mount(): void
    {
        $this->autorizar();
        $this->fechaInicial = now()->startOfMonth()->toDateString();
        $this->fechaFinal = now()->toDateString();
        $this->buscar();
    }

    public function buscar(): void
    {
        $this->autorizar();
        $this->busqueda = trim($this->busqueda);

        $this->validate([
            'busqueda' => 'nullable|string|max:150',
            'fechaInicial' => 'nullable|date_format:Y-m-d',
            'fechaFinal' => array_filter([
                'nullable',
                'date_format:Y-m-d',
                $this->fechaInicial !== '' ? 'after_or_equal:fechaInicial' : null,
            ]),
            'ayuda' => 'required|in:todos,si,no',
            'porPagina' => 'required|integer|in:25,50,100,250',
        ], [
            'fechaFinal.after_or_equal' => 'La fecha final debe ser igual o posterior a la inicial.',
        ]);

        $this->filtros = [
            'busqueda' => $this->busqueda,
            'inicio' => $this->fechaInicial,
            'fin' => $this->fechaFinal,
            'ayuda' => $this->ayuda,
            'porPagina' => $this->porPagina,
        ];

        $this->resetPage();
    }

    public function limpiar(): void
    {
        $this->autorizar();
        $this->resetValidation();
        $this->busqueda = '';
        $this->fechaInicial = '';
        $this->fechaFinal = '';
        $this->ayuda = 'todos';
        $this->porPagina = 50;
        $this->buscar();
    }

    private function consulta(): Builder
    {
        $f = $this->filtros;

        $query = DB::table('pedido_flete_empaques as fe')
            ->join('pedidos as p', 'p.id', '=', 'fe.pedido_id');

        if (($f['inicio'] ?? '') !== '') {
            $query->where('p.fecha_pedido', '>=', $f['inicio'] . ' 00:00:00');
        }

        if (($f['fin'] ?? '') !== '') {
            // Límite exclusivo: incluye todo el día final.
            $siguienteDia = \Carbon\Carbon::createFromFormat('!Y-m-d', $f['fin'])
                ->addDay()->toDateString();
            $query->where('p.fecha_pedido', '<', $siguienteDia . ' 00:00:00');
        }

        if (in_array($f['ayuda'] ?? 'todos', ['si', 'no'], true)) {
            $query->where('fe.aplica_ayuda_flete', $f['ayuda'] === 'si');
        }

        $texto = $f['busqueda'] ?? '';

        if ($texto !== '') {
            $query->where(function (Builder $q) use ($texto) {
                $patron = '%' . $texto . '%';

                $q->where('p.nota', 'like', $patron)
                    ->orWhere('p.orden_compra', 'like', $patron)
                    ->orWhere('p.nit', 'like', $patron)
                    ->orWhere('p.razon_social', 'like', $patron)
                    ->orWhere('p.codigo_asesor', 'like', $patron)
                    ->orWhere('p.nombre_asesor', 'like', $patron)
                    ->orWhere('fe.ciudad', 'like', $patron)
                    ->orWhere('fe.departamento', 'like', $patron);

                if (ctype_digit($texto)) {
                    $q->orWhere('p.id', $texto);
                }
            });
        }

        return $query;
    }

    public function render()
    {
        $this->autorizar();

        $base = $this->consulta();

        // Totales de todos los registros filtrados, no solo la página visible.
        $resumen = (clone $base)->selectRaw('
            COUNT(*) as registros,
            COALESCE(SUM(fe.cajas + fe.lios), 0) as unidades,
            COALESCE(SUM(p.flete), 0) as oficial,
            COALESCE(SUM(fe.valor_con_ayuda), 0) as prueba,
            COALESCE(SUM(fe.valor_sin_ayuda), 0) as sin_ayuda,
            COALESCE(SUM(fe.valor_sin_ayuda - fe.valor_con_ayuda), 0) as ayuda
        ')->first();

        $registros = (clone $base)->select([
            'fe.*',
            'p.fecha_pedido',
            'p.nota as documento_siesa',
            'p.orden_compra',
            'p.nit',
            'p.razon_social',
            'p.codigo_asesor',
            'p.nombre_asesor',
            'p.flete as flete_oficial',
        ])->orderByDesc('p.fecha_pedido')->orderByDesc('fe.id')
            ->paginate($this->filtros['porPagina'] ?? 50);

        return view('livewire.admin.fletes-empaques.index', compact('resumen', 'registros'));
    }
}
