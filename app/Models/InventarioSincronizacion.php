<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

class InventarioSincronizacion extends Model
{
    protected $table = 'inventario_sincronizaciones';

    protected $fillable = [
        'inventario_erp_id',
        'corrida_id',
        'referencia',
        'cantidad',
        'cantidad_anterior',
        'usuario_id',
        'entorno',
        'resultado',
        'bolsillos_escritos',
        'bolsillos_sin_cambio',
        'bolsillos_excluidos',
        'bolsillos_con_error',
        'mensaje',
        'detalle',
    ];

    /** Todos los bolsillos se escribieron correctamente. */
    public const RESULTADO_OK = 'ok';

    /** Algunos bolsillos se escribieron y otros fallaron. */
    public const RESULTADO_PARCIAL = 'parcial';

    /** No se escribió ningún bolsillo. */
    public const RESULTADO_ERROR = 'error';

    /** MELI ya tenía la cantidad correspondiente. */
    public const RESULTADO_SIN_CAMBIOS = 'sin_cambios';

    /** No existen publicaciones activas ni pausadas. */
    public const RESULTADO_SIN_PUBLICACIONES = 'sin_publicaciones';

    protected function casts(): array
    {
        return [
            'cantidad' => 'integer',
            'cantidad_anterior' => 'integer',
            'detalle' => 'array',
        ];
    }

    public function inventario(): BelongsTo
    {
        return $this->belongsTo(
            InventarioErp::class,
            'inventario_erp_id'
        );
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'usuario_id'
        );
    }

    public function corrida(): BelongsTo
    {
        return $this->belongsTo(
            SincronizacionCorrida::class,
            'corrida_id'
        );
    }

    public function fallo(): bool
    {
        return in_array(
            $this->resultado,
            [
                self::RESULTADO_ERROR,
                self::RESULTADO_PARCIAL,
            ],
            true
        );
    }

    /**
     * Origen de la escritura para el historial.
     */
    public function origen(): string
    {
        $mensaje = (string) $this->mensaje;

        return match (true) {
            $this->corrida_id !== null =>
                'corrida #'.$this->corrida_id,

            str_starts_with(
                $mensaje,
                'reversa de prueba de escritura'
            ) => 'reversa de prueba',

            str_starts_with(
                $mensaje,
                'prueba de escritura'
            ) => 'prueba de escritura',

            default => 'manual',
        };
    }

    /**
     * Determina si se modificaron precios, unidades o ambos.
     */
    public function tipoDeCambio(): string
    {
        $detalle = $this->bolsillos();

        $precio = $detalle->contains(
            fn (array $b) => array_key_exists('precio_nuevo', $b)
        );

        $unidades = $detalle->contains(
            fn (array $b) => array_key_exists('nueva', $b)
        );

        return match (true) {
            $precio && $unidades => 'precio y unidades',
            $precio => 'precio',
            default => 'unidades',
        };
    }

    /**
     * Entradas del detalle por bolsillo o publicación.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function bolsillos(): Collection
    {
        return collect($this->detalle ?? [])
            ->filter(fn ($b) => is_array($b))
            ->values();
    }

    /**
     * Unidades existentes en MELI antes de la escritura.
     */
    public function unidadesAntes(): ?string
    {
        return $this->valoresAntes(
            'nueva',
            'actual',
            fn (int $v) => (string) $v
        );
    }

    /**
     * Unidades escritas en MELI.
     */
    public function unidadesDespues(): ?int
    {
        return $this->bolsillos()->contains(
            fn (array $b) => array_key_exists('nueva', $b)
        )
            ? (int) $this->cantidad
            : null;
    }

    /**
     * Precio existente antes de la escritura.
     */
    public function precioAntes(): ?string
    {
        return $this->valoresAntes(
            'precio_nuevo',
            'precio_actual',
            fn (int $v) => '$ '.number_format($v, 0, ',', '.')
        );
    }

    /**
     * Precio escrito en Mercado Libre.
     */
    public function precioDespues(): ?int
    {
        $nuevo = $this->bolsillos()->first(
            fn (array $b) => isset($b['precio_nuevo'])
        );

        return $nuevo
            ? (int) $nuevo['precio_nuevo']
            : null;
    }

    /**
     * Determina si se escribió al menos un bolsillo.
     */
    public function escribioAlgo(): bool
    {
        return $this->bolsillos()->contains(
            fn (array $b) => ($b['resultado'] ?? null) === 'ok'
        );
    }

    /**
     * Cantidad de bolsillos o publicaciones no escritos.
     */
    public function sinEscribir(): int
    {
        return $this->bolsillos()
            ->reject(
                fn (array $b) => ($b['resultado'] ?? null) === 'ok'
            )
            ->count();
    }

    /**
     * Verificación posterior de la escritura en MELI.
     */
    public function confirmadoEnMeli(): bool
    {
        $escritos = $this->bolsillos()
            ->where('resultado', 'ok');

        return $escritos->isNotEmpty()
            && $escritos->every(
                fn (array $b) => ($b['verificado'] ?? null) === true
            );
    }

    /**
     * Usuario o proceso que realizó la sincronización.
     */
    public function quien(): string
    {
        return $this->usuario?->name
            ?? $this->corrida?->usuario?->name
            ?? (
                $this->corrida?->origen === SincronizacionCorrida::ORIGEN_PROGRAMADA
                    ? 'programada '.SincronizacionCorrida::horaProgramada()
                    : 'consola'
            );
    }

    /**
     * @param callable(int): string $formato
     */
    private function valoresAntes(
        string $claveNueva,
        string $claveAntes,
        callable $formato
    ): ?string {
        $antes = $this->bolsillos()
            ->filter(
                fn (array $b) =>
                    array_key_exists($claveNueva, $b)
                    && isset($b[$claveAntes])
            )
            ->map(
                fn (array $b) => (int) $b[$claveAntes]
            );

        if ($antes->isEmpty()) {
            return null;
        }

        return (
            $antes->unique()->count() > 1
                ? $antes
                : $antes->unique()
        )->map($formato)->implode(' · ');
    }

    /**
     * Etiqueta del resultado para los listados.
     */
    public function etiqueta(): string
    {
        return match ($this->resultado) {
            self::RESULTADO_OK => 'sincronizado',
            self::RESULTADO_PARCIAL => 'sincronización parcial',
            self::RESULTADO_ERROR => 'falló',
            self::RESULTADO_SIN_CAMBIOS => 'sin cambios en MELI',
            self::RESULTADO_SIN_PUBLICACIONES => 'sin publicaciones',
            default => $this->resultado,
        };
    }
}