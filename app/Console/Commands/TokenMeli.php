<?php

namespace App\Console\Commands;

use App\Models\MeliCuenta;
use App\Services\MercadoLibre\Autorizador;
use Illuminate\Console\Command;
use Throwable;

// Imprime el access_token vigente para pegarlo en Postman.
//
// Existe para que Postman NUNCA tenga que refrescar por su cuenta. El refresh_token de
// MELI es de un solo uso: si Postman lo gasta, el que Merlin tiene guardado muere y la
// integración se cae a las 6 horas. Aquí se lee el token que Merlin ya administra, y
// Postman queda como consumidor pasivo.
class TokenMeli extends Command
{
    protected $signature = 'meli:token
                            {--entorno=produccion : produccion | pruebas}
                            {--solo : Imprime únicamente el token, sin adornos, para canalizarlo}';

    protected $description = 'Muestra el access_token vigente de Mercado Libre (para Postman)';

    public function handle(Autorizador $autorizador): int
    {
        $cuenta = MeliCuenta::delEntorno($this->option('entorno'));

        if (! $cuenta) {
            $this->error('No hay cuenta activa para el entorno "'.$this->option('entorno').'".');

            return self::FAILURE;
        }

        // Si está por vencer se refresca aquí, en Merlin, que es el único que debe
        // hacerlo. Así el token que copias a Postman dura las 6 horas completas.
        if ($cuenta->necesitaRefresco()) {
            try {
                $cuenta = $autorizador->refrescar($cuenta);
            } catch (Throwable $e) {
                $this->error($e->getMessage());

                return self::FAILURE;
            }
        }

        if ($this->option('solo')) {
            $this->line($cuenta->access_token);

            return self::SUCCESS;
        }

        $this->table(['Dato', 'Valor'], [
            ['entorno', $cuenta->entorno],
            ['seller_id', $cuenta->seller_id],
            ['nickname', $cuenta->nickname ?? '—'],
            // cambio --- 01/10/2026: ->local(), expires_at está en UTC y salía 5 horas adelantado
            ['vence', $cuenta->expires_at->local()->format('d/m/Y H:i:s').' ('.$cuenta->expires_at->diffForHumans().')'],
        ]);

        $this->newLine();
        $this->line('Pega esto en la variable access_token del entorno de Postman:');
        $this->newLine();
        $this->line($cuenta->access_token);
        $this->newLine();
        $this->warn('No configures el refresh de token en Postman: el refresh_token es de un solo uso');
        $this->warn('y gastarlo allá deja a Merlin sin forma de renovar.');

        return self::SUCCESS;
    }
}
