<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// cambio --- 14/10/2026: une a su corrida las escrituras que quedaron sin corrida_id.
//
// La columna no estaba en el #[Fillable] de InventarioSincronizacion y Laravel la
// descartaba sin avisar: ninguna escritura hasta hoy la tiene. Sin ella el historial
// decía "manual" para todo y el reporte de sincronizaciones por fecha (que solo lista
// filas con corrida) quedaría vacío hacia atrás.
//
// Cada escritura se hace dentro de su corrida, así que cae entre iniciada_at y
// finalizada_at de una sola corrida que escribió (simulacion = 0). El 14/10/2026 las 346
// filas que no son pruebas cayeron cada una en exactamente una ventana. Las de
// meli:probar-escritura no tienen corrida y se dejan en null: se reconocen por la marca
// de 'mensaje' (ver InventarioSincronizacion::origen()).
return new class extends Migration
{
    public function up(): void
    {
        $corridas = DB::table('sincronizacion_corridas')
            ->where('simulacion', false)
            ->whereNotNull('finalizada_at')
            ->get(['id', 'iniciada_at', 'finalizada_at']);

        foreach ($corridas as $corrida) {
            DB::table('inventario_sincronizaciones')
                ->whereNull('corrida_id')
                ->whereBetween('created_at', [$corrida->iniciada_at, $corrida->finalizada_at])
                ->where(fn ($consulta) => $consulta
                    ->whereNull('mensaje')
                    ->orWhere(fn ($c) => $c
                        ->where('mensaje', 'not like', 'prueba de escritura%')
                        ->where('mensaje', 'not like', 'reversa de prueba de escritura%')))
                ->update(['corrida_id' => $corrida->id]);
        }
    }

    // Devuelve a null solo lo que up() pudo haber llenado: las filas hasta la 353, la última
    // escrita sin corrida_id. Por id y no por fecha: una corrida de hoy posterior a la
    // corrección ya trae su corrida_id legítimo y no debe perderlo.
    public function down(): void
    {
        DB::table('inventario_sincronizaciones')
            ->where('id', '<=', 353)
            ->update(['corrida_id' => null]);
    }
};
