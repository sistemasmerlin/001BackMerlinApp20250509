<?php

namespace App\Console\Commands;

use App\Models\InventarioErp;
use App\Models\InventarioSincronizacion;
use App\Models\MeliPublicacion;
use App\Services\Erp\ClienteErp;
use App\Services\Inventario\PrecioMeli;
use App\Services\Inventario\SincronizadorDiario;
use App\Services\MercadoLibre\Api\Publicaciones;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Throwable;

// Prueba controlada de escritura en Mercado Libre: stock, o precio con --precio.
//
// No usa el sincronizador. Confirma el camino de escritura con un puñado de referencias
// elegidas a mano, con las mismas reglas de la corrida.
//
// Salvaguardas, todas deliberadas:
//   · Máximo 3 referencias por ejecución.
//   · Lee el ERP y MELI en vivo, no el catálogo local: se escribe sobre el dato de ahora.
//   · Nunca escribe en Full.
//   · Muestra el plan y exige teclear "si"; con --no-interaction no escribe nada.
//   · Relee MELI después de escribir para confirmar que el valor quedó y se propagó.
//   · Deja el valor anterior en el historial, y --revertir lo restituye.
//   · Con --precio: solo marcas de PrecioMeli::MARCAS_CON_PRECIO, nada con el ERP en 0
//     unidades y nunca $0.
class ProbarEscrituraMeli extends Command
{
    protected $signature = 'meli:probar-escritura
                            {referencias?* : Hasta 3 referencias del ERP}
                            {--precio : Prueba el precio calculado en vez del stock}
                            {--revertir : Devuelve a MELI el stock o el precio anterior de la última prueba}';

    protected $description = 'Prueba controlada: escribe el stock (o con --precio, el precio) del ERP en MELI para hasta 3 referencias';

    private const MAXIMO = 3;

    /**
     * Marca del historial para encontrar las pruebas al revertir. Cada ejecución le
     * agrega " · lote <id>": agrupar por hora de creación no sirve, porque las filas
     * de una misma prueba pueden caer en segundos distintos.
     */
    private const MARCA = 'prueba de escritura';

