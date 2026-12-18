<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Renovación de listas de precios
|--------------------------------------------------------------------------
*/

Schedule::command('listas-precios:renovar')
    ->timezone('America/Bogota')
    ->cron('0 6,9,12,15,17 * * *')
    ->withoutOverlapping();

Schedule::command('listas-precios:renovar')
    ->timezone('America/Bogota')
    ->dailyAt('14:10')
    ->withoutOverlapping();

/*
|--------------------------------------------------------------------------
| Sincronización Mercado Libre y reporte por correo
|--------------------------------------------------------------------------
|
| Ejecutar cada hora desde las 06:00 hasta las 22:00.
| Actualizar inventario y precios.
| Enviar reporte a Sistemas y Ecommerce.
|
*/

Schedule::command('listas-precios:renovar-pdf')
    ->timezone('America/Bogota')
    ->cron('0 8,10,12,14,16 * * *')
    ->withoutOverlapping();


Schedule::command('meli:sincronizar-reporte')
    ->timezone('America/Bogota')
    ->cron('0 6-22 * * *')
    ->withoutOverlapping()
    ->runInBackground()
    ->appendOutputTo(
        storage_path('logs/meli-sincronizacion.log')
    );