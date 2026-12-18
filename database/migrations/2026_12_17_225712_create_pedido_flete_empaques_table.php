<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pedido_flete_empaques', function (Blueprint $table) {
            $table->id();

            $table->foreignId('pedido_id')
                ->unique()
                ->constrained('pedidos')
                ->cascadeOnDelete();

            $table->string('ciudad');
            $table->string('departamento');

            // Valor base por caja o lío, antes de ayuda.
            $table->decimal('valor_minimo', 18, 2);

            $table->unsignedInteger('cajas');
            $table->unsignedInteger('lios');

            $table->boolean('aplica_ayuda_flete');
            $table->decimal('porcentaje_cobrado', 5, 2);

            // Totales del cálculo por empaque.
            $table->decimal('valor_con_ayuda', 18, 2);
            $table->decimal('valor_sin_ayuda', 18, 2);

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pedido_flete_empaques');
    }
};