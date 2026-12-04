<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;
use Illuminate\Support\Carbon;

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

        Carbon::macro('local', function () {
            return $this->copy()->timezone(
                config('app.zona_visual', 'America/Bogota')
            );
        });
    }
}