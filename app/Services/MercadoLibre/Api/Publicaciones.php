<?php

namespace App\Services\MercadoLibre\Api;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Throwable;

// Endpoints de publicaciones e inventario.
//
// El camino de escritura de esta cuenta está confirmado por el diagnóstico del
// 11/09/2026: 477 publicaciones, todas con user_product_id, ninguna con variaciones,
// locations en selling_address (sin multiorigen). O sea PUT /items/{id} con
// available_quantity, que MELI propaga al user_product.
class Publicaciones extends RecursoApi
{
    /** Atributos que necesita el catálogo local. Pedir solo estos aligera la respuesta. */
    public const ATRIBUTOS_CATALOGO = [
        'id', 'title', 'status', 'sub_status', 'available_quantity',
        'user_product_id', 'variations', 'shipping', 'attributes',
        // Con promoción activa, price es el rebajado y el regular viene en original_price:
        // comparar solo contra price daba diferencias falsas.
        'price',
        'original_price',
    ];

    /**
     * IDs de las publicaciones del vendedor.
     *
     *   GET https://api.mercadolibre.com/users/1040144683/items/search?status=active&limit=100&offset=0
     *   Authorization: Bearer APP_USR-...
     *
     * Devuelve solo IDs, nunca el detalle. Máximo 100 por página.
     *
     * El tope es 100, no 50 (doc de MELI "Ítems y búsquedas" y
     * probado contra la cuenta: paging.limit vuelve en 100). El default se deja en 50
     * porque es lo que MELI devuelve sin limit; todosLosIds() pide 100 explícitamente.
     *
     * @return array<string, mixed> results[], paging{total,offset,limit}
     */
    public function buscar(string $status = 'active', int $limite = 50, int $offset = 0): array
    {
        $metodo = 'GET';
        $endpoint = '/users/'.$this->cuenta->seller_id.'/items/search';
        $params = [
            'status' => $status,
            'limit' => $limite,
            'offset' => $offset,
        ];

        $this->registrar('buscar', $metodo, $endpoint, $params);

        $respuesta = $this->cliente->get($endpoint, $params);

        // Solo conteo y total, no los IDs: el detalle de cada uno ya lo deja el multiget.
        Log::info('MELI buscar · respuesta', [
            'status' => $status,
            'offset' => $offset,
            'ids' => count($respuesta['results'] ?? []),
            'total' => $respuesta['paging']['total'] ?? null,
        ]);

        return $respuesta;
    }

    /**
     * Todos los IDs del vendedor, paginando solo.
     *
     * Con más de 1000 publicaciones el offset deja de funcionar y hay que pasar a
     * search_type=scan con scroll_id. El límite es por consulta, y cada estado se pide
     * por separado: el 18/09/2026 eran 471 activas y unas 305 pausadas, así que el offset
     * alcanza — pero el aviso queda porque el día que un estado cruce las 1000, esto
     * devolvería un catálogo incompleto en silencio, que es la peor forma de fallar.
     *
     * @return array<int, string>
     */
    public function todosLosIds(string $status = 'active'): array
    {
        $porPagina = 100;
        $ids = [];
        $offset = 0;

        do {
            $pagina = $this->buscar($status, $porPagina, $offset);
            $lote = $pagina['results'] ?? [];
            $ids = array_merge($ids, $lote);
            $offset += $porPagina;
        } while (count($lote) === $porPagina && $offset < 1000);

        return $ids;
    }

    /**
     * IDs de las publicaciones que tienen una referencia del ERP.
     *
     *   GET https://api.mercadolibre.com/users/1040144683/items/search?seller_sku=113182000&status=active&limit=100
     *   Authorization: Bearer APP_USR-...
     *
     * Base de la escritura por SKU. MELI no permite escribir stock
     * por referencia, solo por publicación, así que primero hay que saber qué
     * publicaciones tiene cada SKU. Trae todas, compartan bolsillo o no.
     *
     * Activas y pausadas se piden por separado. Una publicación que se quedó sin stock
     * pasa a paused/out_of_stock; si solo se consultaran las activas, nunca volvería a
     * recibir unidades aunque el ERP las tuviera. El 17/09/2026 eran 305 pausadas frente
     * a 472 activas.
     *
     * limit=100 es el máximo real del endpoint (verificado): si se pide más, MELI recorta
     * sin avisar.
     *
     * @return array<int, string>
     */
    public function buscarPorSku(string $sku, string $status = 'active'): array
    {
        $metodo = 'GET';
        $endpoint = '/users/'.$this->cuenta->seller_id.'/items/search';
        $params = [
            'seller_sku' => $sku,
            'status' => $status,
            'limit' => 100,
        ];

        $this->registrar('buscarPorSku', $metodo, $endpoint, $params);

        $ids = $this->cliente->get($endpoint, $params)['results'] ?? [];

        // Aquí los IDs son pocos y sí se dejan: qué publicaciones encontró cada referencia.
        Log::info('MELI buscarPorSku · respuesta', [
            'sku' => $sku,
            'status' => $status,
            'ids' => $ids,
        ]);

        return $ids;
    }

