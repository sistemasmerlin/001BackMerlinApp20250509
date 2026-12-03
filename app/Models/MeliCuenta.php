<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MeliCuenta extends Model
{
    protected $fillable = [
        'seller_id',
        'nickname',
        'access_token',
        'refresh_token',
        'expires_at',
        'scopes',
        'entorno',
        'estado',
        'ultimo_error',
        'ultima_sincronizacion_at',
        'conectado_por',
    ];

    protected $hidden = [
        'access_token',
        'refresh_token',
    ];

    /** Conexión sana: se puede operar. */
    public const ESTADO_ACTIVA = 'active';

    /** Requiere autorización nuevamente. */
    public const ESTADO_REQUIERE_REAUTORIZACION = 'needs_reauth';

    /** El vendedor retiró el permiso. */
    public const ESTADO_REVOCADA = 'revoked';

    /** Cuenta real de la tienda. */
    public const ENTORNO_PRODUCCION = 'produccion';

    /** Usuario de prueba. */
    public const ENTORNO_PRUEBAS = 'pruebas';

    /**
     * Conversión de atributos.
     */
    protected function casts(): array
    {
        return [
            'access_token' => 'encrypted',
            'refresh_token' => 'encrypted',
            'expires_at' => 'datetime',
            'ultima_sincronizacion_at' => 'datetime',
        ];
    }

    /**
     * Cuenta conectada para el entorno solicitado.
     */
    public static function delEntorno(string $entorno): ?self
    {
        return static::query()
            ->where('entorno', $entorno)
            ->where('estado', self::ESTADO_ACTIVA)
            ->first();
    }

    /**
     * Usuario que autorizó la conexión.
     */
    public function conectadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'conectado_por');
    }

    /**
     * Determina si es necesario refrescar el token.
     */
    public function necesitaRefresco(int $margenSegundos = 600): bool
    {
        return $this->expires_at
            ->copy()
            ->subSeconds($margenSegundos)
            ->isPast();
    }

    /**
     * Determina si la cuenta está activa.
     */
    public function estaActiva(): bool
    {
        return $this->estado === self::ESTADO_ACTIVA;
    }

    /**
     * Marca la cuenta para una nueva autorización.
     */
    public function marcarParaReautorizar(string $motivo): void
    {
        $this->forceFill([
            'estado' => self::ESTADO_REQUIERE_REAUTORIZACION,
            'ultimo_error' => $motivo,
        ])->save();
    }
}