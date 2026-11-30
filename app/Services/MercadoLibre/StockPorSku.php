<?php

namespace App\Services\MercadoLibre;

use App\Models\MeliPublicacion;
use App\Services\MercadoLibre\Api\Publicaciones;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

// Escribe el stock de una referencia del ERP en todas sus
// publicaciones de Mercado Libre.
//
// La API de MELI solo acepta escrituras por publicación. Esta clase traduce "SKU =
// cantidad" a las escrituras concretas, con tres reglas acordadas el 16/09/2026:
//
//   1. Una escritura por BOLSILLO (user_product), no por publicación. Las publicaciones
//      sincronizadas comparten bolsillo y MELI les propaga el valor; los bolsillos
//      distintos no se hablan entre sí y hay que escribir cada uno.
//   2. La MISMA cantidad en todos los bolsillos del SKU. La referencia es la que manda.
//   3. Full nunca se toca: su stock vive en la bodega de MELI.
//
// Además solo escribe donde hay diferencia con lo que MELI tiene en ese momento, para
// que sincronizar no multiplique llamadas sin necesidad.
//
// Funciona en dos pasos a propósito: plan() no escribe nada y aplicar() ejecuta un plan
// ya revisado. Así lo que se muestra al operador es exactamente lo que se va a enviar.
class StockPorSku
{
    public const ACCION_ESCRIBIR = 'escribir';

    public const ACCION_SIN_CAMBIO = 'sin_cambio';

    public const ACCION_EXCLUIDO_FULL = 'excluido_full';

    /** Estados que pueden recibir stock. "closed" no: una publicación finalizada no revive. */
    public const ESTADOS_A_CONSULTAR = ['active', 'paused'];

    private const ATRIBUTOS = [
        'id', 'title', 'status', 'sub_status', 'available_quantity', 'user_product_id', 'shipping',
    ];

    public function __construct(private readonly Publicaciones $api) {}

    /**
     * Instancia con la cuenta que marque el flag $usarProduccion de RecursoApi.
     */
    public static function nuevo(): self
    {
        return new self(new Publicaciones);
    }

    public function api(): Publicaciones
    {
        return $this->api;
    }

    /**
     * Calcula qué habría que escribir, sin escribir nada.
     *
     * La consulta va en vivo contra MELI y no contra el catálogo local: la comparación
     * tiene que hacerse con el stock de este momento, no con el de la última descarga.
     *
     * @return array{sku: string, cantidad: int, bolsillos: list<array<string, mixed>>}
     */
    public function plan(string $sku, int $cantidad): array
    {
        if ($cantidad < 0) {
            throw new InvalidArgumentException('La cantidad no puede ser negativa.');
        }

        $ids = collect(self::ESTADOS_A_CONSULTAR)
            ->flatMap(fn (string $status) => $this->api->buscarPorSku($sku, $status))
            ->unique()
            ->values()
            ->all();

        $publicaciones = $ids === [] ? collect() : $this->api->multiget($ids, self::ATRIBUTOS);

        $bolsillos = $publicaciones
            // Sin user_product_id la publicación es su propio bolsillo. En esta cuenta no
            // pasa (todas lo tienen), pero no hay que asumir que siga siendo así.
            ->groupBy(fn (array $publicacion) => $publicacion['user_product_id'] ?? $publicacion['id'])
            ->map(fn (Collection $grupo, string $bolsillo) => $this->planDeBolsillo($bolsillo, $grupo, $cantidad))
            ->values()
            ->all();

        return [
            'sku' => $sku,
            'cantidad' => $cantidad,
            'bolsillos' => $bolsillos,
        ];
    }

    /**
     * Ejecuta las escrituras de un plan.
     *
     * Un bolsillo que falla no detiene los demás: cada uno es un inventario independiente
     * y dejar de escribir los restantes solo agrandaría el descuadre. El resultado de
     * cada uno queda en el plan devuelto.
     *
     * @param  array{sku: string, cantidad: int, bolsillos: list<array<string, mixed>>}  $plan
     * @return array{sku: string, cantidad: int, bolsillos: list<array<string, mixed>>}
     */
    public function aplicar(array $plan): array
    {
        foreach ($plan['bolsillos'] as $indice => $bolsillo) {
            if ($bolsillo['accion'] !== self::ACCION_ESCRIBIR) {
                continue;
            }

            try {
                $this->api->actualizarStock($bolsillo['item_a_escribir'], $plan['cantidad']);

                $plan['bolsillos'][$indice]['resultado'] = 'ok';

                // La copia local refleja la escritura para que el siguiente cuadre no
                // vuelva a detectar una diferencia que ya se corrigió.
                MeliPublicacion::query()
                    ->where('meli_cuenta_id', $this->api->cuenta()->id)
                    ->whereIn('item_id', array_column($bolsillo['publicaciones'], 'id'))
                    ->update(['cantidad_meli' => $plan['cantidad']]);
            } catch (Throwable $e) {
                $plan['bolsillos'][$indice]['resultado'] = $e->getMessage();

                Log::error('MELI: falló la escritura de stock por SKU', [
                    'sku' => $plan['sku'],
                    'user_product_id' => $bolsillo['user_product_id'],
                    'item' => $bolsillo['item_a_escribir'],
                    'cantidad' => $plan['cantidad'],
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $plan;
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $grupo
     * @return array<string, mixed>
     */
    private function planDeBolsillo(string $bolsillo, Collection $grupo, int $cantidad): array
    {
        $logistica = $grupo->first()['shipping']['logistic_type'] ?? null;
        $esFull = $grupo->contains(
            fn (array $p) => ($p['shipping']['logistic_type'] ?? null) === MeliPublicacion::LOGISTICA_FULL
        );

        // Las publicaciones de un mismo bolsillo deberían mostrar la misma cantidad. Si
        // no coinciden, cantidad_actual queda en null y se escribe igual para igualarlas.
        $cantidades = $grupo->pluck('available_quantity')->unique();
        $actual = $cantidades->count() === 1 ? (int) $cantidades->first() : null;

        $accion = match (true) {
            $esFull => self::ACCION_EXCLUIDO_FULL,
            $actual === $cantidad => self::ACCION_SIN_CAMBIO,
            default => self::ACCION_ESCRIBIR,
        };

        // Da igual en cuál se escriba, MELI propaga al resto del bolsillo. Se prefiere una
        // activa solo para que el log sea más fácil de seguir.
        $destino = $grupo->firstWhere('status', 'active') ?? $grupo->first();

        return [
            'user_product_id' => $bolsillo,
            'logistic_type' => $logistica,
            'publicaciones' => $grupo->map(fn (array $p) => [
                'id' => $p['id'],
                'status' => $p['status'] ?? null,
                'sub_status' => implode(',', $p['sub_status'] ?? []),
                'cantidad' => $p['available_quantity'] ?? null,
            ])->values()->all(),
            'cantidad_actual' => $actual,
            'cantidad_nueva' => $cantidad,
            'accion' => $accion,
            'item_a_escribir' => $accion === self::ACCION_ESCRIBIR ? $destino['id'] : null,

            // Una pausa hecha a mano por ecommerce no la levanta el stock: se escribe la
            // cantidad para que quede lista, pero la publicación sigue pausada. Se marca
            // para que el operador no espere verla vendiendo.
            'pausada_por_vendedor' => $grupo->contains(
                fn (array $p) => in_array('paused_by_seller', $p['sub_status'] ?? [], true)
            ),
            'resultado' => null,
        ];
    }
}