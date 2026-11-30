<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

// Una corrida de sincronización con Mercado Libre.
#[Fillable([
    'iniciada_at', 'finalizada_at', 'origen', 'simulacion', 'usuario_id', 'entorno', 'estado',
    'productos_erp', 'referencias_sin_publicacion', 'referencias_solo_excluidas',
    'referencias_sin_cambio', 'referencias_con_cambio', 'bolsillos_escritos',
    'bolsillos_con_error', 'publicaciones_sin_referencia_erp', 'mensaje', 'detalle',
])]
class SincronizacionCorrida extends Model
{
    protected $table = 'sincronizacion_corridas';

    // cambio --- 01/10/2026: sin la hora en el comentario; la corrida pasó a las 8:00 y la
    // hora vive en config('services.mercadolibre.sincronizacion').
    /** La lanzó la tarea programada diaria. */
    public const ORIGEN_PROGRAMADA = 'programada';

    /** La lanzó una persona. */
    public const ORIGEN_MANUAL = 'manual';

    public const ESTADO_EN_CURSO = 'en_curso';

    public const ESTADO_OK = 'ok';

    public const ESTADO_CON_ERRORES = 'con_errores';

    /** Ni siquiera se pudo consultar el ERP o Mercado Libre. */
    public const ESTADO_FALLIDA = 'fallida';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'iniciada_at' => 'datetime',
            'finalizada_at' => 'datetime',
            'simulacion' => 'boolean',
            'detalle' => 'array',
        ];
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }

    public function sincronizaciones(): HasMany
    {
        return $this->hasMany(InventarioSincronizacion::class, 'corrida_id');
    }

    public function etiqueta(): string
    {
        return match ($this->estado) {
            self::ESTADO_EN_CURSO => 'en curso',
            self::ESTADO_OK => $this->simulacion ? 'simulación completa' : 'sincronizada',
            self::ESTADO_CON_ERRORES => 'con errores',
            self::ESTADO_FALLIDA => 'fallida',
            default => $this->estado,
        };
    }

    /**
     * Hora de la corrida programada para mostrar, p. ej. "8:00 am".
     *
     * cambio --- 01/10/2026: las vistas tenían "6:00 am" escrito a mano; ahora leen la
     * misma clave que la tarea programada y no quedan desfasadas si la hora cambia.
     */
    public static function horaProgramada(): string
    {
        return Carbon::createFromFormat('H:i', config('services.mercadolibre.sincronizacion.hora'))->format('g:i a');
    }
}
