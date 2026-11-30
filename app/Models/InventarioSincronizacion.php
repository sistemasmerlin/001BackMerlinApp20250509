<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

// Un intento de escribir el stock o el precio de una referencia en MELI.
#[Fillable([
    'inventario_erp_id',
    // Sin él aquí, Laravel lo descarta en silencio y el historial muestra "manual".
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
])]
class InventarioSincronizacion extends Model
{
    protected $table = 'inventario_sincronizaciones';

    /** Todos los bolsillos que había que escribir se escribieron. */
    public const RESULTADO_OK = 'ok';

    /** Algunos bolsillos se escribieron y otros fallaron. */
    public const RESULTADO_PARCIAL = 'parcial';

    /** No se escribió ningún bolsillo, o ni siquiera se pudo consultar MELI. */
    public const RESULTADO_ERROR = 'error';

    /** MELI ya tenía esa cantidad en todos los bolsillos. */
    public const RESULTADO_SIN_CAMBIOS = 'sin_cambios';

    /** La referencia no tiene publicaciones activas ni pausadas. */
    public const RESULTADO_SIN_PUBLICACIONES = 'sin_publicaciones';

    /**
     * @return array<string, string>
     */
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
        return $this->belongsTo(InventarioErp::class, 'inventario_erp_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }

    public function corrida(): BelongsTo
    {
        return $this->belongsTo(SincronizacionCorrida::class, 'corrida_id');
    }

    public function fallo(): bool
    {
        return in_array($this->resultado, [self::RESULTADO_ERROR, self::RESULTADO_PARCIAL], true);
    }

    /**
     * De dónde salió la escritura, para el historial de actualizaciones.
     *
     * Escriben en MELI la corrida y meli:probar-escritura. La prueba no tiene
     * corrida_id; se reconoce por la marca que deja en 'mensaje' (ver
     * ProbarEscrituraMeli::MARCA). Si esa marca cambia, hay que cambiarla aquí también.
     */
    public function origen(): string
    {
        $mensaje = (string) $this->mensaje;

        return match (true) {
            $this->corrida_id !== null => 'corrida #'.$this->corrida_id,
            str_starts_with($mensaje, 'reversa de prueba de escritura') => 'reversa de prueba',
            str_starts_with($mensaje, 'prueba de escritura') => 'prueba de escritura',
            // Las primeras escrituras salían de la pantalla, una por una, antes de las corridas.
            default => 'manual',
        };
    }

    /**
     * Qué se cambió en Mercado Libre con esta escritura: "unidades", "precio" o los dos.
     *
     * Se lee del detalle: 'nueva' es el stock escrito; 'precio_actual' y 'precio_nuevo',
     * el precio que había y el que se escribió. Sin ninguna de las dos se asume unidades
     * (las escrituras más viejas).
     */
    public function tipoDeCambio(): string
    {
        $detalle = $this->bolsillos();
        $precio = $detalle->contains(fn (array $b) => array_key_exists('precio_nuevo', $b));
        $unidades = $detalle->contains(fn (array $b) => array_key_exists('nueva', $b));

        return match (true) {
            $precio && $unidades => 'precio y unidades',
            $precio => 'precio',
            default => 'unidades',
        };
    }

    /**
     * Las entradas del detalle: una por bolsillo (stock) o por publicación (precio). Los
     * métodos de abajo arman las columnas del Historial y de la ficha.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function bolsillos(): Collection
    {
        return collect($this->detalle ?? [])->filter(fn ($b) => is_array($b))->values();
    }

    /**
     * Lo que había en MELI antes de escribir el stock: un número si todos los bolsillos
     * tenían lo mismo, uno por bolsillo si no ("69 · 70"). No se suman: cada bolsillo es un
     * stock aparte. Null si esta escritura no fue de unidades.
     */
    public function unidadesAntes(): ?string
    {
        return $this->valoresAntes('nueva', 'actual', fn (int $v) => (string) $v);
    }

    /** Las unidades que se escribieron, o null si esta escritura no fue de unidades. */
    public function unidadesDespues(): ?int
    {
        return $this->bolsillos()->contains(fn (array $b) => array_key_exists('nueva', $b))
            ? (int) $this->cantidad
            : null;
    }

    /** Lo que había de precio en MELI, con el mismo criterio que unidadesAntes(). */
    public function precioAntes(): ?string
    {
        return $this->valoresAntes('precio_nuevo', 'precio_actual', fn (int $v) => '$ '.number_format($v, 0, ',', '.'));
    }

    /** El precio que se escribió, o null si esta escritura no fue de precio. */
    public function precioDespues(): ?int
    {
        $nuevo = $this->bolsillos()->first(fn (array $b) => isset($b['precio_nuevo']));

        return $nuevo ? (int) $nuevo['precio_nuevo'] : null;
    }

    /** ¿Se escribió al menos un bolsillo? */
    public function escribioAlgo(): bool
    {
        return $this->bolsillos()->contains(fn (array $b) => ($b['resultado'] ?? null) === 'ok');
    }

    /** Bolsillos o publicaciones que no se escribieron. */
    public function sinEscribir(): int
    {
        return $this->bolsillos()->reject(fn (array $b) => ($b['resultado'] ?? null) === 'ok')->count();
    }

    /** Solo meli:probar-escritura relee MELI después de escribir; la corrida no. */
    public function confirmadoEnMeli(): bool
    {
        $escritos = $this->bolsillos()->where('resultado', 'ok');

        return $escritos->isNotEmpty() && $escritos->every(fn (array $b) => ($b['verificado'] ?? null) === true);
    }

    /**
     * Quién: la persona que lanzó la escritura o la corrida; sin persona, la tarea
     * programada o la consola. Usa 'usuario' y 'corrida.usuario': cargarlas con with().
     */
    public function quien(): string
    {
        return $this->usuario?->name
            ?? $this->corrida?->usuario?->name
            ?? ($this->corrida?->origen === SincronizacionCorrida::ORIGEN_PROGRAMADA
                ? 'programada '.SincronizacionCorrida::horaProgramada()
                : 'consola');
    }

    /**
     * @param  callable(int): string  $formato
     */
    private function valoresAntes(string $claveNueva, string $claveAntes, callable $formato): ?string
    {
        $antes = $this->bolsillos()
            ->filter(fn (array $b) => array_key_exists($claveNueva, $b) && isset($b[$claveAntes]))
            ->map(fn (array $b) => (int) $b[$claveAntes]);

        if ($antes->isEmpty()) {
            return null;
        }

        return ($antes->unique()->count() > 1 ? $antes : $antes->unique())->map($formato)->implode(' · ');
    }

    /**
     * Texto corto para listados. En minúscula y sin color: se muestra en vistas de reporte.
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
