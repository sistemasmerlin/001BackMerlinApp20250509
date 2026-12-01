<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Permitir únicamente tokens válidos de usuarios activos.
        Sanctum::authenticateAccessTokensUsing(
            function ($accessToken, $isValid) {
                return $isValid
                    && (bool) $accessToken->tokenable?->activo;
            }
        );
    }
}