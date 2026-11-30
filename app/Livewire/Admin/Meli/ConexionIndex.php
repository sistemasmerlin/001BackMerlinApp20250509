<?php

namespace App\Livewire\Admin\Meli;

use App\Models\MeliCuenta;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;
use Livewire\Attributes\Title;

#[Title('Mercado Libre - Conexión')]
class ConexionIndex extends Component
{
    public function mount(): void
    {
        Gate::authorize('meli.ver');
    }

    public function actualizar(): void
    {
        Gate::authorize('meli.ver');
    }

    public function render()
    {
        Gate::authorize('meli.ver');

        $cuentas = MeliCuenta::query()
            ->with('conectadoPor')
            ->orderBy('nickname')
            ->get();

        $credencialesListas = filled(config('services.mercadolibre.app_id'))
            && filled(config('services.mercadolibre.secret_key'))
            && filled(config('services.mercadolibre.redirect_uri'));

        $activas = $cuentas->filter(
            fn ($cuenta) => $cuenta->estaActiva()
        );

        $caidas = $cuentas->reject(
            fn ($cuenta) => $cuenta->estaActiva()
        );

        return view('livewire.admin.meli.conexion-index', [
            'cuentas' => $cuentas,
            'credencialesListas' => $credencialesListas,
            'totalCuentas' => $cuentas->count(),
            'totalActivas' => $activas->count(),
            'totalCaidas' => $caidas->count(),
        ]);
    }
}