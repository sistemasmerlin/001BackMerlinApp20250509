<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Copia local de una publicación de Mercado Libre.
#[Fillable([
    'meli_cuenta_id',
    'item_id',
    'user_product_id',
    'seller_sku',
    'titulo',
    'logistic_type',
    'cantidad_meli',
    // cambio --- 13/10/2026: precio regular y precio en promoción, para comparar contra el
    // precio calculado del ERP. Antes el precio de MELI solo quedaba en el log.
    'precio_meli',
    'precio_promocion_meli',
    'status',
    'sub_status',
    'sincronizable',
    'motivo_no_sincronizable',
    'visto_en_meli_at',
])]
class MeliPublicacion extends Model
{
    protected $table = 'meli_publicaciones';

    /** Stock en bodega de MELI: contador aparte, no se escribe desde la API del vendedor. */
    public const LOGISTICA_FULL = 'fulfillment';

    /**
     * @return array<string, string>
     */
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
        return $this->belongsTo(MeliCuenta::class, 'meli_cuenta_id');
    }

    /**
     * Las que sí acepta escribir el sincronizador.
     */
    public function scopeSincronizables(Builder $query): Builder
    {
        return $query->where('sincronizable', true);
    }

    /**
     * Búsqueda por la referencia del ERP.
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
