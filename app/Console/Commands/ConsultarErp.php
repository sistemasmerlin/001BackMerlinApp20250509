<?php

namespace App\Console\Commands;

use App\Services\Erp\ClienteErp;
use App\Services\Inventario\PrecioMeli;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Throwable;

// Mira qué está devolviendo el API del ERP, sin tocar Mercado
// Libre. Sirve para comprobar la conexión y para revisar una referencia concreta cuando
// su stock en MELI no cuadre.
class ConsultarErp extends Command
{
    protected $signature = 'erp:inventario
                            {--referencia= : Muestra solo esta referencia}
                            {--limite=15 : Cuántos productos listar}
                            {--renovar-token : Pide un token nuevo en vez de usar el guardado}';

    protected $description = 'Consulta el inventario del ERP y muestra un resumen';

    public function handle(ClienteErp $erp): int
    {
        if ($this->option('renovar-token')) {
            $erp->olvidarToken();
        }

        try {
            $inventario = $erp->inventario();
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if ($referencia = $this->option('referencia')) {
            $producto = $inventario->firstWhere('referencia', trim($referencia));

            if (! $producto) {
                $this->warn('El ERP no devuelve la referencia '.$referencia.'.');

                return self::SUCCESS;
            }

            $this->table(['Dato', 'Valor'], [
                ['referencia', $producto['referencia']],
                ['nombre', $producto['nombre'] ?? '—'],
                ['marca', $producto['marca'] ?? '—'],
                ['unidades', $producto['unidades']],
                // cambio --- 13/10/2026: el precio real del ERP y, aparte, el que se
                // calcula para Mercado Libre. Al revisar una referencia hay que poder ver
                // si entra en precio y con qué valor, sin ir a la base.
                ['precio_mas_iva', $producto['precio_mas_iva'] ?? '—'],
                ['marca (atributo MARCA)', $producto['marca_atributo'] ?? '—'],
                ['precio para MELI', PrecioMeli::aplicaA($producto['marca_atributo'])
                    ? (PrecioMeli::calcular($producto['precio_mas_iva']) ?? 'no se calcula: el ERP manda $0')
                    : 'no aplica: la marca no está en PrecioMeli::MARCAS_CON_PRECIO'],
            ]);

            return self::SUCCESS;
        }

        $this->info('Inventario del ERP');
        $this->table(['Concepto', 'Cantidad'], [
            ['Productos', $inventario->count()],
            ['Referencias distintas', $inventario->pluck('referencia')->unique()->count()],
            ['Con unidades', $inventario->where('unidades', '>', 0)->count()],
            ['En cero', $inventario->where('unidades', 0)->count()],
            ['Unidades totales', number_format($inventario->sum('unidades'))],
        ]);

        $this->newLine();
        $this->line('Primeros '.$this->option('limite').':');
        $this->table(
            ['Referencia', 'Nombre', 'Unidades', 'Precio con IVA'],
            $inventario->take((int) $this->option('limite'))->map(fn (array $p) => [
                $p['referencia'],
                Str::limit($p['nombre'] ?? '', 42),
                $p['unidades'],
                // cambio --- 13/10/2026: la llave pasó a precio_mas_iva (ver ClienteErp).
                $p['precio_mas_iva'] !== null
                    ? number_format($p['precio_mas_iva'], 0, ',', '.')
                    : '—',
            ])->all()
        );

        return self::SUCCESS;
    }
}
