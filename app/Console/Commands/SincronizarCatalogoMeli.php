<?php

namespace App\Console\Commands;

use App\Models\MeliPublicacion;
use App\Services\MercadoLibre\Api\Publicaciones;
use Illuminate\Console\Command;
use Throwable;

// Trae el catálogo de MELI a la tabla local.
//
// Es la base del sincronizador de stock: sin la copia local no se puede saber qué
// cambió, y habría que escribir las 363 referencias en cada ciclo. También es donde se
// decide qué publicaciones son intocables.
class SincronizarCatalogoMeli extends Command
{
    // Por defecto trae activas Y pausadas. Solo con activas, las
    // publicaciones que se quedaron sin stock (paused/out_of_stock, 305 el 17/09/2026)
    // desaparecían de la tabla local y el sincronizador nunca les devolvía unidades.
    protected $signature = 'meli:catalogo
                            {--status=active,paused : Estados a traer, separados por coma}';

    protected $description = 'Descarga el catálogo de Mercado Libre a la tabla local de publicaciones';

    private const MOTIVO_DESAPARECIDA = 'Ya no aparece activa ni pausada en Mercado Libre';

    public function handle(): int
    {
        try {
            $api = new Publicaciones;
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->line('Entorno: '.$api->entorno().'  ·  cuenta: '.($api->cuenta()->nickname ?? $api->cuenta()->seller_id));

        $estados = array_filter(array_map('trim', explode(',', $this->option('status'))));

        // Marca de tiempo de esta corrida: lo que no se toque de aquí en adelante es lo que
        // MELI ya no devolvió.
        $inicio = now();

        try {
            // PASO 2.1 · Mercado Libre: search devuelve solo IDs (activas y pausadas, en
            // páginas de 100). Se sacan todos primero para pasárselos a multiget.
            $ids = collect($estados)
                ->flatMap(fn (string $estado) => $api->todosLosIds($estado))
                ->unique()
                ->values()
                ->all();

            $this->line('Publicaciones encontradas ('.implode(', ', $estados).'): '.count($ids));

            if ($ids === []) {
                $this->warn('No hay publicaciones con ese estado.');

                return self::SUCCESS;
            }

            // PASO 2.2 · Mercado Libre: multiget trae el detalle de 20 en 20 (stock,
            // estado, bolsillo y SKU), que search no devuelve.
            $items = $api->multiget($ids);
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $barra = $this->output->createProgressBar($items->count());
        $barra->start();

        $resumen = ['nuevas' => 0, 'actualizadas' => 0, 'full' => 0, 'sin_sku' => 0];

        foreach ($items as $item) {
            $registro = $this->guardar($api, $item);

            $registro->wasRecentlyCreated ? $resumen['nuevas']++ : $resumen['actualizadas']++;

            if (! $registro->sincronizable) {
                $resumen['full']++;
            }

            if (blank($registro->seller_sku)) {
                $resumen['sin_sku']++;
            }

            $barra->advance();
        }

        $barra->finish();
        $this->newLine(2);

        $resumen['desaparecidas'] = $this->marcarDesaparecidas($api, $estados, $inicio);

        $this->mostrarResumen($api, $resumen);

        return self::SUCCESS;
    }

    /**
     * Deja fuera del sincronizador lo que MELI ya no devuelve.
     *
     * Una publicación eliminada por ecommerce seguiría en la tabla local como si
     * existiera, y el sincronizador intentaría escribirle. No se borra la fila para
     * conservar la traza: se marca.
     *
     * Solo se aplica en una corrida completa (activas y pausadas). Con un filtro parcial,
     * por ejemplo solo pausadas, todas las activas parecerían desaparecidas.
     *
     * Si la publicación vuelve a aparecer, guardar() la restituye sola.
     *
     * @param  array<int, string>  $estados
     */
    private function marcarDesaparecidas(Publicaciones $api, array $estados, \DateTimeInterface $inicio): ?int
    {
        if (array_diff(['active', 'paused'], $estados) !== []) {
            $this->warn('Corrida parcial: no se marcan publicaciones desaparecidas.');

            return null;
        }

        // Se excluyen las ya marcadas en corridas anteriores, para que el número del
        // resumen sea "desaparecidas en esta corrida" y no un acumulado.
        return MeliPublicacion::query()
            ->where('meli_cuenta_id', $api->cuenta()->id)
            ->where(fn ($q) => $q->whereNull('visto_en_meli_at')->orWhere('visto_en_meli_at', '<', $inicio))
            ->where(fn ($q) => $q->whereNull('motivo_no_sincronizable')->orWhere('motivo_no_sincronizable', '!=', self::MOTIVO_DESAPARECIDA))
            ->update([
                'sincronizable' => false,
                'motivo_no_sincronizable' => self::MOTIVO_DESAPARECIDA,
            ]);
    }

    /**
     * PASO 2.3 · Mercado Libre: guarda en meli_publicaciones los datos que interesan del
     * catálogo. Full queda con sincronizable = false y nunca se escribe.
     *
     * @param  array<string, mixed>  $item
     */
    private function guardar(Publicaciones $api, array $item): MeliPublicacion
    {
        $logistica = $item['shipping']['logistic_type'] ?? null;
        $esFull = $logistica === MeliPublicacion::LOGISTICA_FULL;

        return MeliPublicacion::updateOrCreate(
            [
                'meli_cuenta_id' => $api->cuenta()->id,
                'item_id' => $item['id'],
            ],
            [
                'user_product_id' => $item['user_product_id'] ?? null,
                'seller_sku' => Publicaciones::skuDe($item),
                'titulo' => $item['title'] ?? null,
                'logistic_type' => $logistica,
                'cantidad_meli' => $item['available_quantity'] ?? 0,

                // cambio --- 13/10/2026: se guarda el precio para compararlo contra el
                // calculado del ERP. Con promoción activa MELI manda dos: original_price
                // (el regular) y price (el rebajado, lo que ve el comprador). El que se
                // compara es el regular; el de promoción se guarda aparte y queda vacío
                // cuando no hay.
                //
                // Ojo: después de escribirle precio a una publicación en promoción,
                // original_price sigue mostrando el regular ANTERIOR hasta que la promoción
                // termina (probado el 13/10/2026 con MCO1358389779). Esa publicación va a
                // salir con diferencia todos los días; se decidió dejarlo así y reescribir.
                'precio_meli' => $item['original_price'] ?? $item['price'] ?? null,
                'precio_promocion_meli' => isset($item['original_price']) ? ($item['price'] ?? null) : null,

                'status' => $item['status'] ?? null,
                'sub_status' => implode(',', $item['sub_status'] ?? []) ?: null,

                // El stock de Full lo gestiona MELI en su propia bodega. Escribirle el
                // número del ERP vendería unidades que no están ahí.
                'sincronizable' => ! $esFull,
                'motivo_no_sincronizable' => $esFull
                    ? 'Publicación en Full: el stock lo gestiona Mercado Libre'
                    : null,

                'visto_en_meli_at' => now(),
            ]
        );
    }

    /**
     * @param  array<string, int>  $resumen
     */
    private function mostrarResumen(Publicaciones $api, array $resumen): void
    {
        $cuentaId = $api->cuenta()->id;

        $total = MeliPublicacion::where('meli_cuenta_id', $cuentaId)->count();
        $sincronizables = MeliPublicacion::where('meli_cuenta_id', $cuentaId)->sincronizables()->count();

        // La escritura se agrupa por user_product porque MELI propaga el valor a todas
        // las publicaciones que lo comparten; contarlo aquí muestra cuántas llamadas nos
        // ahorramos frente a escribir publicación por publicación.
        $userProducts = MeliPublicacion::where('meli_cuenta_id', $cuentaId)
            ->sincronizables()
            ->distinct()
            ->count('user_product_id');

        $porEstado = MeliPublicacion::where('meli_cuenta_id', $cuentaId)
            ->where('sincronizable', true)
            ->selectRaw('status, count(*) as n')
            ->groupBy('status')
            ->pluck('n', 'status');

        $this->info('Catálogo local');
        $this->table(['Concepto', 'Cantidad'], [
            ['Publicaciones en la tabla', $total],
            ['Nuevas en esta corrida', $resumen['nuevas']],
            ['Actualizadas', $resumen['actualizadas']],
            ['Sincronizables', $sincronizables],
            // Desglose por estado y desaparecidas, para ver de un
            // vistazo cuántas pausadas por falta de stock pueden volver a recibir unidades.
            ['  · activas', $porEstado['active'] ?? 0],
            ['  · pausadas', $porEstado['paused'] ?? 0],
            ['Excluidas por Full', $resumen['full']],
            ['Desaparecidas en esta corrida', $resumen['desaparecidas'] ?? 'no calculado'],
            ['Sin SELLER_SKU', $resumen['sin_sku']],
            ['User products a escribir', $userProducts],
        ]);

        if ($sincronizables > 0 && $userProducts > 0) {
            $ahorro = round(100 - ($userProducts * 100 / $sincronizables));
            $this->line('Escribir por user_product en vez de por publicación ahorra un '.$ahorro.'% de llamadas.');
        }

        if ($resumen['sin_sku'] > 0) {
            $this->warn($resumen['sin_sku'].' publicación(es) sin SELLER_SKU: el ERP no podrá emparejarlas.');
        }
    }
}
