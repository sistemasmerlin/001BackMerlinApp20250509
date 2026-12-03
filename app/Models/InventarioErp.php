<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class InventarioErp extends Model
{
    protected $table = 'inventario_erp';

    protected $fillable = [
        'referencia',
        'descripcion',
        'marca',
        'marca_atributo',
        'unidades',
        'precio_mas_iva',
        'precio_meli_calculado',
        'visto_en_erp_at',
    ];

    protected function casts(): array
    {
        return [
            'unidades' => 'integer',
            'visto_en_erp_at' => 'datetime',
            'precio_mas_iva' => 'decimal:2',
            'precio_meli_calculado' => 'decimal:2',
        ];
    }

    public function sincronizaciones(): HasMany
    {
        return $this->hasMany(
            InventarioSincronizacion::class
        )->latest('id');
    }

    public function ultimaSincronizacion(): HasOne
    {
        return $this->hasOne(
            InventarioSincronizacion::class
        )->latestOfMany();
    }

    /**
     * Determina si se debe reintentar la sincronización
     * aunque las unidades no hayan cambiado.
     *
     * Solo se reintenta cuando la última escritura falló.
     */
    public function requiereReintento(): bool
    {
        $ultima = $this->ultimaSincronizacion;

        return $ultima !== null && $ultima->fallo();
    }
}