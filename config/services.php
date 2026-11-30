<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'google_maps' => [
        'key' => env('GOOGLE_MAPS_API_KEY'),
    ],

    'bagisto' => [
        'base_url' => env('BAGISTO_API_URL', 'https://merlinrod.com/api'),
        'email'    => env('BAGISTO_API_EMAIL'),
        'password' => env('BAGISTO_API_PASSWORD'),
    ],


    'numrot' => [
        'url' => env('NUMROT_URL'),
        'user' => env('NUMROT_USER'),
        'password' => env('NUMROT_PASSWORD'),
        'empresa_nit' => env('NUMROT_EMPRESA_NIT'),
    ],

    'auco' => [
        'base_url' => env('AUCO_BASE_URL', 'https://dev.auco.ai/v1.5/ext'),
        'private_key' => env('AUCO_PRIVATE_KEY'),
        'owner_email' => env('AUCO_OWNER_EMAIL'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'mercadolibre' => [
        'app_id' => env('MELI_APP_ID'),
        'secret_key' => env('MELI_SECRET_KEY'),

        // Debe coincidir carácter por carácter con lo registrado en el DevCenter. Se lee
        // de configuración y no de route() a propósito: detrás del proxy inverso Laravel
        // generaría http:// y MELI respondería redirect_uri mismatch.
        'redirect_uri' => env('MELI_REDIRECT_URI'),

        'site_id' => env('MELI_SITE_ID', 'MCO'),
        'auth_url' => env('MELI_AUTH_URL', 'https://auth.mercadolibre.com.co/authorization'),
        'api_url' => env('MELI_API_URL', 'https://api.mercadolibre.com'),

        // cambio --- 01/10/2026: hora y zona de la corrida diaria, en un solo lugar. Pasó de
        // las 6:00 a las 8:00. Antes la hora estaba repetida en routes/console.php y en
        // InventarioController: cambiar una sola dejaba mal el aviso de "corrida faltante".
        // La leen la tarea programada, ese aviso y los textos de las vistas.
        'sincronizacion' => [
            'hora' => '08:00',
            'zona' => 'America/Bogota',
        ],
    ],

    // Credenciales del API de Merlin Admin (Siesa), el ERP del que
    // se lee el inventario. Estaban como constantes en App\Services\Erp\ClienteErp por
    // decisión del 17/09; se sacaron porque el repositorio es remoto (GitHub) y el primer
    // push habría publicado la contraseña. Se llenan en el .env de cada servidor.
    'merlin_admin' => [
        'url' => env('MERLIN_ADMIN_URL', 'https://aplicacion.merlinrod.com'),
        'email' => env('MERLIN_ADMIN_EMAIL'),
        'password' => env('MERLIN_ADMIN_PASSWORD'),
    ],

];
