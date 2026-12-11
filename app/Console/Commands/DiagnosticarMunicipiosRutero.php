<?php

namespace App\Console\Commands;

use App\Models\ReporteVisita;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class DiagnosticarMunicipiosRutero extends Command
{
    protected $signature = 'rutero:diagnosticar-municipios
        {fecha : Fecha en Colombia (AAAA-MM-DD) o mes (AAAA-MM) con --mensual}
        {--asesor= : Código del asesor, incluidos los ceros iniciales}
        {--cruzar : Compara los municipios identificados con el rutero de la fecha}
        {--mensual : Cruza la programación del mes con toda actividad ubicada}';

    protected $description = 'Identifica municipios en las direcciones históricas de visitas, sin modificar datos';

    public function handle(): int
    {
        $fecha = (string) $this->argument('fecha');

        if ($this->option('mensual')) {
            return $this->coberturaMensual($fecha);
        }

        if (Validator::make(['fecha' => $fecha], ['fecha' => 'required|date_format:Y-m-d'])->fails()) {
            $this->error('Ingrese una fecha válida en formato AAAA-MM-DD.');

            return self::INVALID;
        }

        $inicio = CarbonImmutable::parse($fecha, 'America/Bogota')->startOfDay();
        $zonaDatos = config('app.timezone');
        $asesor = trim((string) $this->option('asesor'));
        $catalogo = $this->catalogoMunicipios();
        $grupos = [];
        $pendientes = [];
        $totalPendientes = 0;
        $totalIdentificadas = 0;
        $iniciosSesion = 0;

        ReporteVisita::query()
            ->select(['id', 'vendedor', 'ciudad', 'latitud', 'longitud'])
            ->with('motivos')
            ->where('created_at', '>=', $inicio->setTimezone($zonaDatos)->toDateTimeString())
            ->where('created_at', '<', $inicio->addDay()->setTimezone($zonaDatos)->toDateTimeString())
            ->when($asesor !== '', fn ($query) => $query->where('vendedor', $asesor))
            ->chunkById(500, function ($visitas) use (
                $catalogo, &$grupos, &$pendientes, &$totalPendientes, &$totalIdentificadas, &$iniciosSesion
            ): void {
                foreach ($visitas as $visita) {
                    if ($visita->motivos->contains(fn ($motivo) =>
                        in_array($this->normalizar($motivo->motivo), ['inicio sesion', 'inicio de sesion'], true)
                    )) {
                        $iniciosSesion++;
                        continue;
                    }

                    $vendedor = trim((string) $visita->vendedor);
                    $municipio = (float) $visita->latitud !== 0.0 && (float) $visita->longitud !== 0.0
                        ? $this->buscarMunicipio((string) $visita->ciudad, $catalogo)
                        : null;

                    if ($municipio === null) {
                        $totalPendientes++;
                        if (count($pendientes) < 15) {
                            $pendientes[] = [$visita->id, $vendedor];
                        }
                        continue;
                    }

                    $clave = json_encode([$vendedor, $municipio['departamento_id'], $municipio['municipio_id']], JSON_THROW_ON_ERROR);

                    $grupos[$clave] ??= [
                        'asesor' => $vendedor,
                        'municipio' => $municipio['municipio'],
                        'departamento' => $municipio['departamento'],
                        'cod_dep' => $municipio['departamento_id'],
                        'cod_mun' => $municipio['municipio_id'],
                        'visitas' => 0,
                    ];

                    $grupos[$clave]['visitas']++;
                    $totalIdentificadas++;
                }
            });

        $this->info("Fecha en Colombia: {$fecha}");
        $this->line("Identificadas: {$totalIdentificadas} | Por verificar: {$totalPendientes} | Inicios de sesión excluidos: {$iniciosSesion}");
        $this->table(
            ['Asesor', 'Municipio', 'Departamento', 'Cód. depto.', 'Cód. municipio', 'Visitas'],
            array_values($grupos)
        );

        if ($pendientes !== []) {
            $this->line('Primeros reportes por verificar');
            $this->table(['ID de reporte', 'Asesor'], $pendientes);
        }

        if ($this->option('cruzar')) {
            $this->mostrarCruce($fecha, $asesor, $grupos);
        }

        return self::SUCCESS;
    }

    private function mostrarCruce(string $fecha, string $asesor, array $visitas): void
    {
        $planes = DB::table('rutero_planes as p')
            ->join('users as u', 'u.id', '=', 'p.asesor_id')
            ->leftJoin('rutero_dias as d', function ($join) use ($fecha): void {
                $join->on('d.plan_id', '=', 'p.id')->where('d.fecha', '=', $fecha);
            })
            ->leftJoin('rutero_dia_ciudades as c', 'c.dia_id', '=', 'd.id')
            ->where('p.periodo', substr($fecha, 0, 7) . '-01')
            ->when($asesor !== '', fn ($query) => $query->where('u.codigo_asesor', $asesor))
            ->get([
                'p.id as plan_id', 'p.estado as estado_plan',
                'u.codigo_asesor as asesor', 'c.id as ciudad_id',
                'c.ciudad', 'c.departamento', 'c.codigo_departamento', 'c.codigo_ciudad',
            ])
            ->filter(fn ($fila) => trim((string) $fila->asesor) !== '')
            ->groupBy(fn ($fila) => trim((string) $fila->asesor));

        $porAsesor = collect($visitas)->groupBy('asesor');
        $asesores = $planes->keys()->merge($porAsesor->keys());

        if ($asesor !== '') {
            $asesores->push($asesor);
        }

        $filas = [];
        $resumen = [];

        foreach ($asesores->unique()->sort(SORT_STRING) as $codigo) {
            $planesAsesor = $planes->get($codigo, collect());
            $visitasAsesor = $porAsesor->get($codigo, collect());
            $plan = $planesAsesor->first();
            $ambiguo = $planesAsesor->pluck('plan_id')->unique()->count() > 1;
            $programadas = [];
            $sinCodigos = [];

            if (! $ambiguo) {
                foreach ($planesAsesor->whereNotNull('ciudad_id') as $ciudad) {
                    $dep = trim((string) $ciudad->codigo_departamento);
                    $mun = trim((string) $ciudad->codigo_ciudad);
                    if ($dep === '' || $mun === '') {
                        $sinCodigos[$ciudad->ciudad_id] = $ciudad;
                        continue;
                    }
                    $programadas[$dep . '|' . $mun] = $ciudad;
                }
            }

            $visitasPorMunicipio = $visitasAsesor->keyBy(fn (array $grupo) =>
                $grupo['cod_dep'] . '|' . $grupo['cod_mun']
            );
            $cubiertas = 0;

            foreach ($programadas as $clave => $ciudad) {
                $cantidad = $visitasPorMunicipio->get($clave)['visitas'] ?? 0;
                if ($cantidad > 0) {
                    $cubiertas++;
                }
                $filas[] = [
                    $codigo, $ciudad->ciudad, $ciudad->departamento,
                    $ciudad->codigo_departamento, $ciudad->codigo_ciudad, $cantidad,
                    $cantidad > 0 ? 'Programado y visitado' : 'Programado sin visita identificada',
                ];
            }

            foreach ($sinCodigos as $ciudad) {
                $filas[] = [$codigo, $ciudad->ciudad, $ciudad->departamento, '—', '—', '—', 'Programación sin códigos'];
            }

            foreach ($visitasPorMunicipio as $clave => $grupo) {
                if (isset($programadas[$clave])) {
                    continue;
                }

                $estado = match (true) {
                    $ambiguo => 'Asesor con más de un plan',
                    $plan === null => 'Asesor sin plan del mes',
                    $sinCodigos !== [] => 'Programación incompleta: cruce por verificar',
                    $programadas === [] => 'Sin municipios programados ese día',
                    default => 'Visita fuera de ruta',
                };
                $filas[] = [
                    $codigo, $grupo['municipio'], $grupo['departamento'],
                    $grupo['cod_dep'], $grupo['cod_mun'], $grupo['visitas'], $estado,
                ];
            }

            $total = count($programadas);
            $estadoPlan = $ambiguo ? 'Múltiples planes' : ($plan->estado_plan ?? 'Sin plan');
            $cobertura = $total > 0 && $sinCodigos === []
                ? number_format($cubiertas * 100 / $total, 1, ',', '.') . ' %'
                : '—';

            $resumen[] = [$codigo, $estadoPlan, $total + count($sinCodigos), $cubiertas, $cobertura];
        }

        $this->info('Cruce con el rutero del día (cualquier estado del plan)');
        if ($filas !== []) {
            $this->table(['Asesor', 'Municipio', 'Departamento', 'Cód. depto.', 'Cód. municipio', 'Visitas', 'Resultado'], $filas);
        }
        if ($resumen !== []) {
            $this->table(['Asesor', 'Estado del plan', 'Programados', 'Cubiertos', 'Cobertura identificada'], $resumen);
        }
    }

    private function coberturaMensual(string $mes): int
    {
        if (Validator::make(['mes' => $mes], ['mes' => 'required|date_format:Y-m'])->fails()) {
            $this->error('Ingrese el mes en formato AAAA-MM.');

            return self::INVALID;
        }

        $inicio = CarbonImmutable::parse($mes . '-01', 'America/Bogota')->startOfDay();
        $hoy = CarbonImmutable::today('America/Bogota');
        $fin = $inicio->addMonth();
        $corte = $fin->lessThanOrEqualTo($hoy->addDay()) ? $fin : $hoy->addDay();

        if ($inicio->greaterThanOrEqualTo($corte)) {
            $this->warn('El mes seleccionado todavía no inicia.');

            return self::SUCCESS;
        }

        $asesor = trim((string) $this->option('asesor'));
        $zonaDatos = config('app.timezone');
        $catalogo = $this->catalogoMunicipios();
        $programacion = DB::table('rutero_planes as p')
            ->join('users as u', 'u.id', '=', 'p.asesor_id')
            ->leftJoin('rutero_dias as d', function ($join) use ($corte): void {
                $join->on('d.plan_id', '=', 'p.id')
                    ->where('d.fecha', '<', $corte->toDateString());
            })
            ->leftJoin('rutero_dia_ciudades as c', 'c.dia_id', '=', 'd.id')
            ->where('p.periodo', $inicio->toDateString())
            ->when($asesor !== '', fn ($query) => $query->where('u.codigo_asesor', $asesor))
            ->get([
                'p.id as plan_id', 'p.estado', 'u.codigo_asesor as asesor', 'd.fecha',
                'c.id as ciudad_id', 'c.ciudad', 'c.departamento',
                'c.codigo_departamento', 'c.codigo_ciudad',
            ])
            ->filter(fn ($fila) => trim((string) $fila->asesor) !== '')
            ->groupBy(fn ($fila) => trim((string) $fila->asesor));

        $actividad = [];
        $pendientes = [];

        ReporteVisita::query()
            ->select(['id', 'created_at', 'vendedor', 'ciudad', 'latitud', 'longitud'])
            ->where('created_at', '>=', $inicio->setTimezone($zonaDatos)->toDateTimeString())
            ->where('created_at', '<', $corte->setTimezone($zonaDatos)->toDateTimeString())
            ->when($asesor !== '', fn ($query) => $query->where('vendedor', $asesor))
            ->chunkById(500, function ($reportes) use ($catalogo, &$actividad, &$pendientes): void {
                foreach ($reportes as $reporte) {
                    $codigo = trim((string) $reporte->vendedor);
                    if ($codigo === '') {
                        continue;
                    }

                    $municipio = (float) $reporte->latitud !== 0.0 && (float) $reporte->longitud !== 0.0
                        ? $this->buscarMunicipio((string) $reporte->ciudad, $catalogo)
                        : null;

                    if ($municipio === null) {
                        $pendientes[$codigo] = ($pendientes[$codigo] ?? 0) + 1;
                        continue;
                    }

                    $fecha = $reporte->created_at->copy()->timezone('America/Bogota')->toDateString();
                    $clave = $fecha . '|' . $municipio['departamento_id'] . '|' . $municipio['municipio_id'];

                    $actividad[$codigo][$clave] ??= [
                        'fecha' => $fecha,
                        'municipio' => $municipio['municipio'],
                        'departamento' => $municipio['departamento'],
                        'registros' => 0,
                    ];
                    $actividad[$codigo][$clave]['registros']++;
                }
            });

        $codigos = $programacion->keys()->merge(array_keys($actividad))->merge(array_keys($pendientes));
        if ($asesor !== '') {
            $codigos->push($asesor);
        }

        $resumen = [];
        $detalle = [];

        foreach ($codigos->unique()->sort(SORT_STRING) as $codigo) {
            $filas = $programacion->get($codigo, collect());
            $plan = $filas->first();
            $ambiguo = $filas->pluck('plan_id')->unique()->count() > 1;
            $registros = $actividad[$codigo] ?? [];
            $programados = [];
            $sinCodigo = [];

            if (! $ambiguo) {
                foreach ($filas->whereNotNull('ciudad_id') as $fila) {
                    $dep = trim((string) $fila->codigo_departamento);
                    $mun = trim((string) $fila->codigo_ciudad);
                    if ($dep === '' || $mun === '') {
                        $sinCodigo[] = $fila;
                        continue;
                    }
                    $programados[$fila->fecha . '|' . $dep . '|' . $mun] = $fila;
                }
            }

            $cubiertos = array_intersect_key($programados, $registros);
            $total = count($programados) + count($sinCodigo);
            $cobertura = $total > 0 && $sinCodigo === []
                ? number_format(count($cubiertos) * 100 / $total, 1, ',', '.') . ' %'
                : '—';

            $estado = match (true) {
                $ambiguo => 'Múltiples planes',
                $plan === null => 'Sin plan',
                default => $plan->estado,
            };
            $resumen[] = [$codigo, $estado, $ambiguo ? '—' : $total, $ambiguo ? '—' : count($cubiertos), $cobertura, $pendientes[$codigo] ?? 0];

            foreach ($programados as $clave => $fila) {
                $cantidad = $registros[$clave]['registros'] ?? 0;
                $detalle[] = [
                    $codigo, $fila->fecha, $fila->ciudad, $fila->departamento, $cantidad,
                    $cantidad > 0 ? 'Cubierto' : 'Sin actividad identificada',
                ];
            }

            foreach ($sinCodigo as $fila) {
                $detalle[] = [$codigo, $fila->fecha, $fila->ciudad, $fila->departamento, '—', 'Programado sin códigos'];
            }

            foreach (array_diff_key($registros, $programados) as $grupo) {
                $detalle[] = [
                    $codigo, $grupo['fecha'], $grupo['municipio'], $grupo['departamento'],
                    $grupo['registros'],
                    match (true) {
                        $ambiguo => 'Múltiples planes',
                        $plan === null => 'Sin plan',
                        $sinCodigo !== [] => 'Cruce por verificar',
                        default => 'Actividad sin programación',
                    },
                ];
            }
        }

        $this->info("Cobertura mensual {$mes} hasta {$corte->subDay()->toDateString()}");
        $this->line('Cada municipio programado en una fecha cuenta una vez. Se incluyen todos los tipos de registro con municipio identificado.');
        $this->table(['Asesor', 'Plan', 'Municipios-día programados', 'Cubiertos', 'Cobertura', 'Registros por verificar'], $resumen);

        if ($asesor !== '' && $detalle !== []) {
            usort($detalle, fn (array $a, array $b) => [$a[1], $a[2], $a[3]] <=> [$b[1], $b[2], $b[3]]);
            $this->table(['Asesor', 'Fecha', 'Municipio', 'Departamento', 'Registros', 'Cruce'], $detalle);
        }

        return self::SUCCESS;
    }

    private function catalogoMunicipios(): array
    {
        $catalogo = [];

        $filas = DB::connection('sqlsrv')
            ->table('t013_mm_ciudades as c')
            ->join('t012_mm_deptos as d', function ($join): void {
                $join->on('d.f012_id', '=', 'c.f013_id_depto')
                    ->on('d.f012_id_pais', '=', 'c.f013_id_pais');
            })
            ->where('c.f013_id_pais', 169)
            ->get([
                'c.f013_id_depto as departamento_id',
                'c.f013_id as municipio_id',
                'd.f012_descripcion as departamento',
                'c.f013_descripcion as municipio',
            ]);

        foreach ($filas as $fila) {
            $municipio = array_map(fn ($dato) => trim((string) $dato), (array) $fila);
            $clave = $this->nombreTerritorial($municipio['departamento']) . '|' .
                $this->nombreTerritorial($municipio['municipio']);
            $codigos = $municipio['departamento_id'] . '|' . $municipio['municipio_id'];
            $catalogo[$clave][$codigos] = $municipio;
        }

        return $catalogo;
    }

    private function buscarMunicipio(string $direccion, array $catalogo): ?array
    {
        $partes = array_values(array_filter(
            array_map(fn ($parte) => $this->nombreTerritorial($parte), explode(',', $direccion)),
            fn ($parte) => $parte !== '' && $parte !== 'd c' && $parte !== 'dc'
        ));

        if (array_pop($partes) !== 'colombia' || count($partes) < 2) {
            return null;
        }

        $departamento = array_pop($partes);
        $municipio = array_pop($partes);
        $candidatos = $catalogo[$departamento . '|' . $municipio] ?? [];

        return count($candidatos) === 1 ? reset($candidatos) : null;
    }

    private function nombreTerritorial(string $nombre): string
    {
        $nombre = $this->normalizar($nombre);

        return match ($nombre) {
            'bogota d c', 'bogota dc', 'santafe de bogota', 'santa fe de bogota' => 'bogota',
            default => $nombre,
        };
    }

    private function normalizar(string $texto): string
    {
        $texto = Str::lower(Str::ascii($texto));

        return trim(preg_replace('/[^a-z0-9]+/', ' ', $texto) ?? '');
    }
}