    public function handle(ClienteErp $erp): int
    {
        try {
            $api = new Publicaciones;
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->line('Entorno: '.$api->entorno().'  ·  cuenta: '.($api->cuenta()->nickname ?? $api->cuenta()->seller_id));
        $this->newLine();

        // --revertir sabe por el historial si la última prueba fue de stock o de precio.
        return match (true) {
            (bool) $this->option('revertir') => $this->revertir($api),
            (bool) $this->option('precio') => $this->probarPrecio($api, $erp),
            default => $this->probar($api, $erp),
        };
    }

    /**
     * Prueba de precio: escribe el precio calculado en las publicaciones de hasta 3
     * referencias.
     *
     * Por publicación, no por bolsillo. Lo que hay hoy se lee del precio estándar y no de
     * original_price: con promoción activa ese campo muestra el regular anterior, y la
     * reversa restituiría un valor viejo.
     */
    private function probarPrecio(Publicaciones $api, ClienteErp $erp): int
    {
        $referencias = collect($this->argument('referencias'))->map(fn ($r) => trim($r))->filter()->unique()->values();

        if ($referencias->isEmpty() || $referencias->count() > self::MAXIMO) {
            $this->error('Indica entre 1 y '.self::MAXIMO.' referencias.');

            return self::FAILURE;
        }

        try {
            $delErp = $erp->inventario()->keyBy('referencia');
        } catch (Throwable $e) {
            $this->error('No se pudo leer el ERP: '.$e->getMessage());

            return self::FAILURE;
        }

        $plan = collect();

        foreach ($referencias as $referencia) {
            if (! $delErp->has($referencia)) {
                $this->error("{$referencia}: el ERP no la manda. Se cancela la prueba completa.");

                return self::FAILURE;
            }

            $producto = $delErp[$referencia];

            // La prueba no salta la regla de marcas: lo que no recibiría precio en la
            // corrida tampoco lo recibe aquí.
            if (! PrecioMeli::aplicaA($producto['marca_atributo'])) {
                $this->error("{$referencia}: su marca (".($producto['marca_atributo'] ?? 'sin atributo MARCA').') no está en PrecioMeli::MARCAS_CON_PRECIO. Se cancela la prueba completa.');

                return self::FAILURE;
            }

            $nuevo = PrecioMeli::calcular($producto['precio_mas_iva']);

            if ($nuevo === null) {
                $this->error("{$referencia}: el ERP manda el precio en \$0 y nunca se escribe \$0. Se cancela la prueba completa.");

                return self::FAILURE;
            }

            $propias = $this->publicacionesEnVivo($api, $referencia)->reject(fn (array $p) => $this->esFull($p));

            if ($propias->isEmpty()) {
                $this->error("{$referencia}: no tiene publicaciones escribibles (sin publicar o solo Full). Se cancela la prueba completa.");

                return self::FAILURE;
            }

            $this->line("  {$referencia}: precio Merlin \$".number_format((float) $producto['precio_mas_iva'], 0, ',', '.')
                .' → calculado $'.number_format($nuevo, 0, ',', '.'));

            foreach ($propias as $p) {
                $plan->push([
                    'referencia' => $referencia,
                    'user_product_id' => $p['user_product_id'] ?? null,
                    'item_id' => $p['id'],
                    'publicaciones' => [$p['id']],
                    'actual' => $api->precioEstandar($p['id']) ?? (int) round((float) ($p['original_price'] ?? $p['price'] ?? 0)),
                    'nueva' => $nuevo,
                    'unidades' => (int) $producto['unidades'],
                    'promocion' => isset($p['original_price']) ? (int) round((float) $p['price']) : null,
                    // Mismas reglas que SincronizadorDiario::compararPrecio().
                    'motivo' => match (true) {
                        ! SincronizadorDiario::puedeRecibirStock($p['status'] ?? null, $p['sub_status'] ?? []) => SincronizadorDiario::OMITIDO_PAUSADA,
                        (int) $producto['unidades'] === 0 => SincronizadorDiario::OMITIDO_ERP_EN_CERO,
                        default => null,
                    },
                ]);
            }
        }

        $this->mostrarPlan($plan);

        foreach ($plan->whereNotNull('promocion') as $b) {
            $this->line("  {$b['item_id']}: en promoción a \$".number_format($b['promocion'], 0, ',', '.')
                .'. El precio nuevo queda guardado y el comprador lo ve al terminar la promoción.');
        }

        $aEscribir = $plan->reject(fn (array $b) => $b['actual'] === $b['nueva'] || ($b['motivo'] ?? null) !== null);

        if ($aEscribir->isEmpty()) {
            $this->info('No hay nada que escribir: MELI ya tiene el precio calculado, o lo que difiere queda fuera por la regla de estados o por el ERP en 0.');

            return self::SUCCESS;
        }

        $this->warn('Se va a escribir el PRECIO de '.$aEscribir->count().' publicación(es) en Mercado Libre ('.$api->entorno().').');

        if (mb_strtolower(trim((string) $this->ask('Escribe "si" para continuar'))) !== 'si') {
            $this->line('Cancelado. No se escribió nada.');

            return self::SUCCESS;
        }

        $resultados = $aEscribir->map(fn (array $b) => $this->escribirPrecio($api, $b));

        $this->verificarYRegistrarPrecio($api, $resultados, self::MARCA.' · lote '.now()->format('YmdHis'));

        return $resultados->contains(fn (array $r) => $r['error'] !== null) ? self::FAILURE : self::SUCCESS;
    }

    /**
     * Devuelve el precio anterior de la última prueba de precio.
     *
     * Solo restituye si MELI sigue teniendo lo que escribió la prueba: si alguien lo
     * cambió en el medio, pisarlo borraría ese cambio.
     *
     * @param  Collection<int, InventarioSincronizacion>  $prueba
     */
    private function revertirPrecio(Publicaciones $api, Collection $prueba, string $lote, InventarioSincronizacion $ultima): int
    {
        $plan = $prueba->flatMap(fn (InventarioSincronizacion $fila) => collect($fila->detalle)
            ->where('resultado', 'ok')
            ->filter(fn (array $b) => array_key_exists('precio_nuevo', $b))
            ->map(fn (array $b) => $b + ['referencia' => $fila->referencia, 'unidades' => (int) $fila->cantidad]));

        if ($plan->isEmpty()) {
            $this->info('La última prueba no escribió ningún precio; no hay nada que revertir.');

            return self::SUCCESS;
        }

        $reversa = collect();
        foreach ($plan as $b) {
            $enMeli = $api->precioEstandar($b['item_id']);

            if ($enMeli !== (int) $b['precio_nuevo']) {
                $this->warn("{$b['referencia']} {$b['item_id']}: MELI tiene \$".($enMeli ?? '?').' y la prueba escribió $'.$b['precio_nuevo'].'. Cambió desde entonces: no se revierte.');

                continue;
            }

            $reversa->push([
                'referencia' => $b['referencia'],
                'user_product_id' => $b['user_product_id'] ?? null,
                'item_id' => $b['item_id'],
                'publicaciones' => [$b['item_id']],
                'actual' => $enMeli,
                'nueva' => (int) $b['precio_actual'],
                'unidades' => $b['unidades'],
            ]);
        }

        if ($reversa->isEmpty()) {
            $this->info('Nada que revertir.');

            return self::SUCCESS;
        }

        $this->line('Prueba de precio del '.$ultima->created_at->local()->format('d/m/Y H:i:s').'. Se restituye:');
        $this->mostrarPlan($reversa);

        if (mb_strtolower(trim((string) $this->ask('Escribe "si" para revertir'))) !== 'si') {
            $this->line('Cancelado. No se escribió nada.');

            return self::SUCCESS;
        }

        $resultados = $reversa->map(fn (array $b) => $this->escribirPrecio($api, $b));

        $this->verificarYRegistrarPrecio($api, $resultados, 'reversa de '.$lote);

        return $resultados->contains(fn (array $r) => $r['error'] !== null) ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @param  array<string, mixed>  $publicacion
     * @return array<string, mixed>
     */
    private function escribirPrecio(Publicaciones $api, array $publicacion): array
    {
        try {
            $api->actualizarPrecio($publicacion['item_id'], (int) $publicacion['nueva']);

            $this->line("  ✓ {$publicacion['referencia']}  {$publicacion['item_id']}  \$".number_format($publicacion['actual'], 0, ',', '.')
                .' → $'.number_format($publicacion['nueva'], 0, ',', '.'));

            return $publicacion + ['error' => null];
        } catch (Throwable $e) {
            $this->error("  ✗ {$publicacion['referencia']}  {$publicacion['item_id']}: {$e->getMessage()}");

            return $publicacion + ['error' => $e->getMessage()];
        }
    }

    /**
     * Relee el precio estándar de cada publicación escrita y deja el historial, con las
     * claves que leen el Historial y la ficha (precio_actual y precio_nuevo).
     *
     * @param  Collection<int, array<string, mixed>>  $resultados
     */
    private function verificarYRegistrarPrecio(Publicaciones $api, Collection $resultados, string $marca): void
    {
        $this->newLine();
        $this->line('Verificando en Mercado Libre…');

        $escritos = $resultados->whereNull('error');

        // Igual que con el stock, la confirmación puede tardar unos segundos.
        $leidos = [];
        for ($intento = 1; $intento <= 3; $intento++) {
            sleep(3);

            foreach ($escritos as $b) {
                $leidos[$b['item_id']] = $api->precioEstandar($b['item_id']);
            }

            if ($escritos->every(fn (array $b) => $leidos[$b['item_id']] === (int) $b['nueva'])) {
                break;
            }
        }

        $this->table(['Referencia', 'Publicación', 'Esperado', 'MELI ahora', ''], $resultados->map(fn (array $b) => [
            $b['referencia'],
            $b['item_id'],
            '$'.number_format($b['nueva'], 0, ',', '.'),
            $b['error'] !== null ? '—' : (isset($leidos[$b['item_id']]) ? '$'.number_format($leidos[$b['item_id']], 0, ',', '.') : '—'),
            match (true) {
                $b['error'] !== null => 'ERROR',
                ($leidos[$b['item_id']] ?? null) === (int) $b['nueva'] => 'ok',
                default => 'NO COINCIDE',
            },
        ])->all());

        foreach ($resultados->groupBy('referencia') as $referencia => $publicaciones) {
            $conError = $publicaciones->whereNotNull('error')->count();
            $okCount = $publicaciones->count() - $conError;

            InventarioSincronizacion::create([
                'inventario_erp_id' => InventarioErp::query()->where('referencia', $referencia)->value('id'),
                'referencia' => $referencia,
                'cantidad' => (int) $publicaciones->first()['unidades'],
                'entorno' => $api->entorno(),
                'resultado' => match (true) {
                    $conError === 0 => InventarioSincronizacion::RESULTADO_OK,
                    $okCount === 0 => InventarioSincronizacion::RESULTADO_ERROR,
                    default => InventarioSincronizacion::RESULTADO_PARCIAL,
                },
                // Las columnas dicen "bolsillos"; en un registro de precio cuentan publicaciones.
                'bolsillos_escritos' => $okCount,
                'bolsillos_con_error' => $conError,
                'mensaje' => $marca,
                'detalle' => $publicaciones->map(fn (array $b) => [
                    'user_product_id' => $b['user_product_id'],
                    'item_id' => $b['item_id'],
                    'publicaciones' => $b['publicaciones'],
                    'precio_actual' => $b['actual'],
                    'precio_nuevo' => $b['nueva'],
                    'resultado' => $b['error'] ?? 'ok',
                    'verificado' => $b['error'] === null && ($leidos[$b['item_id']] ?? null) === (int) $b['nueva'],
                ])->values()->all(),
            ]);

            // El catálogo local al día, para que las pantallas no muestren la diferencia vieja.
            foreach ($publicaciones->whereNull('error') as $b) {
                MeliPublicacion::query()->where('item_id', $b['item_id'])->update(['precio_meli' => $b['nueva']]);
            }
        }

        $this->info('Registrado en el historial ('.$marca.'). Para deshacer: php artisan meli:probar-escritura --revertir');
    }

    private function probar(Publicaciones $api, ClienteErp $erp): int
    {
        $referencias = collect($this->argument('referencias'))->map(fn ($r) => trim($r))->filter()->unique()->values();

        if ($referencias->isEmpty() || $referencias->count() > self::MAXIMO) {
            $this->error('Indica entre 1 y '.self::MAXIMO.' referencias.');

            return self::FAILURE;
        }

        // Una sola llamada al ERP trae todo el inventario; de ahí se toman las pedidas.
        try {
            $delErp = $erp->inventario()->keyBy('referencia');
        } catch (Throwable $e) {
            $this->error('No se pudo leer el ERP: '.$e->getMessage());

            return self::FAILURE;
        }

        $plan = collect();

        foreach ($referencias as $referencia) {
            if (! $delErp->has($referencia)) {
                $this->error("{$referencia}: el ERP no la manda. Se cancela la prueba completa.");

                return self::FAILURE;
            }

            $publicaciones = $this->publicacionesEnVivo($api, $referencia);
            $propias = $publicaciones->reject(fn (array $p) => $this->esFull($p));

            if ($propias->isEmpty()) {
                $this->error("{$referencia}: no tiene publicaciones escribibles (sin publicar o solo Full). Se cancela la prueba completa.");

                return self::FAILURE;
            }

            $unidades = (int) $delErp[$referencia]['unidades'];

            foreach ($propias->groupBy('user_product_id') as $userProductId => $grupo) {
                // Misma regla que la corrida: solo activas y pausadas por falta de stock;
                // nada si todas están pausadas a mano. El ERP en 0 se escribe.
                $permitidas = $grupo->filter(
                    fn (array $p) => SincronizadorDiario::puedeRecibirStock($p['status'] ?? null, $p['sub_status'] ?? [])
                );

                // Cualquiera del bolsillo sirve: MELI propaga al resto. Se prefiere una
                // activa, igual que el sincronizador.
                $destino = $permitidas->firstWhere('status', 'active') ?? $permitidas->first() ?? $grupo->first();

                $plan->push([
                    'referencia' => $referencia,
                    'user_product_id' => $userProductId,
                    'item_id' => $destino['id'],
                    'publicaciones' => $grupo->pluck('id')->values()->all(),
                    'actual' => (int) $destino['available_quantity'],
                    'nueva' => $unidades,
                    'motivo' => match (true) {
                        $permitidas->isEmpty() => SincronizadorDiario::OMITIDO_PAUSADA,
                        default => null,
                    },
                ]);
            }

            $full = $publicaciones->count() - $propias->count();
            if ($full > 0) {
                $this->line("  {$referencia}: {$full} publicación(es) en Full, no se tocan.");
            }
        }

        $this->mostrarPlan($plan);

        $aEscribir = $plan->reject(fn (array $b) => $b['actual'] === $b['nueva'] || ($b['motivo'] ?? null) !== null);

        if ($aEscribir->isEmpty()) {
            $this->info('No hay nada que escribir: MELI ya coincide, o lo que difiere queda fuera por la regla de estados.');

            return self::SUCCESS;
        }

        $this->warn('Se van a escribir '.$aEscribir->count().' bolsillo(s) en Mercado Libre ('.$api->entorno().').');

        // ask() y no confirm(): un "yes" por costumbre no debe bastar para escribir en
        // producción. Sin terminal interactiva devuelve null y no se escribe nada.
        if (mb_strtolower(trim((string) $this->ask('Escribe "si" para continuar'))) !== 'si') {
            $this->line('Cancelado. No se escribió nada.');

            return self::SUCCESS;
        }

        $resultados = $aEscribir->map(fn (array $bolsillo) => $this->escribir($api, $bolsillo, $bolsillo['nueva']));

        $this->verificarYRegistrar($api, $plan, $resultados, self::MARCA.' · lote '.now()->format('YmdHis'));

        return $resultados->contains(fn (array $r) => $r['error'] !== null) ? self::FAILURE : self::SUCCESS;
    }

    /**
     * Devuelve a MELI el stock que había antes de la última prueba.
     *
     * Por bolsillo, y solo si MELI sigue teniendo lo que escribió la prueba: si hubo una
     * venta en el medio, el número ya no es el nuestro y restituir el anterior regalaría
     * las unidades vendidas.
     */
    private function revertir(Publicaciones $api): int
    {
        $ultima = InventarioSincronizacion::query()->where('mensaje', 'like', self::MARCA.' · lote %')->latest('id')->first();

        if (! $ultima) {
            $this->info('No hay pruebas de escritura registradas.');

            return self::SUCCESS;
        }

        $lote = $ultima->mensaje;

        if (InventarioSincronizacion::query()->where('mensaje', 'reversa de '.$lote)->exists()) {
            $this->info('La última prueba ('.$lote.') ya fue revertida.');

            return self::SUCCESS;
        }

        $prueba = InventarioSincronizacion::query()->where('mensaje', $lote)->get();

        // Una prueba de precio deja 'precio_nuevo' en el detalle y se revierte por su lado.
        if ($prueba->contains(fn (InventarioSincronizacion $f) => collect($f->detalle)->contains(fn ($b) => is_array($b) && array_key_exists('precio_nuevo', $b)))) {
            return $this->revertirPrecio($api, $prueba, $lote, $ultima);
        }

        $plan = $prueba->flatMap(fn (InventarioSincronizacion $fila) => collect($fila->detalle)
            ->where('resultado', 'ok')
            ->map(fn (array $b) => $b + ['referencia' => $fila->referencia]));

        if ($plan->isEmpty()) {
            $this->info('La última prueba no escribió ningún bolsillo; no hay nada que revertir.');

            return self::SUCCESS;
        }

        $vivos = $api->multiget($plan->pluck('item_id')->all(), ['id', 'available_quantity'])->keyBy('id');

        $reversa = collect();
        foreach ($plan as $b) {
            $enMeli = (int) ($vivos[$b['item_id']]['available_quantity'] ?? -1);

            if ($enMeli !== (int) $b['nueva']) {
                $this->warn("{$b['referencia']} {$b['item_id']}: MELI tiene {$enMeli} y la prueba escribió {$b['nueva']}. Cambió desde entonces (¿una venta?): no se revierte.");

                continue;
            }

            $reversa->push([
                'referencia' => $b['referencia'],
                'user_product_id' => $b['user_product_id'],
                'item_id' => $b['item_id'],
                'publicaciones' => $b['publicaciones'],
                'actual' => $enMeli,
                'nueva' => (int) $b['actual'],
            ]);
        }

        if ($reversa->isEmpty()) {
            $this->info('Nada que revertir.');

            return self::SUCCESS;
        }

        $this->line('Prueba del '.$ultima->created_at->local()->format('d/m/Y H:i:s').'. Se restituye:');
        $this->mostrarPlan($reversa);

        if (mb_strtolower(trim((string) $this->ask('Escribe "si" para revertir'))) !== 'si') {
            $this->line('Cancelado. No se escribió nada.');

            return self::SUCCESS;
        }

        $resultados = $reversa->map(fn (array $b) => $this->escribir($api, $b, $b['nueva']));

        $this->verificarYRegistrar($api, $reversa, $resultados, 'reversa de '.$lote);

        return $resultados->contains(fn (array $r) => $r['error'] !== null) ? self::FAILURE : self::SUCCESS;
    }

    /**
     * Publicaciones activas y pausadas de un SKU, leídas en vivo de MELI.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function publicacionesEnVivo(Publicaciones $api, string $referencia): Collection
    {
        $ids = collect(['active', 'paused'])
            ->flatMap(fn (string $estado) => $api->buscarPorSku($referencia, $estado))
            ->unique()
            ->values()
            ->all();

        return $ids === []
            ? collect()
            // sub_status decide si una pausada puede recibir stock; price y original_price
            // son para la prueba de precio.
            : $api->multiget($ids, ['id', 'status', 'sub_status', 'available_quantity', 'user_product_id', 'shipping', 'price', 'original_price']);
    }

    /**
     * @param  array<string, mixed>  $publicacion
     */
    private function esFull(array $publicacion): bool
    {
        return ($publicacion['shipping']['logistic_type'] ?? null) === MeliPublicacion::LOGISTICA_FULL;
    }

    /**
     * @param  array<string, mixed>  $bolsillo
     * @return array<string, mixed>
     */
    private function escribir(Publicaciones $api, array $bolsillo, int $cantidad): array
    {
        try {
            $api->actualizarStock($bolsillo['item_id'], $cantidad);

            $this->line("  ✓ {$bolsillo['referencia']}  {$bolsillo['item_id']}  {$bolsillo['actual']} → {$cantidad}");

            return $bolsillo + ['error' => null];
        } catch (Throwable $e) {
            $this->error("  ✗ {$bolsillo['referencia']}  {$bolsillo['item_id']}: {$e->getMessage()}");

            return $bolsillo + ['error' => $e->getMessage()];
        }
    }

    /**
     * Relee MELI, confirma que cada publicación del bolsillo quedó con el valor escrito,
     * y deja el historial por referencia.
     *
     * @param  Collection<int, array<string, mixed>>  $plan
     * @param  Collection<int, array<string, mixed>>  $resultados
     */
    private function verificarYRegistrar(Publicaciones $api, Collection $plan, Collection $resultados, string $marca): void
    {
        $this->newLine();
        $this->line('Verificando en Mercado Libre…');

        $escritos = $resultados->whereNull('error');
        $ids = $escritos->pluck('publicaciones')->flatten()->unique()->values()->all();

        // La propagación al resto del bolsillo no es instantánea: se relee hasta 3 veces.
        $vivos = collect();
        for ($intento = 1; $intento <= 3; $intento++) {
            sleep(3);
            $vivos = $ids === [] ? collect() : $api->multiget($ids, ['id', 'available_quantity'])->keyBy('id');

            $pendientes = $escritos->filter(fn (array $b) => collect($b['publicaciones'])
                ->contains(fn (string $id) => (int) ($vivos[$id]['available_quantity'] ?? -1) !== (int) $b['nueva']));

            if ($pendientes->isEmpty()) {
                break;
            }
        }

        $filas = [];
        foreach ($escritos as $b) {
            foreach ($b['publicaciones'] as $id) {
                $leido = $vivos[$id]['available_quantity'] ?? null;
                $filas[] = [
                    $b['referencia'],
                    $id.($id === $b['item_id'] ? ' (escrita)' : ' (propagada)'),
                    $b['nueva'],
                    $leido ?? '—',
                    (int) $leido === (int) $b['nueva'] ? 'ok' : 'NO COINCIDE',
                ];
            }
        }
        $this->table(['Referencia', 'Publicación', 'Esperado', 'MELI ahora', ''], $filas);

        foreach ($resultados->groupBy('referencia') as $referencia => $bolsillos) {
            $conError = $bolsillos->whereNotNull('error')->count();
            $okCount = $bolsillos->count() - $conError;

            // Detalle con lo necesario para revertir: bolsillo, publicaciones y valor anterior.
            $detalle = $bolsillos->map(function (array $b) use ($vivos) {
                $verificado = collect($b['publicaciones'])
                    ->every(fn (string $id) => (int) ($vivos[$id]['available_quantity'] ?? -1) === (int) $b['nueva']);

                return [
                    'user_product_id' => $b['user_product_id'],
                    'item_id' => $b['item_id'],
                    'publicaciones' => $b['publicaciones'],
                    'actual' => $b['actual'],
                    'nueva' => $b['nueva'],
                    'resultado' => $b['error'] ?? 'ok',
                    'verificado' => $b['error'] === null && $verificado,
                ];
            })->values()->all();

            InventarioSincronizacion::create([
                'inventario_erp_id' => InventarioErp::query()->where('referencia', $referencia)->value('id'),
                'referencia' => $referencia,
                'cantidad' => (int) $bolsillos->first()['nueva'],
                'cantidad_anterior' => (int) $bolsillos->first()['actual'],
                'entorno' => $api->entorno(),
                'resultado' => match (true) {
                    $conError === 0 => InventarioSincronizacion::RESULTADO_OK,
                    $okCount === 0 => InventarioSincronizacion::RESULTADO_ERROR,
                    default => InventarioSincronizacion::RESULTADO_PARCIAL,
                },
                'bolsillos_escritos' => $okCount,
                'bolsillos_sin_cambio' => $plan->where('referencia', $referencia)->count() - $bolsillos->count(),
                'bolsillos_con_error' => $conError,
                'mensaje' => $marca,
                'detalle' => $detalle,
            ]);

            // El catálogo local al día, para que las pantallas no muestren la diferencia vieja.
            foreach ($bolsillos->whereNull('error') as $b) {
                MeliPublicacion::query()->whereIn('item_id', $b['publicaciones'])->update(['cantidad_meli' => $b['nueva']]);
            }
        }

        $this->info('Registrado en el historial ('.$marca.'). Para deshacer: php artisan meli:probar-escritura --revertir');
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $plan
     */
    private function mostrarPlan(Collection $plan): void
    {
        $this->table(
            ['Referencia', 'Bolsillo', 'Se escribe en', 'Publicaciones', 'MELI hoy', 'Nuevo', ''],
            $plan->map(fn (array $b) => [
                $b['referencia'],
                $b['user_product_id'],
                $b['item_id'],
                count($b['publicaciones']),
                $b['actual'],
                $b['nueva'],
                // El motivo va antes que la diferencia: un omitido con diferencia se lee
                // "no se escribe". La de ERP en 0 solo sale en la prueba de precio.
                match (true) {
                    ($b['motivo'] ?? null) === SincronizadorDiario::OMITIDO_PAUSADA => 'no se escribe: pausada por el vendedor',
                    ($b['motivo'] ?? null) === SincronizadorDiario::OMITIDO_ERP_EN_CERO => 'no se escribe: ERP en 0',
                    $b['actual'] === $b['nueva'] => 'sin cambio',
                    default => 'se escribe',
                },
            ])->all()
        );
    }
}
