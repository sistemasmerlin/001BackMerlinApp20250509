<?php

namespace App\Services\Inventario;

class PrecioMeli
{
    /**
     * Marcas exactas: se conservan los nombres antiguos y se agregan sus nombres
     * en el criterio 003 de la consulta SQL. Solo afectan cálculo y reporte;
     * la escritura de precios está desactivada en SincronizadorDiario.
     *
     * @var list<string>
     */
    public const MARCAS_CON_PRECIO = [
        'Rinova Tires',
        'CST',
        'CST TIRES',
        'Pirelli',
        'PIRELLI RADIAL',
        'WDT-HAK-Forerunner',
        'HAKUBA - ARMOR - WDT',
        'FORERUNNER',
        'WDT',
        'WORCRAFT',
        'WORCRAFT - RINOVA ATV',
        'RINOVA BATTERY',
        'BATERIAS RINOVA',
    ];

    public const PORCENTAJE = 23;

    public const IVA_PORCENTAJE = 19;

    private const ATRIBUTO_DE_MARCA = 'MARCA';

    /** Se conserva por compatibilidad con otros consumidores del cliente API anterior. */
    public static function marcaDe(?array $atributos): ?string
    {
        foreach ($atributos ?? [] as $atributo) {
            if (self::normalizar($atributo['nombre'] ?? null) === self::ATRIBUTO_DE_MARCA) {
                $valor = trim((string) ($atributo['valor'] ?? ''));

                return $valor !== '' ? $valor : null;
            }
        }

        return null;
    }

    public static function aplicaA(?string $marca): bool
    {
        return $marca !== null && in_array(
            self::normalizar($marca),
            array_map(self::normalizar(...), self::MARCAS_CON_PRECIO),
            true
        );
    }

    /**
     * Compatible con los controladores existentes: recibe precio_mas_iva (ya tiene 19 %).
     * Solo agrega el 23 %. Nunca vuelve a aplicar el IVA.
     * Equivale a precio_1 × 1,23 × 1,19, redondeado al peso.
     */
    public static function calcular(float|int|string|null $precioMasIva): ?int
    {
        return self::redondearPrecio($precioMasIva, 1 + self::PORCENTAJE / 100);
    }

    /** Alternativa para quien tiene precio_1 SIN IVA. No usar sobre precio_mas_iva. */
    public static function calcularDesdePrecioBase(float|int|string|null $precioBase): ?int
    {
        return self::redondearPrecio(
            $precioBase,
            (1 + self::PORCENTAJE / 100) * (1 + self::IVA_PORCENTAJE / 100)
        );
    }

    private static function redondearPrecio(float|int|string|null $valor, float $factor): ?int
    {
        if ($valor === null || ! is_numeric($valor)) {
            return null;
        }

        $precio = (float) $valor * $factor;

        if (! is_finite($precio) || $precio <= 0 || $precio >= PHP_INT_MAX) {
            return null;
        }

        $redondeado = (int) round($precio, 0, PHP_ROUND_HALF_UP);

        return $redondeado > 0 ? $redondeado : null;
    }

    private static function normalizar(?string $texto): string
    {
        return mb_strtoupper(trim((string) $texto));
    }
}
