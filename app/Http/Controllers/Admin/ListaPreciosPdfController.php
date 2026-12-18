<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ListaPreciosPdfController extends Controller
{
    public function descargar(Request $request)
    {
        Gate::authorize('Administrar imagenes productos');

        $datos = $request->validate([
            'lista' => ['required', Rule::in(['001', '202'])],
            'marca' => ['required', 'string', 'max:150'],
        ]);

        $marca = trim($datos['marca']);
        $marcaNormalizada = mb_strtoupper($marca);

        $respuesta = app(ProductosController::class)->index(
            Request::create('/productos', 'GET')
        );

        abort_unless(
            $respuesta->isSuccessful(),
            502,
            'No fue posible consultar los productos.'
        );

        $contenido = $respuesta->getData(true);

        $campoPrecio = $datos['lista'] === '001'
            ? 'precio_1'
            : 'precio_202';

        $productos = collect($contenido['productos'] ?? [])
            ->filter(function ($producto) use (
                $marcaNormalizada,
                $campoPrecio
            ) {
                if (!is_array($producto)) {
                    return false;
                }

                $marcaProducto = mb_strtoupper(
                    trim((string) ($producto['marca_excel'] ?? ''))
                );

                return $marcaProducto === $marcaNormalizada
                    && trim((string) ($producto['referencia'] ?? '')) !== ''
                    && is_numeric($producto['disponible'] ?? null)
                    && (float) $producto['disponible'] > 0
                    && is_numeric($producto[$campoPrecio] ?? null)
                    && is_finite((float) $producto[$campoPrecio])
                    && (float) $producto[$campoPrecio] >= 0;
            })
            ->map(function (array $producto) use ($campoPrecio) {
                return [
                    'referencia' => trim(
                        (string) $producto['referencia']
                    ),
                    'descripcion' => trim(
                        (string) ($producto['descripcion'] ?? '')
                    ),

                    // El campo de origen es antes de IVA.
                    // Se aplica el IVA una sola vez.
                    'precio' => round(
                        (float) $producto[$campoPrecio] * 1.19,
                        2
                    ),
                ];
            })
            ->sort(fn ($a, $b) => strnatcasecmp(
                $a['referencia'],
                $b['referencia']
            ))
            ->values();

        if ($productos->isEmpty()) {
            return back()->withErrors([
                'pdf' => 'No hay productos disponibles con precios válidos '
                    . 'para esa marca y lista.',
            ]);
        }

        $imagenes = $this->indiceImagenes();

        $productos = $productos->map(function ($producto) use ($imagenes) {
            $ruta = $imagenes[
                strtolower($producto['referencia'])
            ] ?? null;

            $producto['imagen'] = $ruta
                ? $this->miniatura($ruta)
                : null;

            return $producto;
        });

        $nombre = 'lista_'
            . (Str::slug($marca) ?: 'marca')
            . '_' . $datos['lista']
            . '_' . now('America/Bogota')->format('Ymd_His')
            . '.pdf';

        return Pdf::loadView('livewire.admin.listas-precios.pdf-marca', [
            'productos' => $productos,
            'marca' => $marca,
            'lista' => $datos['lista'],
            'fecha' => now('America/Bogota')->format('d/m/Y H:i'),
        ])
            ->setPaper('a4', 'portrait')
            ->setOptions([
                'isRemoteEnabled' => false,
                'defaultFont' => 'DejaVu Sans',
            ])
            ->download($nombre);
    }

    private function indiceImagenes(): array
    {
        $carpeta = public_path('storage/productos');

        if (!is_dir($carpeta)) {
            return [];
        }

        $archivos = [];

        foreach (new \DirectoryIterator($carpeta) as $archivo) {
            if (!$archivo->isFile() || $archivo->isLink()) {
                continue;
            }

            if (!preg_match(
                '/\A([A-Za-z0-9][A-Za-z0-9_-]{0,99})-1'
                    . '\.(jpg|jpeg|png|webp)\z/i',
                $archivo->getFilename(),
                $coincidencia
            )) {
                continue;
            }

            $archivos[$archivo->getFilename()] = [
                'referencia' => strtolower($coincidencia[1]),
                'ruta' => $archivo->getPathname(),
            ];
        }

        ksort($archivos);

        $indice = [];

        foreach ($archivos as $archivo) {
            $indice[$archivo['referencia']] ??= $archivo['ruta'];
        }

        return $indice;
    }

    private function miniatura(string $ruta): ?string
    {
        // Miniaturas en memoria: no genera archivos adicionales.
        if (
            !is_readable($ruta)
            || !function_exists('imagecreatefromstring')
            || !function_exists('imagejpeg')
        ) {
            return null;
        }

        $datos = @getimagesize($ruta);

        if (
            !$datos
            || $datos[0] <= 0
            || $datos[1] <= 0
            || $datos[0] * $datos[1] > 16000000
            || filesize($ruta) > 12 * 1024 * 1024
        ) {
            return null;
        }

        $contenido = @file_get_contents($ruta);

        if ($contenido === false) {
            return null;
        }

        $original = @imagecreatefromstring($contenido);

        if ($original === false) {
            return null;
        }

        $lado = 180;
        $miniatura = imagecreatetruecolor($lado, $lado);

        try {
            $blanco = imagecolorallocate($miniatura, 255, 255, 255);
            imagefill($miniatura, 0, 0, $blanco);

            $escala = min(
                $lado / imagesx($original),
                $lado / imagesy($original)
            );

            $ancho = max(1, (int) round(imagesx($original) * $escala));
            $alto = max(1, (int) round(imagesy($original) * $escala));

            imagecopyresampled(
                $miniatura,
                $original,
                (int) (($lado - $ancho) / 2),
                (int) (($lado - $alto) / 2),
                0,
                0,
                $ancho,
                $alto,
                imagesx($original),
                imagesy($original)
            );

            ob_start();
            $guardada = imagejpeg($miniatura, null, 75);
            $jpeg = ob_get_clean();

            return $guardada && is_string($jpeg)
                ? 'data:image/jpeg;base64,' . base64_encode($jpeg)
                : null;
        } finally {
            imagedestroy($original);
            imagedestroy($miniatura);
        }
    }
}