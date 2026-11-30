<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Ata cada escritura a la corrida que la hizo.
//
// Queda nullable porque el historial admite escrituras sin corrida: las de
// meli:probar-escritura, que se lanzan una por una desde la consola.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventario_sincronizaciones', function (Blueprint $table) {
            $table->foreignId('corrida_id')
                ->nullable()
                ->after('inventario_erp_id')
                ->constrained('sincronizacion_corridas')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('inventario_sincronizaciones', function (Blueprint $table) {
            $table->dropConstrainedForeignId('corrida_id');
        });
    }
};