    /**
     * Detalle de una publicación.
     *
     *   GET https://api.mercadolibre.com/items/MCO2122073114?attributes=id,title,available_quantity
     *   Authorization: Bearer APP_USR-...
     *
     * @param  array<int, string>  $atributos
     * @return array<string, mixed>
     */
    public function detalle(string $itemId, array $atributos = []): array
    {
        $metodo = 'GET';
        $endpoint = '/items/'.$itemId;
        $params = $atributos === [] ? [] : ['attributes' => implode(',', $atributos)];

        $this->registrar('detalle', $metodo, $endpoint, $params);

        return $this->cliente->get($endpoint, $params);
    }

    /**
     * Detalle de varias publicaciones, en lotes de 20.
     *
     *   GET https://api.mercadolibre.com/items/bulk?ids=MCO111,MCO222&attributes=id,status_code,error,body.id,body.title
     *   Authorization: Bearer APP_USR-...
     *
     * La respuesta viene en formato verbose: cada elemento trae su propio status_code.
     * El Cliente ya descarta los que fallan y registra el motivo.
     *
     * Los atributos se pasan sin prefijo: el Cliente les pone el body. que exige el
     * endpoint, para que ningún llamador tenga que saberlo.
     *
     * @param  array<int, string>  $ids
     * @param  array<int, string>  $atributos
     * @return Collection<int, array<string, mixed>>
     */
    public function multiget(array $ids, array $atributos = self::ATRIBUTOS_CATALOGO): Collection
    {
        $this->registrar('multiget', 'GET', '/items/bulk', [
            'ids' => count($ids).' ids',
            'attributes' => implode(',', $atributos),
        ]);

        $items = $this->cliente->multiget($ids, $atributos);

        $this->registrarRespuestaMultiget($items);

        return $items;
    }

    /**
     * Deja en el log lo que respondió MELI, para poder auditar después qué trajo.
     *
     * Una línea por lote de 20, sin attributes, shipping ni variations (lo que hace pesada
     * la respuesta). Un campo que no se pidió sale como "—".
     *
     * @param  Collection<int, array<string, mixed>>  $items
     */
    private function registrarRespuestaMultiget(Collection $items): void
    {
        $lotes = (int) ceil($items->count() / 20);

        $items->chunk(20)->values()->each(function (Collection $lote, int $indice) use ($lotes) {
            Log::info('MELI multiget · respuesta', [
                'lote' => ($indice + 1).'/'.$lotes,
                'items' => $lote->map(fn (array $item) => ($item['id'] ?? '?')
                    .' sku='.(self::skuDe($item) ?? '—')
                    .' '.($item['status'] ?? '—')
                    .(($item['sub_status'] ?? []) !== [] ? '/'.implode(',', (array) $item['sub_status']) : '')
                    .' qty='.($item['available_quantity'] ?? '—')
                    .' $'.(isset($item['price']) ? number_format((float) $item['price'], 0, ',', '.') : '—')
                    // Con promoción, el $ de arriba es el rebajado; aquí va el regular.
                    .(isset($item['original_price']) ? ' regular=$'.number_format((float) $item['original_price'], 0, ',', '.') : '')
                )->values()->all(),
            ]);
        });
    }

