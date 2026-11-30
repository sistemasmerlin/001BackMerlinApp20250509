<?php

namespace App\Http\Controllers\Mercadolibre;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\MeliCuenta;
use Illuminate\View\View;

class CuentaController extends Controller
{
    public function index(): View
    {
        return view('meli.index', [
            'cuentas' => MeliCuenta::query()
                ->with('conectadoPor:id,name')
                ->orderByDesc('id')
                ->get(),

            // Sin credenciales en el .env el botón de conectar lleva a un
            // error; mejor decirlo antes de que lo apriete.
            'credencialesListas' => $this->credencialesConfiguradas(),
        ]);
    }

    private function credencialesConfiguradas(): bool
    {
        return filled(config('services.mercadolibre.app_id'))
            && filled(config('services.mercadolibre.secret_key'))
            && filled(config('services.mercadolibre.redirect_uri'));
    }
}
