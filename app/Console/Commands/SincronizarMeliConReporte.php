<?php

namespace App\Console\Commands;

use App\Models\SincronizacionCorrida;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Throwable;

class SincronizarMeliConReporte extends Command
{
    protected $signature = 'meli:sincronizar-reporte';

    protected $description = 'Sincroniza Mercado Libre y envía un reporte por correo';

    private const DESTINATARIOS = [
        'sistemas@merlinrod.com',
        'ecommerce@merlinrod.com',
    ];

    public function handle(): int
    {
        $inicio = now();
        $ultimaAntes = 0;
        $codigo = self::FAILURE;
        $corrida = null;
        $error = null;

        try {

            $ultimaAntes = (int) SincronizacionCorrida::query()
                ->max('id');

            $this->info('Iniciando sincronización de Mercado Libre...');


$codigo = Artisan::call('meli:sincronizar', [
    '--programada' => true,
]);
            

            $this->output->write(Artisan::output());

            $corrida = SincronizacionCorrida::query()
                ->where('id', '>', $ultimaAntes)
                ->where(
                    'origen',
                    SincronizacionCorrida::ORIGEN_PROGRAMADA
                )
                ->latest('id')
                ->first();

        } catch (Throwable $e) {

            report($e);

            $error = 'Ocurrió una excepción durante la sincronización. Consulte los logs de Laravel.';

            $this->error($error);

        }

        try {

            $this->enviarReporte(
                $corrida,
                $inicio,
                $codigo,
                $error
            );

            $this->info('Reporte enviado correctamente.');

        } catch (Throwable $e) {

            report($e);

            $this->error('No fue posible enviar el correo.');

            return self::FAILURE;
        }

        return $codigo === 0
            && $corrida !== null
            && $error === null
            && $corrida->estado === SincronizacionCorrida::ESTADO_OK
                ? self::SUCCESS
                : self::FAILURE;
    }

    private function enviarReporte(
        ?SincronizacionCorrida $corrida,
        $inicio,
        int $codigo,
        ?string $error
    ): void {

        $precios = collect($corrida?->detalle['precios'] ?? []);

        $preciosEscritos = $precios
            ->where('resultado', 'ok')
            ->count();

        $preciosConError = $precios
            ->filter(fn (array $fila) => isset($fila['error']))
            ->count();

$estado = match (true) {
    $error !== null => 'ERROR DE SINCRONIZACIÓN',

    $corrida === null => 'SIN REGISTRO DE SINCRONIZACIÓN',

    $corrida->estado === SincronizacionCorrida::ESTADO_FALLIDA
        => 'SINCRONIZACIÓN FALLIDA',

    $codigo !== 0 => 'SINCRONIZACIÓN CON ERRORES',

    $corrida->estado === SincronizacionCorrida::ESTADO_OK
        => $corrida->simulacion
            ? 'SIMULACIÓN'
            : 'EXITOSA',

    $corrida->estado === SincronizacionCorrida::ESTADO_CON_ERRORES
        => 'SINCRONIZACIÓN CON ERRORES',

    $corrida->estado === SincronizacionCorrida::ESTADO_EN_CURSO
        => 'SINCRONIZACIÓN EN PROCESO',

    default => strtoupper($corrida->estado),
};

        $datos = [
            'corrida' => $corrida,
            'estado' => $estado,
            'inicio' => $inicio->copy()->timezone('America/Bogota'),
            'fin' => now('America/Bogota'),
            'duracion' => (int) $inicio->diffInSeconds(now()),
            'preciosEscritos' => $preciosEscritos,
            'preciosConError' => $preciosConError,
            'error' => $error,
        ];

        $asunto = sprintf(
            'Mercado Libre | %s | %s',
            $estado,
            now('America/Bogota')->format('d/m/Y h:i A')
        );

        Mail::send(
            'emails.meli.sincronizacion',
            $datos,
            function ($message) use ($asunto) {

                $message->to(self::DESTINATARIOS)
                    ->subject($asunto);

            }
        );
    }
}