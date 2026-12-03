<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MeliPublicacion extends Model
{
    protected $table = 'meli_publicaciones';

    protected $fillable = [
        'meli_cuenta_id',
        'item_id',
        'user_product_id',
        'seller_sku',
        'titulo',
        'logistic_type',
        'cantidad_meli',
        'precio_meli',
        'precio_promocion_meli',
        'status',
        'sub_status',
        'sincronizable',
        'motivo_no_sincronizable',
        'visto_en_meli_at',
    ];

    /** Stock en bodega de MELI. */
    public const LOGISTICA_FULL = 'fulfillment';

    protected function casts(): array
    {
        return [
            'cantidad_meli' => 'integer',
            'precio_meli' => 'decimal:2',
            'precio_promocion_meli' => 'decimal:2',
            'sincronizable' => 'boolean',
            'visto_en_meli_at' => 'datetime',
        ];
    }

    public function cuenta(): BelongsTo
    {
        return $this->belongsTo(
            MeliCuenta::class,
            'meli_cuenta_id'
        );
    }

    /**
     * Las publicaciones que acepta escribir el sincronizador.
     */
    public function scopeSincronizables(Builder $query): Builder
    {
        return $query->where('sincronizable', true);
    }

    /**
     * Búsqueda por referencia del ERP.
     */
    public function scopePorSku(Builder $query, string $sku): Builder
    {
        return $query->where('seller_sku', $sku);
    }

    public function esFull(): bool
    {
        return $this->logistic_type === self::LOGISTICA_FULL;
    }
}