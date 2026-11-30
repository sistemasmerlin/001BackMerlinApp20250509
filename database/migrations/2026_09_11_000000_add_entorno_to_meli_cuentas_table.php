<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Distingue la cuenta real del usuario de prueba.
//
// Mercado Libre no tiene un host de pruebas: api.mercadolibre.com es el mismo para
// todo. Lo único que separa producción de pruebas es CON QUÉ CUENTA se habla, así que
// el entorno tiene que vivir en la cuenta y no en la URL.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('meli_cuentas', function (Blueprint $table) {
            $table->string('entorno')->default('produccion')->after('nickname');
        });
    }

    public function down(): void
    {
        Schema::table('meli_cuentas', function (Blueprint $table) {
            $table->dropColumn('entorno');
        });
    }
};
