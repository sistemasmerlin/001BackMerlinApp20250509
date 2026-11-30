<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Una fila por corrida de sincronización.
//
// El detalle referencia por referencia sigue en inventario_sincronizaciones; aquí van
// los totales, que es lo que se mira para saber si la corrida de la mañana salió bien
// sin tener que leer 300 filas.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sincronizacion_corridas', function (Blueprint $table) {
            $table->id();

            $table->timestamp('iniciada_at');
            $table->timestamp('finalizada_at')->nullable();

            // programada (la tarea de las 6 am) o manual (alguien la lanzó)
            $table->string('origen');

            // Una corrida en simulación calcula todo pero no escribe en Mercado Libre.
            $table->boolean('simulacion')->default(true);

            $table->foreignId('usuario_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('entorno')->nullable();

            // en_curso | ok | con_errores | fallida
            $table->string('estado')->default('en_curso');

            $table->unsignedInteger('productos_erp')->default(0);
            $table->unsignedInteger('referencias_sin_publicacion')->default(0);
            $table->unsignedInteger('referencias_solo_excluidas')->default(0);
            $table->unsignedInteger('referencias_sin_cambio')->default(0);
            $table->unsignedInteger('referencias_con_cambio')->default(0);
            $table->unsignedInteger('bolsillos_escritos')->default(0);
            $table->unsignedInteger('bolsillos_con_error')->default(0);

            // Publicaciones de MELI cuyo SKU no viene en el API del ERP: no se tocan,
            // pero se cuentan para que alguien decida qué hacer con ellas.
            $table->unsignedInteger('publicaciones_sin_referencia_erp')->default(0);

            $table->text('mensaje')->nullable();
            $table->json('detalle')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sincronizacion_corridas');
    }
};