    /**
     * Actualiza el stock de una publicación.
     *
     *   PUT https://api.mercadolibre.com/items/MCO2122073114
     *   Authorization: Bearer APP_USR-...
     *   Content-Type:  application/json
     *   Body:          { "available_quantity": 35 }
     *
     * MELI propaga el valor al user_product y de ahí a todas las publicaciones que lo
     * comparten. Por eso no hay que escribir publicación por publicación: basta una por
     * user_product.
     *
     * NO usar con publicaciones en Full: su stock está en la bodega de MELI y es un
     * contador independiente. La validación de eso vive en el sincronizador, no aquí,
     * para que este método siga siendo una traducción literal del endpoint.
     *
     * @return array<string, mixed>
     */
    public function actualizarStock(string $itemId, int $cantidad): array
    {
        $metodo = 'PUT';
        $endpoint = '/items/'.$itemId;
        $params = ['available_quantity' => $cantidad];

        $this->registrar('actualizarStock', $metodo, $endpoint, $params);

        return $this->cliente->put($endpoint, $params);
    }

    /**
     * Actualiza el precio de una publicación.
     *
     *   PUT https://api.mercadolibre.com/items/MCO2017717576
     *   Authorization: Bearer APP_USR-...
     *   Content-Type:  application/json
     *   Body:          { "price": 316382 }
     *
     * Se manda solo price; probado contra la cuenta real el 13/10/2026.
     *
     * Dos comportamientos de MELI que quien llame debe conocer:
     *   · Con promoción activa, el PUT se acepta y la promoción sigue: el precio nuevo
     *     queda como estándar y se ve al terminar la promoción. original_price sigue
     *     devolviendo el anterior; para confirmar lo escrito, precioEstandar().
     *   · El precio pasa solo a la publicación de catálogo enlazada, unos segundos
     *     después. Si se le escribe mientras llega, MELI responde 409
     *     (ver SincronizadorDiario::llegoPorPropagacion()).
     *
     * Traducción literal del endpoint: qué publicaciones reciben precio lo decide
     * SincronizadorDiario.
     *
     * @return array<string, mixed>
     */
    public function actualizarPrecio(string $itemId, int $precio): array
    {
        $metodo = 'PUT';
        $endpoint = '/items/'.$itemId;
        $params = ['price' => $precio];

        $this->registrar('actualizarPrecio', $metodo, $endpoint, $params);

        return $this->cliente->put($endpoint, $params);
    }

    /**
     * Precio estándar (regular) vigente de una publicación, o null si no se pudo leer.
     *
     *   GET https://api.mercadolibre.com/items/MCO1358389779/prices
     *   Authorization: Bearer APP_USR-...
     *
     * Para verificar una escritura de precio: con promoción activa, GET /items/{id} sigue
     * mostrando el regular anterior; aquí el estándar ya trae el valor escrito.
     */
    public function precioEstandar(string $itemId): ?int
    {
        $metodo = 'GET';
        $endpoint = '/items/'.$itemId.'/prices';

        $this->registrar('precioEstandar', $metodo, $endpoint);

        try {
            $estandar = collect($this->cliente->get($endpoint)['prices'] ?? [])->firstWhere('type', 'standard');
        } catch (Throwable) {
            return null;
        }

        return isset($estandar['amount']) ? (int) round((float) $estandar['amount']) : null;
    }

    /**
     * Stock por ubicación de un user product.
     *
     *   GET https://api.mercadolibre.com/user-products/MCOU2417475735/stock
     *   Authorization: Bearer APP_USR-...
     *
     * Sirve para detectar multiorigen: si alguna location tiene type "seller_warehouse",
     * la cuenta pasó a warehouse_management y PUT /items deja de servir para escribir.
     *
     * Un 404 es ambiguo —puede ser que no haya multiorigen, o que el user product exista
     * sin stock inicializado— así que se devuelve null en vez de interpretarlo aquí.
     *
     * @return array<string, mixed>|null
     */
    public function stockDeUserProduct(string $userProductId): ?array
    {
        $metodo = 'GET';
        $endpoint = '/user-products/'.$userProductId.'/stock';

        $this->registrar('stockDeUserProduct', $metodo, $endpoint);

        try {
            return $this->cliente->get($endpoint);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Extrae el SELLER_SKU —la referencia del ERP— del arreglo de atributos.
     *
     * Está en las 477 publicaciones de la cuenta. No confundir con seller_custom_field,
     * que solo trae valor en 239 de ellas y por eso no sirve como puente.
     *
     * @param  array<string, mixed>  $item
     */
    public static function skuDe(array $item): ?string
    {
        foreach ($item['attributes'] ?? [] as $atributo) {
            if (($atributo['id'] ?? null) === 'SELLER_SKU') {
                return $atributo['value_name'] ?? null;
            }
        }

        return null;
    }
}