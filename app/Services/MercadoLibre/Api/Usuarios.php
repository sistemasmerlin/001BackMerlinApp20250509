<?php

namespace App\Services\MercadoLibre\Api;

// Endpoints de cuenta y usuarios de prueba.
class Usuarios extends RecursoApi
{
    /**
     * Datos del vendedor dueño del token.
     *
     *   GET https://api.mercadolibre.com/users/me
     *   Authorization: Bearer APP_USR-...
     *
     * Además de identificar la cuenta, sirve de latido: MELI revoca las credenciales de
     * las aplicaciones que pasan 4 meses sin llamar a la API, así que conviene que algo
     * toque este endpoint de vez en cuando aunque no haya nada que sincronizar.
     *
     * @return array<string, mixed>
     */
    public function miCuenta(): array
    {
        $metodo = 'GET';
        $endpoint = '/users/me';

        $this->registrar('miCuenta', $metodo, $endpoint);

        return $this->cliente->get($endpoint);
    }

    /**
     * Crea un vendedor ficticio en el site colombiano.
     *
     *   POST https://api.mercadolibre.com/users/test_user
     *   Authorization: Bearer APP_USR-...
     *   Content-Type:  application/json
     *   Body:          { "site_id": "MCO" }
     *
     * Devuelve id, nickname, password y email del usuario creado. Esas credenciales hay
     * que guardarlas al vuelo: no se pueden volver a consultar.
     *
     * Dos límites que conviene tener presentes antes de confiar en lo que se pruebe aquí:
     * los usuarios de prueba caducan, y no reproducen todas las configuraciones
     * logísticas. La cuenta real es cross_docking con User Products, y un usuario de
     * prueba no necesariamente lo será — o sea que sirve para validar el circuito de
     * órdenes, no para dar por buena una escritura de stock.
     *
     * @return array<string, mixed>
     */
    public function crearUsuarioDePrueba(): array
    {
        $metodo = 'POST';
        $endpoint = '/users/test_user';
        $params = ['site_id' => config('services.mercadolibre.site_id')];

        $this->registrar('crearUsuarioDePrueba', $metodo, $endpoint, $params);

        return $this->cliente->post($endpoint, $params);
    }
}