<?php

namespace App\Livewire\Admin\Rutero;

use App\Http\Controllers\Api\PlanRuteroController;
use App\Models\User;
use App\Support\ResumenGastosRutero;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Livewire\WithPagination;

class Planes extends Component
{
    use WithPagination;

    public const ROLES_GLOBALES = [
        'Administrador General',
        'Director Comercial',
    ];

    public const ROL_LIDER = 'Líder comercial';
    public string $mes = '';
    public string $mensaje = '';
    #[Locked]
    public ?int $planSeleccionadoId = null;

    public string $fechaVisita = '';
    public string $nitBusqueda = '';
    public string $puntoSeleccionado = '';

    #[Locked]
    public array $puntosEncontrados = [];

    private const CAMPOS_GASTOS = [
        'hospedaje',
        'alimentacion',
        'transporte_intermunicipal',
        'transporte_urbano_combustible',
    ];

    private function limpiarEdicion(): void
    {
        $this->reset('fechaVisita', 'nitBusqueda', 'puntoSeleccionado', 'puntosEncontrados', 'mensaje');
        $this->resetValidation();
    }

    public function mount(): void
    {
        $this->mes = now('America/Bogota')->format('Y-m');
    }

    public function updatedMes(): void
    {
        $this->limpiarEdicion();
        $this->planSeleccionadoId = null;
        $this->resetPage();
    }

    public function abrirPlan(int $planId): void
    {
        $this->limpiarEdicion();
        $plan = $this->planesDelMes()
            ->where('p.id', $planId)
            ->first();

        abort_if($plan === null, 404);

        $this->planSeleccionadoId = (int) $plan->id;
    }

    public function cerrarPlan(): void
    {
        $this->limpiarEdicion();
        $this->planSeleccionadoId = null;
    }

    public function render(): View
    {
        $consulta = $this->planesDelMes();

        $plan = $this->planSeleccionadoId === null
            ? null
            : (clone $consulta)
            ->where('p.id', $this->planSeleccionadoId)
            ->first();

        $dias = collect();

        if ($plan) {
            $dias = DB::table('rutero_dias as d')
                ->join('rutero_dia_ciudades as c', 'c.dia_id', '=', 'd.id')
                ->leftJoin('rutero_paradas as v', 'v.dia_ciudad_id', '=', 'c.id')
                ->where('d.plan_id', $plan->id)
                ->orderBy('d.fecha')
                ->orderBy('c.ciudad')
                ->orderBy('c.departamento')
                ->orderBy('v.razon_social')
                ->get([
                    'd.fecha',
                    'c.id as ciudad_id',
                    'c.ciudad',
                    'c.departamento',
                    'c.codigo_departamento',
                    'c.codigo_ciudad',
                    'v.id as parada_id',
                    'v.nit',
                    'v.razon_social',
                    'v.id_sucursal',
                    'v.punto_envio_id',
                    'v.direccion',
                ])
                ->groupBy('fecha')
                ->map(fn($filas) => $filas->groupBy('ciudad_id'));
        }

        $planes = $consulta
            ->selectSub(
                DB::table('rutero_dias as d')
                    ->join('rutero_dia_ciudades as c', 'c.dia_id', '=', 'd.id')
                    ->whereColumn('d.plan_id', 'p.id')
                    ->selectRaw('COUNT(DISTINCT d.id)'),
                'dias_programados'
            )
            ->selectSub(
                DB::table('rutero_dias as d')
                    ->join('rutero_dia_ciudades as c', 'c.dia_id', '=', 'd.id')
                    ->join('rutero_paradas as v', 'v.dia_ciudad_id', '=', 'c.id')
                    ->whereColumn('d.plan_id', 'p.id')
                    ->selectRaw('COUNT(*)'),
                'visitas_programadas'
            )
            ->orderBy('u.name')
            ->orderBy('p.id')
            ->paginate(50);

        $codigosCiudades = DB::table('rutero_dias as d')
            ->join('rutero_dia_ciudades as c', 'c.dia_id', '=', 'd.id')
            ->whereIn('d.plan_id', $planes->getCollection()->pluck('id'))
            ->whereNotNull('c.codigo_departamento')
            ->whereNotNull('c.codigo_ciudad')
            ->select('d.plan_id', 'c.codigo_departamento', 'c.codigo_ciudad')
            ->distinct()
            ->orderBy('c.codigo_departamento')
            ->orderBy('c.codigo_ciudad')
            ->get()
            ->groupBy('plan_id')
            ->map(
                fn($ciudades) => $ciudades
                    ->map(fn($ciudad) => $ciudad->codigo_departamento . '-' . $ciudad->codigo_ciudad)
                    ->implode(', ')
            );

        $fechasDisponibles = $plan
            ? DB::table('rutero_dias')
            ->where('plan_id', $plan->id)
            ->where('habilitado', true)
            ->orderBy('fecha')
            ->pluck('fecha')
            : collect();

        $gastos = $plan ? $this->gastosDelPlan((int) $plan->id) : collect();
        $resumenGastos = ResumenGastosRutero::calcular(
            (int) $gastos->sum('total'),
            $plan->valor_viaticos ?? null
        );

        return view('livewire.admin.rutero.planes', compact(
            'planes',
            'plan',
            'dias',
            'codigosCiudades',
            'fechasDisponibles',
            'gastos',
            'resumenGastos'
        ));
    }

