<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Copia local del catálogo de Mercado Libre.
//
// Sin esta tabla, cada actualización de stock tendría que preguntarle a MELI a qué
// publicación corresponde una referencia del ERP — cientos de llamadas de más contra
// una cuota de 1.500 por minuto. Guardando lo que MELI tiene hoy, Merlin compara en
// local y escribe únicamente lo que cambió.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('meli_publicaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meli_cuenta_id')->constrained('meli_cuentas')->cascadeOnDelete();

            $table->string('item_id')->index();

            // Varias publicaciones comparten un mismo user_product (114 de las 477 del
            // catálogo actual). MELI propaga el stock a todas las que lo comparten, así
            // que la escritura se agrupa por aquí y no por item_id: ahorra un 24% de
            // llamadas y evita escribir dos veces el mismo valor.
            $table->string('user_product_id')->nullable()->index();

            // El SELLER_SKU es la referencia del ERP. Es el puente entre los dos mundos.
            $table->string('seller_sku')->nullable()->index();

            $table->string('titulo')->nullable();
            $table->string('logistic_type')->nullable();
            $table->unsignedInteger('cantidad_meli')->default(0);
            $table->string('status')->nullable();
            $table->string('sub_status')->nullable();

            // Las publicaciones en Full tienen su stock en la bodega de MELI, que es un
            // contador independiente del inventario propio. Escribirles el número del ERP
            // provoca sobreventa, así que quedan marcadas y el sincronizador las salta.
            $table->boolean('sincronizable')->default(true);
            $table->string('motivo_no_sincronizable')->nullable();

            $table->timestamp('visto_en_meli_at')->nullable();
            $table->timestamps();

            $table->unique(['meli_cuenta_id', 'item_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meli_publicaciones');
    }
};
