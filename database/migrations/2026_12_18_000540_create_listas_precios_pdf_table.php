<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('listas_precios_pdf', function (Blueprint $table) {
            $table->string('id', 64)->primary();
            $table->string('marca', 150);
            $table->string('lista', 3);
            $table->string('ruta');
            $table->unsignedInteger('productos');
            $table->timestamp('generado_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('listas_precios_pdf');
    }
};
