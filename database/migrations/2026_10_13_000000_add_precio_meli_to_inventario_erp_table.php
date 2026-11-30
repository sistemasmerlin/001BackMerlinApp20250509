<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// cambio --- 13/10/2026: el precio se separa en dos columnas para preparar su
// sincronización con Mercado Libre.
//
//   · precio_mas_iva        → el precio real, tal como lo entrega Merlin Admin.
//   · precio_meli_calculado → el que resulta de la fórmula (App\Services\Inventario\PrecioMeli)
//                             y es el que iría a Mercado Libre.
//
// La columna se llamaba precio_marketplace_con_iva y guardaba precio_mas_iva: el nombre
// hacía creer que ya era el precio de marketplace, cuando MELI está un 33 % por encima.
//
// marca_atributo es el valor del atributo MARCA del ERP ("CST", "Pirelli", "RINOVA
// BATTERY"), que es lo que decide si la referencia entra en precio. No es la columna
// 'marca', que trae otro dato del ERP ("CST TIRES", "BATERIAS RINOVA").
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventario_erp', function (Blueprint $table) {
            $table->renameColumn('precio_marketplace_con_iva', 'precio_mas_iva');
        });

        Schema::table('inventario_erp', function (Blueprint $table) {
            // Vacío cuando la referencia no entra en precio (marca fuera de la lista) o
            // cuando el ERP manda $0: nunca se calcula un precio a partir de cero.
            $table->decimal('precio_meli_calculado', 14, 2)->nullable()->after('precio_mas_iva');
            $table->string('marca_atributo', 120)->nullable()->after('marca');
        });
    }

    public function down(): void
    {
        Schema::table('inventario_erp', function (Blueprint $table) {
            $table->dropColumn(['precio_meli_calculado', 'marca_atributo']);
        });

        Schema::table('inventario_erp', function (Blueprint $table) {
            $table->renameColumn('precio_mas_iva', 'precio_marketplace_con_iva');
        });
    }
};
