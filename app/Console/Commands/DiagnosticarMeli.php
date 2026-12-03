<?php

namespace App\Console\Commands;

use App\Models\MeliCuenta;
use App\Services\MercadoLibre\Cliente;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Throwable;

// Paso 0 de la integración. Determina cómo hay que escribir el
// stock en esta cuenta antes de escribir una sola línea de sincronización.
//
// Existen cuatro caminos de escritura y solo uno es correcto por cuenta; usar el
// equivocado devuelve 200 OK sin actualizar nada, o actualiza el depósito que no es.
// Como aquí solo se leen recursos, el comando es seguro contra la cuenta productiva.
class DiagnosticarMeli extends Command
{
    protected $signature = 'meli:diagnosticar
                            {--seller= : seller_id a diagnosticar si hay más de una cuenta}
                            {--items=10 : Cuántas publicaciones muestrear}';

    protected $description = 'Revisa cómo está configurada la cuenta y dice cómo hay que escribir el stock';

    /** Atributos mínimos que deciden el camino de escritura. */
    private const ATRIBUTOS = [
        'id', 'title', 'status', 'sub_status', 'available_quantity',
        'variations', 'user_product_id', 'shipping', 'tags',
    ];

    public function handle(): int
    {
        $cuenta = $this->resolverCuenta();

        if (! $cuenta) {
            return self::FAILURE;
        }

        $cliente = Cliente::para($cuenta);

        try {
            $vendedor = $this->mostrarVendedor($cliente);
            $publicaciones = $this->traerPublicaciones($cliente, $vendedor['id']);

            if ($publicaciones->isEmpty()) {
                $this->warn('La cuenta no tiene publicaciones activas. Sin ellas no se puede determinar el camino de escritura.');

                return self::SUCCESS;
            }

            $analisis = $publicaciones->map(fn (array $item) => $this->analizar($cliente, $item));

            $this->mostrarPublicaciones($analisis);
            $this->mostrarConclusion($analisis);
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function resolverCuenta(): ?MeliCuenta
    {
        $consulta = MeliCuenta::query();

        if ($seller = $this->option('seller')) {
            $consulta->where('seller_id', $seller);
        }

        $cuentas = $consulta->get();

        if ($cuentas->isEmpty()) {
            $this->error('No hay ninguna cuenta de Mercado Libre conectada. Corre primero php artisan meli:conectar.');

            return null;
        }

        if ($cuentas->count() > 1) {
            $this->error('Hay varias cuentas conectadas. Indica cuál con --seller='.$cuentas->pluck('seller_id')->implode(' | '));

            return null;
        }

        return $cuentas->first();
    }

    /**
     * @return array<string, mixed>
     */
    private function mostrarVendedor(Cliente $cliente): array
    {
        $vendedor = $cliente->get('/users/me');

        $this->info('Vendedor');
        $this->table(['Dato', 'Valor'], [
            ['seller_id', $vendedor['id']],
            ['nickname', $vendedor['nickname'] ?? '—'],
            ['site_id', $vendedor['site_id'] ?? '—'],
            ['tags', implode(', ', $vendedor['tags'] ?? []) ?: '—'],
        ]);

        if (($vendedor['site_id'] ?? null) !== config('services.mercadolibre.site_id')) {
            $this->warn('El site del vendedor no es '.config('services.mercadolibre.site_id')
                .'. Revisa que la cuenta sea la de Colombia.');
        }

        return $vendedor;
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function traerPublicaciones(Cliente $cliente, int $sellerId): Collection
    {
        $limite = (int) $this->option('items');

        $busqueda = $cliente->get('/users/'.$sellerId.'/items/search', [
            'status' => 'active',
            'limit' => $limite,
        ]);

        $total = $busqueda['paging']['total'] ?? 0;
        $this->newLine();
        $this->line('Publicaciones activas en la cuenta: '.$total.' (se muestrean '.$limite.')');

        if ($total > 1000) {
            $this->warn('Con más de 1000 publicaciones el offset deja de funcionar: la sincronización'
                .' completa tendrá que usar search_type=scan y paginar con scroll_id.');
        }

        // El search solo devuelve IDs; el detalle va por multiget en lotes de 20.
        return $cliente->multiget($busqueda['results'] ?? [], self::ATRIBUTOS);
    }

    /**
     * Deduce el camino de escritura de una publicación.
     *
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    private function analizar(Cliente $cliente, array $item): array
    {
        $variaciones = count($item['variations'] ?? []);
        $userProductId = $item['user_product_id'] ?? null;
        $multiorigen = false;
        $ubicaciones = '—';

        if ($userProductId) {
            [$multiorigen, $ubicaciones] = $this->revisarStockMultiorigen($cliente, $userProductId);
        }

        return [
            'id' => $item['id'],
            'titulo' => Str::limit($item['title'] ?? '', 28),
            'logistic_type' => $item['shipping']['logistic_type'] ?? '—',
            'user_product_id' => $userProductId ?? '—',
            'variaciones' => $variaciones,
            'ubicaciones' => $ubicaciones,
            'cantidad' => $item['available_quantity'] ?? '—',
            'estado' => trim(($item['status'] ?? '').' '.implode(',', $item['sub_status'] ?? [])),
            'camino' => $this->caminoDeEscritura($multiorigen, $userProductId, $variaciones),
        ];
    }

    /**
     * Un 404 aquí es ambiguo: puede ser que la cuenta no use User Products, o que el
     * User Product exista pero todavía no tenga stock inicializado en ninguna ubicación.
     * El recurso no existe hasta que se crea la primera location, así que no se puede
     * concluir "no hay multiorigen" a partir de una sola publicación.
     *
     * @return array{0: bool, 1: string}
     */
    private function revisarStockMultiorigen(Cliente $cliente, string $userProductId): array
    {
        try {
            $stock = $cliente->get('/user-products/'.$userProductId.'/stock');
        } catch (Throwable) {
            return [false, 'sin stock (404)'];
        }

        $tipos = collect($stock['locations'] ?? [])->pluck('type')->unique();

        return [
            $tipos->contains('seller_warehouse'),
            $tipos->implode(', ') ?: 'sin locations',
        ];
    }

    private function caminoDeEscritura(bool $multiorigen, ?string $userProductId, int $variaciones): string
    {
        return match (true) {
            $multiorigen => 'PUT /user-products/{id}/stock/type/seller_warehouse (+ X-Version)',
            $variaciones > 0 => 'PUT /items/{id} con variations[]',
            (bool) $userProductId => 'PUT /items/{id} (MELI propaga al user_product)',
            default => 'PUT /items/{id} con available_quantity',
        };
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $analisis
     */
    private function mostrarPublicaciones(Collection $analisis): void
    {
        $this->newLine();
        $this->info('Publicaciones muestreadas');
        $this->table(
            ['ID', 'Título', 'Logística', 'User product', 'Var.', 'Locations', 'Cant.', 'Estado'],
            $analisis->map(fn (array $f) => [
                $f['id'], $f['titulo'], $f['logistic_type'], $f['user_product_id'],
                $f['variaciones'], $f['ubicaciones'], $f['cantidad'], $f['estado'],
            ])->all()
        );
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $analisis
     */
    private function mostrarConclusion(Collection $analisis): void
    {
        $caminos = $analisis->pluck('camino')->countBy()->sortDesc();

        $this->newLine();
        $this->info('Cómo hay que escribir el stock');
        $this->table(
            ['Camino', 'Publicaciones'],
            $caminos->map(fn (int $n, string $camino) => [$camino, $n])->values()->all()
        );

        if ($caminos->count() > 1) {
            $this->warn('La cuenta mezcla configuraciones: el servicio de sincronización tendrá que'
                .' decidir el camino por publicación, no uno global.');
        }

        $conFull = $analisis->where('logistic_type', 'fulfillment')->count();

        if ($conFull > 0) {
            $this->newLine();
            $this->warn($conFull.' publicación(es) en Full. El stock de Full lo gestiona MELI y es un'
                .' contador independiente del stock local: no se escribe desde la API del vendedor.'
                .' Empujar un único número de inventario a ambos produce sobreventa.');
        }
    }
}
