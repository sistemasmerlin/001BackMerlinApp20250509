<?php

namespace App\Services\Inventario;

// cambio --- 13/10/2026: la regla del precio que va a Mercado Libre, en un solo sitio.

class PrecioMeli
{
    /**
     * ┌───────────────────────────────────────────────────────────────────────┐
     * │  MARCAS QUE SÍ RECIBEN PRECIO                                         │
     * │                                                                       │
     * │  Para agregar o quitar una marca: una línea de esta lista.            │
     * │  Tiene que ser IGUAL al valor del ERP (no "contiene"): con            │
     * │  "contiene", poner WDT arrastraría también WDT-HAK-Forerunner.        │
     * │  Mayúsculas y minúsculas dan lo mismo.                                │
     * │                                                                       │
     * │  Valores que mandaba el ERP el 13/10/2026:                            │
     * │      llantas  → Rinova Tires, CST, Pirelli, WDT-HAK-Forerunner,       │
     * │                 WDT, WORCRAFT                                         │
     * │      baterías → RINOVA BATTERY                                        │
     * │                                                                       │
     * │  Vacía = ninguna referencia entra en precio.                          │
     * └───────────────────────────────────────────────────────────────────────┘
     *
     * @var list<string>
     */
    public const MARCAS_CON_PRECIO = [
  
        'Rinova Tires',
        'CST',
        'Pirelli',
        'WDT-HAK-Forerunner',
        'WDT',
        'WORCRAFT',
        'RINOVA BATTERY',
    ];

    /**
     * Porcentaje que se le suma a precio_mas_iva. Es 33 exacto y no 33,006: con 33 las 322
     * publicaciones que ya seguían la regla coinciden al peso; con 33,006 no coincide
     * ninguna y la primera corrida las reescribiría todas por $2 a $49.
     */
    public const PORCENTAJE = 33;

    /**
     * Nombre del atributo del ERP que trae la marca. Las llantas lo mandan como "MARCA"
     * (código marca_llantas) y las baterías como "Marca" (código Marca): se busca por
     * nombre y sin distinguir mayúsculas para que entren las dos con una sola regla.
     * Ningún otro producto trae un atributo con ese nombre, y eso es lo que deja fuera a
     * iluminación y repuestos aunque alguien agregue su marca a la lista por error.
     */
    private const ATRIBUTO_DE_MARCA = 'MARCA';

    /**
     * Valor del atributo MARCA de un producto del ERP, o null si no lo trae.
     *
     * @param  array<int, array<string, mixed>>|null  $atributos  El arreglo 'atributos' tal como llega
     */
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

    /**
     * ¿Esta marca está en la lista de las que reciben precio?
     */
    public static function aplicaA(?string $marca): bool
    {
        if ($marca === null) {
            return false;
        }

        return in_array(
            self::normalizar($marca),
            array_map(self::normalizar(...), self::MARCAS_CON_PRECIO),
            true
        );
    }

    /**
     * El precio para Mercado Libre: REDONDEAR(precio_mas_iva × 1,33; 0).
     *
     * Devuelve null con un precio vacío o en 0: nunca se manda $0 a MELI. El ERP entrega
     * $0 en algunas referencias sin disponible (24 el 13/10/2026) y calcular sobre eso
     * dejaría la publicación gratis.
     */
    public static function calcular(float|int|string|null $precioMasIva): ?int
    {
        $precio = (float) $precioMasIva;

        if ($precio <= 0) {
            return null;
        }

        return (int) round($precio * (100 + self::PORCENTAJE) / 100);
    }

    private static function normalizar(?string $texto): string
    {
        return mb_strtoupper(trim((string) $texto));
    }
}