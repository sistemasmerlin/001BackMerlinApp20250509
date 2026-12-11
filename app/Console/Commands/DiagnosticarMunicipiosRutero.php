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
        {fecha : Fecha en Colombia (AAAA-MM-DD)}
        {--asesor= : Código del asesor, incluidos los ceros iniciales}';

    protected $description = 'Identifica municipios en las direcciones históricas de visitas, sin modificar datos';

    public function handle(): int
    {
        $fecha = (string) $this->argument('fecha');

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
