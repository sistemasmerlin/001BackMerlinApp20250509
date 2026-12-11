<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {

            $table->string('tipo_ruta', 20)
                ->nullable()
                ->after('categoria_asesor');

            $table->decimal('valor_viaticos', 12, 2)
                ->nullable()
                ->after('tipo_ruta');

        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {

            $table->dropColumn([
                'tipo_ruta',
                'valor_viaticos',
            ]);

        });
    }
};