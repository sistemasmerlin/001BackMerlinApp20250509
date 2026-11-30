<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// cambio --- 13/10/2026: el catálogo local guarda el precio de cada publicación. Hasta
// hoy el precio de MELI solo iba al log de auditoría, y sin tenerlo en la tabla la
// corrida no puede compararlo contra el precio calculado del ERP.
//
// Son dos columnas porque con una promoción activa Mercado Libre devuelve dos precios:
//   · precio_meli           → el precio regular (original_price si hay promoción, price si no).
//                             Es el que se compara y el que se escribiría.
//   · precio_promocion_meli → lo que ve el comprador mientras dura la promoción; vacío
//                             si no hay. Compararlo contra el calculado daría diferencias
//                             falsas (10 el 13/10/2026).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('meli_publicaciones', function (Blueprint $table) {
            $table->decimal('precio_meli', 14, 2)->nullable()->after('cantidad_meli');
            $table->decimal('precio_promocion_meli', 14, 2)->nullable()->after('precio_meli');
        });
    }

    public function down(): void
    {
        Schema::table('meli_publicaciones', function (Blueprint $table) {
            $table->dropColumn(['precio_meli', 'precio_promocion_meli']);
        });
    }
};