    public function puedeAprobar(): bool
    {
        return auth()->user()?->hasRole('Administrador General') ?? false;
    }

    public function aprobarPlan(int $planId): void
    {
        abort_unless($this->puedeAprobar(), 403);

        $this->reset('mensaje');
        $this->resetValidation();

        DB::transaction(function () use ($planId): void {

            $plan = $this->bloquearPlanVisible($planId);

            if ($plan->estado !== 'en_revision') {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'aprobacion' => 'Solo se pueden aprobar rutas que estén en revisión.',
                ]);
            }

            DB::table('rutero_planes')
                ->where('id', $plan->id)
                ->update([
                    'estado' => 'aprobado',
                    'aprobado_at' => now(),
                    'aprobado_por' => auth()->id(),
                    'updated_at' => now(),
                ]);
        }, 3);

        $this->limpiarEdicion();
        $this->mensaje = 'El plan de ruta ha sido aprobado correctamente.';
    }

    private function bloquearPlanVisible(int $planId): object
    {
        $visible = $this->planesDelMes()->where('p.id', $planId)->first();
        abort_if($visible === null, 404, 'El plan no existe.');

        $plan = DB::table('rutero_planes')
            ->where('id', $visible->id)
            ->where('periodo', $visible->periodo)
            ->lockForUpdate()
            ->first();

        abort_if($plan === null, 404, 'El plan no existe.');

        // Comprobar nuevamente el alcance después de obtener el bloqueo.
        abort_unless($this->planesDelMes()->where('p.id', $planId)->exists(), 404);

        return $plan;
    }

    private function planParaEdicion(): object
    {
        abort_unless($this->puedeAprobar(), 403);

        $plan = $this->planesDelMes()
            ->where('p.id', $this->planSeleccionadoId)
            ->first();

        abort_if($plan === null, 404, 'El plan no existe.');

        if ($plan->estado !== 'en_revision') {
            throw ValidationException::withMessages([
                'edicion' => 'Solo se pueden modificar planes que estén en revisión.',
            ]);
        }

        return $plan;
    }

    private function bloquearPlanEditable(int $planId): object
    {
        abort_unless($this->puedeAprobar(), 403);

        $plan = $this->bloquearPlanVisible($planId);

        if ($plan->estado !== 'en_revision') {
            throw ValidationException::withMessages([
                'edicion' => 'El estado del plan cambió. Actualice la consulta.',
            ]);
        }

        return $plan;
    }

    private function puntosCliente(object $plan, string $nit): array
    {
        $codigo = trim((string) $plan->codigo_asesor);

        if ($codigo === '') {
            throw ValidationException::withMessages([
                'nitBusqueda' => 'El asesor no tiene código comercial.',
            ]);
        }

        return app(PlanRuteroController::class)
            ->puntosDelAsesor($codigo, $nit)
            ->map(fn(object $fila): array => [
                'nit' => trim((string) $fila->nit),
                'razon_social' => trim((string) $fila->razon_social),
                'id_sucursal' => trim((string) $fila->id_sucursal),
                'punto_envio_id' => trim((string) $fila->punto_envio_id),
                'codigo_departamento' => trim((string) $fila->codigo_departamento),
                'codigo_ciudad' => trim((string) $fila->codigo_ciudad),
                'departamento' => trim((string) $fila->departamento),
                'ciudad' => trim((string) $fila->ciudad),
                'direccion' => trim((string) $fila->direccion),
            ])
            ->filter(
                fn(array $punto) =>
                $punto['codigo_departamento'] !== '' && $punto['codigo_ciudad'] !== ''
                    && $punto['nit'] !== '' && $punto['id_sucursal'] !== ''
                    && $punto['punto_envio_id'] !== ''
            )
            ->unique(fn(array $punto) => json_encode([
                $punto['nit'],
                $punto['id_sucursal'],
                $punto['punto_envio_id'],
                $punto['codigo_departamento'],
                $punto['codigo_ciudad'],
            ]))
            ->values()
            ->all();
    }

    public function buscarPuntos(): void
    {
        $plan = $this->planParaEdicion();

        $this->reset('puntosEncontrados', 'puntoSeleccionado', 'mensaje');
        $this->resetValidation();
        $this->nitBusqueda = trim($this->nitBusqueda);

        $this->validate(['nitBusqueda' => ['required', 'string', 'max:32']]);

        $this->puntosEncontrados = $this->puntosCliente($plan, $this->nitBusqueda);

        if ($this->puntosEncontrados === []) {
            $this->addError('nitBusqueda', 'No se encontraron puntos de envío en la cartera de este asesor.');
        }
    }

    public function agregarVisita(): void
    {
        $plan = $this->planParaEdicion();
        $this->reset('mensaje');
        $this->resetValidation();

        $this->validate([
            'fechaVisita' => ['required', 'date_format:Y-m-d'],
            'puntoSeleccionado' => ['required', 'integer', 'min:0'],
        ]);

        $seleccion = $this->puntosEncontrados[(int) $this->puntoSeleccionado] ?? null;

        if ($seleccion === null || $seleccion['nit'] !== trim($this->nitBusqueda)) {
            throw ValidationException::withMessages([
                'puntoSeleccionado' => 'Busque el cliente y seleccione un punto de envío válido.',
            ]);
        }

        $punto = collect($this->puntosCliente($plan, $seleccion['nit']))
            ->first(
                fn(array $fila) =>
                $fila['nit'] === $seleccion['nit']
                    && $fila['id_sucursal'] === $seleccion['id_sucursal']
                    && $fila['punto_envio_id'] === $seleccion['punto_envio_id']
                    && $fila['codigo_departamento'] === $seleccion['codigo_departamento']
                    && $fila['codigo_ciudad'] === $seleccion['codigo_ciudad']
            );

        if ($punto === null) {
            throw ValidationException::withMessages([
                'puntoSeleccionado' => 'El punto de envío ya no está disponible.',
            ]);
        }

        $agregada = DB::transaction(function () use ($plan, $punto): bool {
            $this->bloquearPlanEditable((int) $plan->id);

            $dia = DB::table('rutero_dias')
                ->where('plan_id', $plan->id)
                ->where('fecha', $this->fechaVisita)
                ->where('habilitado', true)
                ->first();

            if ($dia === null) {
                throw ValidationException::withMessages([
                    'fechaVisita' => 'La fecha no está habilitada en este plan.',
                ]);
            }

            $ahora = now();

            $consultaCiudad = DB::table('rutero_dia_ciudades')->where('dia_id', $dia->id);
            $ciudadId = (clone $consultaCiudad)
                ->where('codigo_departamento', $punto['codigo_departamento'])
                ->where('codigo_ciudad', $punto['codigo_ciudad'])
                ->value('id');

            $ciudadId ??= (clone $consultaCiudad)
                ->whereNull('codigo_departamento')
                ->whereNull('codigo_ciudad')
                ->where('departamento', $punto['departamento'])
                ->where('ciudad', $punto['ciudad'])
                ->value('id');

            if ($ciudadId !== null && DB::table('rutero_paradas')
                ->where('dia_ciudad_id', $ciudadId)
                ->where('nit', $punto['nit'])
                ->where('id_sucursal', $punto['id_sucursal'])
                ->where('punto_envio_id', $punto['punto_envio_id'])
                ->exists()
            ) {
                return false;
            }

            $datosCiudad = [
                'codigo_departamento' => $punto['codigo_departamento'],
                'codigo_ciudad' => $punto['codigo_ciudad'],
                'departamento' => $punto['departamento'],
                'ciudad' => $punto['ciudad'],
                'updated_at' => $ahora,
            ];

            if ($ciudadId === null) {
                $ciudadId = DB::table('rutero_dia_ciudades')->insertGetId([
                    ...$datosCiudad,
                    'dia_id' => $dia->id,
                    'created_at' => $ahora,
                ]);
            } else {
                (clone $consultaCiudad)->where('id', $ciudadId)->update($datosCiudad);
            }

            DB::table('rutero_paradas')->insert([
                'dia_ciudad_id' => $ciudadId,
                'nit' => $punto['nit'],
                'razon_social' => $punto['razon_social'],
                'id_sucursal' => $punto['id_sucursal'],
                'punto_envio_id' => $punto['punto_envio_id'],
                'direccion' => $punto['direccion'] ?: null,
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ]);

            DB::table('rutero_planes')->where('id', $plan->id)->update(['updated_at' => $ahora]);

            return true;
        }, 3);

        $this->mensaje = $agregada
            ? 'Visita agregada correctamente.'
            : 'El punto de envío ya estaba programado en esta fecha.';

        $this->reset('nitBusqueda', 'puntoSeleccionado', 'puntosEncontrados');
    }

    public function retirarVisita(int $paradaId): void
    {
        $plan = $this->planParaEdicion();
        $this->reset('mensaje');
        $this->resetValidation();

        DB::transaction(function () use ($plan, $paradaId): void {
            $this->bloquearPlanEditable((int) $plan->id);

            $parada = DB::table('rutero_paradas as v')
                ->join('rutero_dia_ciudades as c', 'c.id', '=', 'v.dia_ciudad_id')
                ->join('rutero_dias as d', 'd.id', '=', 'c.dia_id')
                ->where('d.plan_id', $plan->id)
                ->where('d.habilitado', true)
                ->where('v.id', $paradaId)
                ->first(['v.id']);

            abort_if($parada === null, 404);

            DB::table('rutero_paradas')->where('id', $parada->id)->delete();
            DB::table('rutero_planes')->where('id', $plan->id)->update(['updated_at' => now()]);
        }, 3);

        $this->mensaje = 'Visita retirada correctamente.';
    }

    public function descargarPdf(int $planId)
    {
        $datos = DB::transaction(function () use ($planId): array {
            $plan = $this->bloquearPlanVisible($planId);
            $asesor = User::findOrFail($plan->asesor_id);

            $ruta = DB::table('rutero_dias as d')
                ->join('rutero_dia_ciudades as c', 'c.dia_id', '=', 'd.id')
                ->leftJoin('rutero_paradas as p', 'p.dia_ciudad_id', '=', 'c.id')
                ->where('d.plan_id', $plan->id)
                ->orderBy('d.fecha')
                ->orderBy('c.ciudad')
                ->orderBy('p.razon_social')
                ->get([
                    'd.fecha',
                    'c.id as ciudad_id',
                    'c.ciudad',
                    'c.departamento',
                    'p.id as parada_id',
                    'p.nit',
                    'p.razon_social',
                    'p.id_sucursal',
                    'p.punto_envio_id',
                    'p.direccion',
                ])
                ->groupBy('fecha');

            $gastos = $this->gastosDelPlan((int) $plan->id)->filter(
                fn(array $dia) => $dia['total'] > 0
            );

            return [
                'mes' => CarbonImmutable::parse($plan->periodo)->format('Y-m'),
                'plan' => $plan,
                'asesor' => $asesor,
                'ruta' => $ruta,
                'nombreAprobador' => $plan->aprobado_por
                    ? User::whereKey($plan->aprobado_por)->value('name') : null,
                'gastosPorSemana' => $gastos->groupBy(
                    fn(array $dia) => CarbonImmutable::parse($dia['fecha'])
                        ->startOfWeek(CarbonInterface::MONDAY)->toDateString()
                ),
                'resumenGastos' => ResumenGastosRutero::calcular(
                    (int) $gastos->sum('total'),
                    $asesor->valor_viaticos
                ),
            ];
        }, 3);

        $pdf = Pdf::loadView('pdf.rutero-plan', $datos)->setPaper('a4')->output();
        $nombre = 'rutero-' . $datos['mes'] . '-' . $datos['asesor']->id . '.pdf';

        return response()->streamDownload(
            static function () use ($pdf): void {
                echo $pdf;
            },
            $nombre,
            ['Content-Type' => 'application/pdf']
        );
    }

    private function gastosDelPlan(int $planId): Collection
    {
        return DB::table('rutero_dias as d')
            ->leftJoin('rutero_gastos as g', 'g.dia_id', '=', 'd.id')
            ->where('d.plan_id', $planId)
            ->where('d.habilitado', true)
            ->orderBy('d.fecha')
            ->get([
                'd.fecha',
                'g.hospedaje',
                'g.alimentacion',
                'g.transporte_intermunicipal',
                'g.transporte_urbano_combustible',
            ])
            ->map(function (object $fila): array {
                $dia = ['fecha' => (string) $fila->fecha, 'total' => 0];

                foreach (self::CAMPOS_GASTOS as $campo) {
                    $dia[$campo] = (int) ($fila->{$campo} ?? 0);
                    $dia['total'] += $dia[$campo];
                }

                return $dia;
            });
    }

    private function planesDelMes(): Builder
    {
        $usuario = auth()->user();

        abort_if($usuario === null, 403);

        $accesoGlobal = $usuario->hasAnyRole(self::ROLES_GLOBALES);

        abort_unless($accesoGlobal || $usuario->hasRole(self::ROL_LIDER), 403);

        $periodo = preg_match('/\A[1-9][0-9]{3}-(0[1-9]|1[0-2])\z/', $this->mes)
            ? $this->mes . '-01'
            : null;

        $consulta = DB::table('rutero_planes as p')
            ->join('users as u', 'u.id', '=', 'p.asesor_id')
            ->where('p.periodo', $periodo)
            ->leftJoin('users as aprobador', 'aprobador.id', '=', 'p.aprobado_por')
            ->select([
                'p.id',
                'p.asesor_id',
                'p.periodo',
                'u.valor_viaticos',
                'p.estado',
                'p.enviado_revision_at',
                'p.aprobado_at',
                'p.aprobado_por',
                'aprobador.name as nombre_aprobador',
                'u.name as asesor',
                'u.codigo_asesor',
            ]);

        if (! $accesoGlobal) {
            $consulta->whereExists(function (Builder $asignacion) use ($usuario): void {
                $asignacion->select('equipo.asesor_id')
                    ->from('rutero_lider_asesor as equipo')
                    ->whereColumn('equipo.asesor_id', 'p.asesor_id')
                    ->where('equipo.lider_id', $usuario->getKey());
            });
        }

        return $consulta;
    }
}
