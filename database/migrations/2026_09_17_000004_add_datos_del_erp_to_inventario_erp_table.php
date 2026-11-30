<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// La tabla deja de editarse a mano y pasa a ser la foto de la
// última respuesta del API del ERP.
//
// visto_en_erp_at permite detectar una referencia que el ERP dejó de mandar: sin esa
// marca quedaría con su última cantidad para siempre, aparentando estar vigente.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventario_erp', function (Blueprint $table) {
            $table->string('marca', 120)->nullable()->after('descripcion');
            $table->timestamp('visto_en_erp_at')->nullable()->after('precio_marketplace_con_iva');
        });
    }

    public function down(): void
    {
        Schema::table('inventario_erp', function (Blueprint $table) {
            $table->dropColumn(['marca', 'visto_en_erp_at']);
        });
    }
};
