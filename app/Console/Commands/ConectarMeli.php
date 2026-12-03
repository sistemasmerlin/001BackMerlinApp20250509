<?php

namespace App\Console\Commands;

use App\Services\MercadoLibre\Autorizador;
use Illuminate\Console\Command;
use RuntimeException;

// Canje manual del code, para cuando el redirect no devuelve el
// navegador a Merlin. Hoy pasa siempre —el callback público lo atiende Rinova y todavía
// no reenvía—, y en producción servirá de rescate el día que ese salto falle: el code se
// copia del detalle del evento y la conexión se restablece sin tocar la base a mano.
//
// El state no se valida aquí a propósito: no hay sesión en consola, y quien ejecuta el
// comando ya tiene acceso al servidor, que es una confianza mayor que la que el state
// protege.
class ConectarMeli extends Command
{
    protected $signature = 'meli:conectar {code : El code que devolvió Mercado Libre (empieza por TG-)}';

    protected $description = 'Canjea manualmente un code de Mercado Libre y deja la cuenta conectada';

    public function handle(Autorizador $autorizador): int
    {
        $code = trim($this->argument('code'));

        $this->info('Canjeando el code con Mercado Libre...');

        try {
            $cuenta = $autorizador->canjearCode($code);
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());
            $this->line('');
            $this->line('Causas habituales: el code ya se usó, expiró (viven pocos minutos),');
            $this->line('o el MELI_REDIRECT_URI del .env no coincide con el registrado en el DevCenter.');

            return self::FAILURE;
        }

        $this->newLine();
        $this->info('Cuenta conectada.');

        $this->table(['Dato', 'Valor'], [
            ['seller_id', $cuenta->seller_id],
            ['nickname', $cuenta->nickname ?? '—'],
            ['scopes', $cuenta->scopes ?? '—'],
            ['estado', $cuenta->estado],
            // cambio --- 01/10/2026: ->local(), expires_at está en UTC y salía 5 horas adelantado
            ['token vence', $cuenta->expires_at->local()->format('d/m/Y H:i:s')],
        ]);

        $this->line('Siguiente paso: php artisan meli:diagnosticar');

        return self::SUCCESS;
    }
}
