<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PedidoFleteEmpaque extends Model
{
    protected $table = 'pedido_flete_empaques';

    protected $fillable = [
        'ciudad',
        'departamento',
        'valor_minimo',
        'cajas',
        'lios',
        'aplica_ayuda_flete',
        'porcentaje_cobrado',
        'valor_con_ayuda',
        'valor_sin_ayuda',
    ];

    protected $casts = [
        'valor_minimo' => 'decimal:2',
        'cajas' => 'integer',
        'lios' => 'integer',
        'aplica_ayuda_flete' => 'boolean',
        'porcentaje_cobrado' => 'decimal:2',
        'valor_con_ayuda' => 'decimal:2',
        'valor_sin_ayuda' => 'decimal:2',
    ];

    public function pedido()
    {
        return $this->belongsTo(Pedido::class);
    }
}