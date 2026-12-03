<?php

namespace App\Console\Commands;

use App\Services\MercadoLibre\Api\Usuarios;
use Illuminate\Console\Command;
use Throwable;

// Inspector de llamadas a la API, un Postman de consola.
//
// Existe para poder mirar cualquier endpoint sin escribir código ni salir del proyecto,
// y sobre todo para ver el request tal como sale: método, URL completa, headers y token.
//
// Solo GET. Con POST y PUT era una puerta para escribir en MELI
// por fuera de SincronizadorDiario::ESCRIBIR_EN_MELI, que se fijó como única llave de
// escritura. Para depurar basta con leer; la prueba de escritura es meli:probar-escritura.
// Se conserva el argumento 'metodo' para no romper la forma de uso "meli:request GET …".
class RequestMeli extends Command
{
    protected $signature = 'meli:request
                            {metodo : Solo GET}
                            {endpoint : Ruta desde la raíz de la API, ej. /items/MCO2122073114}
                            {--q=* : Parámetro de query, formato clave=valor (repetible)}
                            {--token : Muestra el token completo en vez de enmascarado}';

    protected $description = 'Ejecuta una llamada cruda contra la API de Mercado Libre y muestra el intercambio completo';

    public function handle(): int
    {
        $metodo = strtolower($this->argument('metodo'));
        $endpoint = '/'.ltrim($this->argument('endpoint'), '/');

        if ($metodo !== 'get') {
            $this->error('Método no soportado: '.strtoupper($metodo).'. Este comando solo lee (GET); '
                .'escribir en Mercado Libre depende de ESCRIBIR_EN_MELI en SincronizadorDiario.');

            return self::FAILURE;
        }

        try {
            $api = new class extends Usuarios
            {
                /**
                 * Expone el Cliente para que el comando pueda llamar cualquier ruta. En
                 * los servicios normales esto queda protegido a propósito: se llama por
                 * métodos con nombre, no por ruta suelta.
                 *
                 * @param  array<string, mixed>  $datos
                 * @return array<mixed>
                 */
                public function crudo(string $metodo, string $endpoint, array $datos): array
                {
                    return $this->cliente->{$metodo}($endpoint, $datos);
                }

                public function tokenCompleto(): string
                {
                    return $this->cuenta->access_token;
                }

                public function tokenCorto(): string
                {
                    return $this->tokenEnmascarado();
                }

                public function url(): string
                {
                    return $this->baseUrl();
                }
            };
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $datos = $this->queryDeOpciones();

        $this->mostrarRequest($api, $metodo, $endpoint, $datos);

        try {
            $respuesta = $api->crudo($metodo, $endpoint, $datos);
        } catch (Throwable $e) {
            $this->newLine();
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->newLine();
        $this->info('── RESPUESTA ──');
        $this->line(json_encode($respuesta, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return self::SUCCESS;
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    private function mostrarRequest(object $api, string $metodo, string $endpoint, array $datos): void
    {
        $url = $api->url().$endpoint;

        if ($datos !== []) {
            $url .= '?'.http_build_query($datos);
        }

        $this->newLine();
        $this->info('── REQUEST ──');
        $this->line('Entorno   : '.$api->entorno().'  (seller '.$api->cuenta()->seller_id.')');
        $this->line('Método    : '.strtoupper($metodo));
        $this->line('URL       : '.$url);
        $this->line('Headers   : Authorization: Bearer '.($this->option('token') ? $api->tokenCompleto() : $api->tokenCorto()));
        $this->line('            Accept: application/json');
    }

    /**
     * @return array<string, string>
     */
    private function queryDeOpciones(): array
    {
        $query = [];

        foreach ($this->option('q') as $par) {
            [$clave, $valor] = array_pad(explode('=', $par, 2), 2, '');
            $query[$clave] = $valor;
        }

        return $query;
    }
}
