<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class FacturasController extends Controller
{
    public function descargar($prefijo, $consecutivo)
    {
        $prefijo = strtoupper(trim($prefijo));
        $consecutivo = trim((string) $consecutivo);

        $data = $this->consultarFacturaNumrot(
            $prefijo,
            $consecutivo
        );

        // Buscar URL del PDF
        $urlPdf = $this->extraerUrlPdf($data);

        if ($urlPdf) {
            return redirect()->away($urlPdf);
        }

        // Buscar PDF en Base64
        $base64 = $this->extraerBase64($data);

        if ($base64) {

            $binary = base64_decode($base64, true);

            if (
                $binary === false ||
                !str_starts_with($binary, '%PDF-')
            ) {
                abort(502, 'Numrot devolvió un PDF inválido.');
            }

            return response($binary, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="' .
                    $prefijo . $consecutivo . '.pdf"',
            ]);
        }

        abort(404, 'No se encontró el PDF del documento.');
    }

    private function consultarFacturaNumrot(
        $prefijo,
        $consecutivo
    ): array {

        try {

            $url = rtrim(config('services.numrot.url'), '/');

            // Obtener token JWT de Numrot
            $obtenerToken = function () use ($url) {

                $response = Http::acceptJson()
                    ->timeout(30)
                    ->post($url . '/Auth/GetToken', [
                        'User' => config('services.numrot.user'),
                        'Password' => config('services.numrot.password'),
                    ]);

                if (!$response->successful()) {
                    throw new \RuntimeException(
                        'Error autenticando Numrot. HTTP ' .
                        $response->status()
                    );
                }

                $token = trim(
                    $response->body(),
                    " \t\n\r\0\x0B\""
                );

                if (
                    empty($token) ||
                    count(explode('.', $token)) !== 3
                ) {
                    throw new \RuntimeException(
                        'Numrot devolvió un token JWT inválido.'
                    );
                }

                return $token;
            };

            // Reutilizar el mismo token de la API
            $token = Cache::remember(
                'numrot_jwt_token',
                now()->addMinutes(20),
                $obtenerToken
            );

            // Identificar tipo de documento
            $esNota = $prefijo === 'CNC';

            // Numrot maneja FEDQ en lugar de FVM
            $prefijoConsulta = $prefijo === 'FVM'
                ? 'FEDQ'
                : $prefijo;

            $numeroDocumento = $esNota
                ? (string) $consecutivo
                : $prefijoConsulta . $consecutivo;

            // Nueva estructura de consulta
            $body = [
                'filters' => [
                    'DocumentoTipoEstandar' => $esNota
                        ? 'nota'
                        : 'facturadeventa',

                    'DocumentoNumeroCompleto' => $numeroDocumento,
                ],
            ];

            // Consultar documento con Bearer Token
            $consultar = fn ($jwt) => Http::acceptJson()
                ->withToken($jwt)
                ->timeout(30)
                ->post($url . '/Documents/Find', $body);

            $response = $consultar($token);

            // Renovar automáticamente el token si expiró
            if ($response->status() === 401) {

                Cache::forget('numrot_jwt_token');

                $token = $obtenerToken();

                Cache::put(
                    'numrot_jwt_token',
                    $token,
                    now()->addMinutes(20)
                );

                $response = $consultar($token);
            }

            if (!$response->successful()) {

                Log::warning('Error consultando Numrot Web', [
                    'documento' => $numeroDocumento,
                    'status' => $response->status(),
                ]);

                throw new \RuntimeException(
                    'Error consultando Numrot. HTTP ' .
                    $response->status()
                );
            }

            $json = $response->json();

            if (!is_array($json)) {
                throw new \RuntimeException(
                    'Numrot devolvió una respuesta inválida.'
                );
            }

            return $json;

        } catch (\Throwable $e) {

            Log::error('Error integración Numrot Web', [
                'prefijo' => $prefijo,
                'consecutivo' => $consecutivo,
                'error' => $e->getMessage(),
            ]);

            abort(
                502,
                'No fue posible consultar el documento en Numrot.'
            );
        }
    }

    private function extraerUrlPdf(array $data): ?string
    {
        $campos = [
            'UrlPdf',
            'PdfUrl',
            'DownloadUrl',
            'FileUrl',
            'DocumentUrl',
        ];

        $rutas = [
            '',
            '0.',
            'Data.',
            'Data.0.',
            'Documents.0.',
            'Data.Documents.0.',
        ];

        foreach ($rutas as $ruta) {

            foreach ($campos as $campo) {

                $url = data_get($data, $ruta . $campo);

                if (
                    is_string($url) &&
                    filter_var($url, FILTER_VALIDATE_URL) &&
                    in_array(
                        strtolower(parse_url($url, PHP_URL_SCHEME) ?? ''),
                        ['http', 'https'],
                        true
                    )
                ) {
                    return $url;
                }
            }
        }

        return null;
    }

    private function extraerBase64(array $data): ?string
    {
        $campos = [
            'PdfBase64',
            'Base64',
            'ArchivoBase64',
        ];

        $rutas = [
            '',
            '0.',
            'Data.',
            'Data.0.',
            'Documents.0.',
            'Data.Documents.0.',
        ];

        foreach ($rutas as $ruta) {

            foreach ($campos as $campo) {

                $valor = data_get($data, $ruta . $campo);

                if (is_string($valor) && trim($valor) !== '') {

                    return preg_replace(
                        '/^data:application\/pdf;base64,/i',
                        '',
                        trim($valor)
                    );
                }
            }
        }

        return null;
    }
}