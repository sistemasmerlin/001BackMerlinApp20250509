<?php

namespace App\Services\Erp;

use App\Services\Inventario\PrecioMeli;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Lee UnoEE sin HTTP y entrega la estructura que ya consume SincronizadorDiario. */
class InventarioSqlServer
{
    /** @return Collection<int, array<string, mixed>> */
    public function inventario(): Collection
    {
        $archivo = database_path('queries/inventario_meli.sql');
        $consulta = is_file($archivo) ? file_get_contents($archivo) : false;

        if ($consulta === false || trim($consulta) === '') {
            throw new RuntimeException('No se pudo leer database/queries/inventario_meli.sql.');
        }

        // Reutiliza la conexión sqlsrv ya configurada en el proyecto.
        // Ejecuta el SELECT original, sin HTTP ni configuración adicional.
        // Los errores se propagan: nunca se sustituyen por ceros.
        $filas = DB::connection('sqlsrv')->select($consulta);

        if ($filas === []) {
            throw new RuntimeException('SQL Server devolvió cero productos. Se cancela la sincronización.');
        }

        $referencias = [];
        $productos = [];

        // Se valida el conjunto completo antes de devolverlo. No habrá escrituras en MELI
        // mientras queden filas sin validar, incluso al usar --limite.
        foreach ($filas as $fila) {
            $dato = (array) $fila;
            $referencia = trim((string) ($dato['referencia'] ?? ''));

            if ($referencia === '') {
                throw new RuntimeException('SQL Server devolvió un producto sin referencia.');
            }

            $clave = 'ref:'.$referencia;

            if (isset($referencias[$clave])) {
                throw new RuntimeException('Referencia duplicada en SQL Server: '.$referencia
                    .'. Revise criterios de marca y precios con la misma fecha de activación.');
            }

            $referencias[$clave] = true;

            if (! array_key_exists('disponible', $dato) || ! is_numeric($dato['disponible'])) {
                throw new RuntimeException('Disponible ausente o inválido para '.$referencia.'.');
            }

            $disponible = (float) $dato['disponible'];

            if (! is_finite($disponible) || $disponible >= PHP_INT_MAX || $disponible <= PHP_INT_MIN) {
                throw new RuntimeException('Disponible fuera de rango para '.$referencia.'.');
            }

            // MELI recibe unidades enteras: nunca redondear hacia arriba ni enviar negativos.
            $unidades = max(0, (int) floor($disponible));
            $precioBase = $dato['precio_1'] ?? null;

            if ($precioBase !== null && (! is_numeric($precioBase) || ! is_finite((float) $precioBase))) {
                throw new RuntimeException('Precio 1 inválido para '.$referencia.'.');
            }

            // La regla solicitada fija IVA del 19 %. precio_mas_iva NO incluye el 23 %.
            // PrecioMeli lo agrega una sola vez al calcular el precio de Mercado Libre.
            $precioMasIva = $precioBase !== null && (float) $precioBase > 0
                ? round((float) $precioBase * (1 + PrecioMeli::IVA_PORCENTAJE / 100), 2)
                : null;

            $marca = trim((string) ($dato['marca'] ?? ''));
            $marcaOriginal = trim((string) ($dato['marca_excel'] ?? ''));

            $productos[] = [
                'referencia' => $referencia,
                'nombre' => trim((string) ($dato['descripcion'] ?? '')),
                'marca' => $marca !== '' ? $marca : null,
                // SQL no trae el antiguo arreglo atributos: se usa el criterio del plan 003.
                'marca_atributo' => $marcaOriginal !== '' ? $marcaOriginal : null,
                'unidades' => $unidades,
                'precio_mas_iva' => $precioMasIva,
            ];
        }

        return collect($productos);
    }
}
