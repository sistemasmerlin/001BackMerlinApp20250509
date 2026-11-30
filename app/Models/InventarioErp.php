<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

// Una referencia del inventario, tal como la devuelve el API del
// ERP. Ya no se edita a mano: la corrida diaria la sobrescribe con la última respuesta.
#[Fillable([
    'referencia',
    'descripcion',
    'marca',
    // cambio --- 13/10/2026: valor del atributo MARCA del ERP; decide si la referencia
    // entra en precio (PrecioMeli::MARCAS_CON_PRECIO).
    'marca_atributo',
    'unidades',
    // cambio --- 13/10/2026: antes precio_marketplace_con_iva. Se separa el precio real
    // del ERP (precio_mas_iva) del que se calcula para Mercado Libre.
    'precio_mas_iva',
    'precio_meli_calculado',
    'visto_en_erp_at',
])]
class InventarioErp extends Model
{
    protected $table = 'inventario_erp';

    /**
     * @return array<string, string>
     */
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
        return $this->hasMany(InventarioSincronizacion::class)->latest('id');
    }

    public function ultimaSincronizacion(): HasOne
    {
        return $this->hasOne(InventarioSincronizacion::class)->latestOfMany();
    }

    /**
     * ¿Hay que volver a sincronizar aunque las unidades no hayan cambiado?
     *
     * Solo cuando la última escritura no terminó bien. Fuera de ese caso, guardar sin
     * cambiar unidades NO debe escribir en MELI: el ERP simulado todavía no se entera de
     * las ventas, y reescribir su número pisaría las unidades que ya se vendieron.
     */
    public function requiereReintento(): bool
    {
        $ultima = $this->ultimaSincronizacion;

        return $ultima !== null && $ultima->fallo();
    }
}
