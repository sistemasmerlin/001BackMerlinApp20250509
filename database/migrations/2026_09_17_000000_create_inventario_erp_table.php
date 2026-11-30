<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Inventario del ERP simulado.
//
// Mientras el ERP no tenga API, esta tabla hace de fuente de verdad: se edita desde
// Merlin y los cambios de unidades se empujan a Mercado Libre. Tiene las mismas
// columnas que devolverá el API, para que el día que exista solo cambie de dónde se
// leen los datos y no la lógica de sincronización.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventario_erp', function (Blueprint $table) {
            $table->id();

            // Es el SELLER_SKU de Mercado Libre: el puente entre los dos sistemas.
            $table->string('referencia', 60)->unique();
            $table->string('descripcion', 200)->nullable();
            $table->unsignedInteger('unidades')->default(0);

            // Se guarda para cuando se habilite, pero hoy no se sincroniza (acordado el
            // 17/09/2026): antes hay que revisar promociones y automatización de precios.
            $table->decimal('precio_marketplace_con_iva', 14, 2)->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventario_erp');
    }
};
