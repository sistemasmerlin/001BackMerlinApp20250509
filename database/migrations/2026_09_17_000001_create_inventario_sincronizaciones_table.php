<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Historial de escrituras de stock hacia Mercado Libre.
//
// Cada vez que un cambio de unidades se sincroniza queda aquí quién lo hizo, qué valor
// se escribió y cómo le fue en cada bolsillo. Sin esto, un descuadre en MELI no tendría
// forma de rastrearse hasta la persona y el momento que lo provocó.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventario_sincronizaciones', function (Blueprint $table) {
            $table->id();

            // nullOnDelete y la referencia copiada como texto: eliminar una referencia del
            // inventario no debe borrar la traza de lo que se escribió en MELI con ella.
            $table->foreignId('inventario_erp_id')->nullable()->constrained('inventario_erp')->nullOnDelete();
            $table->string('referencia', 60)->index();

            $table->unsignedInteger('cantidad');
            $table->unsignedInteger('cantidad_anterior')->nullable();

            $table->foreignId('usuario_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('entorno')->nullable();

            // ok | parcial | error | sin_cambios | sin_publicaciones
            $table->string('resultado');

            $table->unsignedInteger('bolsillos_escritos')->default(0);
            $table->unsignedInteger('bolsillos_sin_cambio')->default(0);
            $table->unsignedInteger('bolsillos_excluidos')->default(0);
            $table->unsignedInteger('bolsillos_con_error')->default(0);

            $table->text('mensaje')->nullable();

            // El plan completo tal como se ejecutó: bolsillos, publicaciones y resultado
            // de cada escritura.
            $table->json('detalle')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventario_sincronizaciones');
    }
};
