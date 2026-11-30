<?php

namespace App\Http\Controllers\Mercadolibre;

use App\Http\Controllers\Controller;

use App\Services\MercadoLibre\Autorizador;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

class OAuthController extends Controller
{
/** Clave de sesión donde vive el state mientras el vendedor autoriza en MELI. */
    private const CLAVE_STATE = 'meli.oauth_state';

    public function __construct(private readonly Autorizador $autorizador) {}

    /**
     * Manda al vendedor a la pantalla de autorización de Mercado Libre.
     */
    public function conectar(Request $request): RedirectResponse
    {
        if (! $this->credencialesConfiguradas()) {
            return $this->volverConError('Faltan MELI_APP_ID o MELI_SECRET_KEY en el .env.');
        }

        // El state protege contra CSRF: al volver comprobamos que la respuesta
        // corresponde a una autorización que iniciamos nosotros y no a un enlace que
        // alguien le pasó al usuario.
        $state = Str::random(40);
        $request->session()->put(self::CLAVE_STATE, $state);

        return redirect()->away($this->autorizador->urlDeAutorizacion($state));
    }

    /**
     * Recibe el code de Mercado Libre y lo canjea por los tokens.
     */
    public function callback(Request $request): RedirectResponse
    {
        // El vendedor pudo apretar "Cancelar" en la pantalla de MELI.
        if ($request->filled('error')) {
            return $this->volverConError(
                'Mercado Libre rechazó la autorización: '.$request->string('error_description')->value()
            );
        }

        $stateEsperado = $request->session()->pull(self::CLAVE_STATE);

        if (! $stateEsperado || ! hash_equals($stateEsperado, (string) $request->query('state'))) {
            return $this->volverConError('La autorización no coincide con la que se inició desde Merlin.');
        }

        if (! $request->filled('code')) {
            return $this->volverConError('Mercado Libre no devolvió el código de autorización.');
        }

        try {
            $cuenta = $this->autorizador->canjearCode($request->query('code'), Auth::id());
        } catch (RuntimeException $e) {
            return $this->volverConError($e->getMessage());
        }

        // Vuelve a la pantalla de Mercado Libre, no a usuarios, y con la clave de flash
        // que pinta el layout ('estado'). Con cualquier otra clave, la conexión se
        // completaría y la pantalla no diría nada.
        return redirect()
            ->route('meli.index')
            ->with('estado', 'Cuenta de Mercado Libre conectada: '.($cuenta->nickname ?? $cuenta->seller_id).'.');
    }

    private function credencialesConfiguradas(): bool
    {
        return filled(config('services.mercadolibre.app_id'))
            && filled(config('services.mercadolibre.secret_key'))
            && filled(config('services.mercadolibre.redirect_uri'));
    }

    private function volverConError(string $mensaje): RedirectResponse
    {
        Log::warning('MELI: autorización fallida', ['motivo' => $mensaje]);

        // 'error' es la clave que el layout convierte en aviso. Con cualquier otra, el
        // motivo del fallo quedaría solo en el log y el operador vería la pantalla como
        // si nada hubiera pasado.
        return redirect()->route('meli.index')->with('error', $mensaje);
    }
}
