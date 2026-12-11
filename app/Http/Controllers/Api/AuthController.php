<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MotivosVisita;
use App\Models\ReporteVisita;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Carbon;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required',
            'ubicacion.lat' => 'required|numeric|between:-90,90',
            'ubicacion.lng' => 'required|numeric|between:-180,180',
        ]);

        $latitud = $request->input('ubicacion.lat');
        $longitud = $request->input('ubicacion.lng');

        /*
        |--------------------------------------------------------------------------
        | Validar credenciales
        |--------------------------------------------------------------------------
        */

        $user = User::where('email', $request->email)->first();

        if (!$user || !Hash::check($request->password, $user->password)) {
            return response()->json([
                'message' => 'Credenciales inválidas',
            ], 401);
        }

        /*
        |--------------------------------------------------------------------------
        | Validar estado del usuario
        |--------------------------------------------------------------------------
        */

        if (!$user->activo) {
            return response()->json([
                'message' => 'Su usuario se encuentra inactivo. Comuníquese con el administrador.',
                'codigo' => 'USUARIO_INACTIVO',
            ], 403);
        }

        /*
        |--------------------------------------------------------------------------
        | Validar roles autorizados
        |--------------------------------------------------------------------------
        */

        if (!$user->hasRole([
            'Asesor',
            'Televentas',
            'Coordinador Comercial',
            'Comercial',
            'Integrador',
        ])) {
            return response()->json([
                'message' => 'Acceso no autorizado. Solo asesores pueden iniciar sesión.',
            ], 403);
        }

        /*
        |--------------------------------------------------------------------------
        | Generar token de acceso
        |--------------------------------------------------------------------------
        */

        $expiration = Carbon::tomorrow()
            ->setHour(5)
            ->setMinute(0)
            ->setSecond(0);

        $tokenResult = $user->createToken('api-token', ['*']);

        $tokenResult->accessToken->expires_at = $expiration;
        $tokenResult->accessToken->save();

        /*
        |--------------------------------------------------------------------------
        | Registrar ubicación de inicio de sesión
        |--------------------------------------------------------------------------
        */

        $ciudad = $this->obtenerCiudadGoogle(
            $latitud,
            $longitud
        );

        $reporte = ReporteVisita::create([
            'nit' => $user->codigo_asesor,
            'razon_social' => $user->name,
            'sucursal' => '000',
            'vendedor' => $user->codigo_asesor,
            'latitud' => $latitud,
            'longitud' => $longitud,
            'ciudad' => $ciudad,
            'notas' => 'Inicio de sesión',
        ]);

        $motivoVentaId = MotivosVisita::where(
            'motivo',
            'Inicio sesion'
        )->value('id');

        if ($motivoVentaId) {
            $reporte->motivos()->attach([$motivoVentaId]);
        }

        /*
        |--------------------------------------------------------------------------
        | Consultar asesores relacionados activos
        |--------------------------------------------------------------------------
        */

        $relacionados = [];

        if ($user->hasRole([
            'Televentas',
            'Coordinador Comercial',
        ])) {

            $relacionados = $user->relacionados()
                ->where('users.activo', true)
                ->select(
                    'users.id',
                    'users.name',
                    'users.email',
                    'users.codigo_asesor',
                    'users.cedula',
                    'users.categoria_asesor',
                    'users.nombre_asesor'
                )
                ->get();
        }

        /*
        |--------------------------------------------------------------------------
        | Respuesta de autenticación
        |--------------------------------------------------------------------------
        */

        return response()->json([
            'token' => $tokenResult->plainTextToken,

            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'roles' => $user->getRoleNames(),
                'codigo_asesor' => $user->codigo_asesor,
                'nombre_asesor' => $user->nombre_asesor,
                'celular' => $user->celular,
                'cedula' => $user->cedula,
                'categoria_asesor' => $user->categoria_asesor,
                'tipo_ruta' => $user->tipo_ruta,
                'valor_viaticos' => $user->valor_viaticos,
                'relacionados' => $relacionados,
            ],

            'expires_at' => $expiration->toDateTimeString(),
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Obtener ciudad mediante Google Maps
    |--------------------------------------------------------------------------
    */

    public function obtenerCiudadGoogle($latitud, $longitud)
    {
        $apiKey = config('services.google_maps.key');

        if (empty($apiKey)) {
            return 'Desconocida';
        }

        try {

            $response = Http::timeout(5)
                ->get(
                    'https://maps.googleapis.com/maps/api/geocode/json',
                    [
                        'latlng' => "{$latitud},{$longitud}",
                        'key' => $apiKey,
                    ]
                );

            if ($response->successful()) {

                $data = $response->json();

                return $data['results'][0]['formatted_address']
                    ?? 'Desconocida';
            }

        } catch (\Exception $e) {

            report($e);
        }

        return 'Desconocida';
    }
}