<?php

namespace App\Services\Rutero;

use App\Models\ReporteVisita;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CoberturaMensualRutero
{
    public function calcular(string $mes, string $asesor = ''): array
    {
        $inicio = CarbonImmutable::parse($mes . '-01', 'America/Bogota')->startOfDay();
        $hoy = CarbonImmutable::today('America/Bogota');
        $fin = $inicio->addMonth();
        $corte = $fin->lessThanOrEqualTo($hoy->addDay()) ? $fin : $hoy->addDay();

        if ($inicio->greaterThanOrEqualTo($corte)) {
            return ['corte' => null, 'resumen' => [], 'detalle' => []];
        }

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

            $enFecha = array_intersect_key($registros, $programados);
            $restantes = array_diff_key($registros, $enFecha);
            $otraFecha = $sinCodigo === [] ? $this->relacionarOtrasFechas(
                array_diff_key($programados, $enFecha),
                $restantes
            ) : [];

            foreach ($otraFecha as $ejecutada) {
                unset($restantes[$ejecutada]);
            }

            $total = count($programados) + count($sinCodigo);
            $ejecutados = count($enFecha) + count($otraFecha);
            $mostrarCobertura = $total > 0 && $sinCodigo === [];
            $estado = match (true) {
                $ambiguo => 'Múltiples planes',
                $plan === null => 'Sin plan',
                default => $plan->estado,
            };

            $resumen[] = [
                $codigo,
                $estado,
                $ambiguo ? '—' : $total,
                count($enFecha),
                count($otraFecha),
                $mostrarCobertura ? number_format(count($enFecha) * 100 / $total, 1, ',', '.') . ' %' : '—',
                $mostrarCobertura ? number_format($ejecutados * 100 / $total, 1, ',', '.') . ' %' : '—',
                $pendientes[$codigo] ?? 0,
            ];

            $municipiosProgramados = [];
            foreach ($programados as $clave => $fila) {
                $municipiosProgramados[substr($clave, 11)] = true;
                $grupo = $enFecha[$clave] ?? $registros[$otraFecha[$clave] ?? ''] ?? null;
                $fechaEjecutada = $grupo['fecha'] ?? null;
                $detalle[] = [
                    $codigo, $fila->fecha, $fechaEjecutada ?? '—', $fila->ciudad, $fila->departamento,
                    $fechaEjecutada === null ? '—' : $this->diferenciaDias((string) $fila->fecha, $fechaEjecutada),
                    $grupo['registros'] ?? 0,
                    match (true) {
                        isset($enFecha[$clave]) => 'Cumplido en fecha',
                        isset($otraFecha[$clave]) => 'Ejecutado en otra fecha',
                        default => 'Sin actividad identificada',
                    },
                ];
            }

            foreach ($sinCodigo as $fila) {
                $detalle[] = [
                    $codigo, $fila->fecha, '—', $fila->ciudad, $fila->departamento, '—', '—', 'Programado sin códigos',
                ];
            }

            foreach ($restantes as $clave => $grupo) {
                $detalle[] = [
                    $codigo, '—', $grupo['fecha'], $grupo['municipio'], $grupo['departamento'], '—', $grupo['registros'],
                    match (true) {
                        $ambiguo => 'Múltiples planes',
                        $plan === null => 'Sin plan',
                        $sinCodigo !== [] => 'Cruce por verificar',
                        isset($municipiosProgramados[substr($clave, 11)]) => 'Actividad adicional en municipio programado',
                        default => 'Actividad en municipio sin programación',
                    },
                ];
            }
        }


        usort($detalle, fn (array $a, array $b) =>
            [$a[1] === '—' ? $a[2] : $a[1], $a[3], $a[4]]
            <=> [$b[1] === '—' ? $b[2] : $b[1], $b[3], $b[4]]
        );

        return [
            'corte' => $corte->subDay()->toDateString(),
            'resumen' => $resumen,
            'detalle' => $asesor !== '' ? $detalle : [],
        ];
    }

    /**
     * @return array<string, string> Fecha programada por municipio => ejecución asignada.
     */
    private function relacionarOtrasFechas(array $programados, array $registros): array
    {
        $ejecutadosPorMunicipio = [];
        foreach ($registros as $claveEjecutada => $grupo) {
            $ejecutadosPorMunicipio[substr($claveEjecutada, 11)][$claveEjecutada] = $grupo['fecha'];
        }

        $candidatos = [];
        foreach ($programados as $claveProgramada => $fila) {
            $municipio = substr($claveProgramada, 11);
            foreach ($ejecutadosPorMunicipio[$municipio] ?? [] as $claveEjecutada => $fecha) {
                $candidatos[] = [
                    abs($this->diferenciaDias((string) $fila->fecha, $fecha)),
                    $claveProgramada,
                    $claveEjecutada,
                ];
            }
        }

        // Priorizar menor distancia. En empate, primero la fecha programada y luego la ejecutada más antigua.
        usort($candidatos, fn (array $a, array $b) => $a <=> $b);

        $asignadas = [];
        $usadas = [];
        foreach ($candidatos as [, $programada, $ejecutada]) {
            if (isset($asignadas[$programada]) || isset($usadas[$ejecutada])) {
                continue;
            }
            $asignadas[$programada] = $ejecutada;
            $usadas[$ejecutada] = true;
        }

        return $asignadas;
    }

    private function diferenciaDias(string $programada, string $ejecutada): int
    {
        return (int) CarbonImmutable::parse($programada, 'America/Bogota')
            ->diffInDays(CarbonImmutable::parse($ejecutada, 'America/Bogota'), false);
    }

    public function catalogoMunicipios(): array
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

    public function buscarMunicipio(string $direccion, array $catalogo): ?array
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
