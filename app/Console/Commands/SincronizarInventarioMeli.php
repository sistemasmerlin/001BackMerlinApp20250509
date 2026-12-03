<?php

namespace App\Console\Commands;

use App\Models\SincronizacionCorrida;
use App\Services\Inventario\PrecioMeli;
use App\Services\Inventario\SincronizadorDiario;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Throwable;

// La corrida diaria de stock. Es el comando que ejecuta la tarea
// programada (cambio --- 01/10/2026: pasó de las 6 am a las 8 am; la hora vive en
// config('services.mercadolibre.sincronizacion')).
//
// Ya no simula por defecto ni existe --aplicar. Escribe o no
// según SincronizadorDiario::ESCRIBIR_EN_MELI, la única llave; --simular fuerza una
// corrida de solo lectura para ver qué haría aunque la bandera esté en true.
//
// cambio --- 13/10/2026: esa llave es la del stock. La corrida también compara el precio
// y lo reporta; su escritura tiene llave propia (ESCRIBIR_PRECIO_EN_MELI).
// cambio --- 14/10/2026: con esa llave en true el precio también se escribe; --simular
// baja las dos a lectura.
class SincronizarInventarioMeli extends Command
{
    protected $signature = 'meli:sincronizar
                            {--simular : Solo muestra qué haría, aunque ESCRIBIR_EN_MELI esté en true}
                            {--sin-catalogo : No refresca el catálogo local antes de comparar}
                            {--limite= : Procesa solo las primeras N referencias del ERP, para probar}
                            {--programada : Marca la corrida como lanzada por la tarea automática}
                            {--usuario= : ID del usuario que la lanzó desde el panel}';

    protected $description = 'Sincroniza el stock del ERP hacia Mercado Libre';

    public function handle(SincronizadorDiario $sincronizador): int
    {
        // La bandera decide; --simular solo puede bajar a lectura.
        $simular = (bool) $this->option('simular');
        $aplicar = SincronizadorDiario::ESCRIBIR_EN_MELI && ! $simular;

        if (! SincronizadorDiario::ESCRIBIR_EN_MELI) {
            $this->line('Modo SOLO LECTURA (ESCRIBIR_EN_MELI = false en SincronizadorDiario).');
            $this->newLine();
        }

        // El cruce se hace contra el catálogo local, así que primero hay que ponerlo al
        // día: si no, se compararía contra la foto de ayer y se escribirían diferencias
        // que ya no existen.
        //
        // PASO 2 · Mercado Libre: en el tiempo se ejecuta ANTES que el PASO 1 (Merlin Admin).
        // Refresca meli_publicaciones para no comparar contra la foto de ayer.
        if (! $this->option('sin-catalogo')) {
            $this->line('Refrescando el catálogo de Mercado Libre…');

            if ($this->call('meli:catalogo') !== self::SUCCESS) {
                $this->error('No se pudo refrescar el catálogo. La corrida se detiene.');

                return self::FAILURE;
            }

            $this->newLine();
        }

        $this->line($aplicar
            ? 'Sincronizando: se ESCRIBIRÁ en Mercado Libre.'
            : 'Simulación: no se escribe nada en Mercado Libre.');

        $barra = null;
//PUNTO 2, DESCARGAMOS EL CATALOGO COMPLETA A LA TABLA SINCRONIZACION_CORRIDA
        try {
            $corrida = $sincronizador->ejecutar(
                simular: $simular,
                origen: $this->option('programada')
                    ? SincronizacionCorrida::ORIGEN_PROGRAMADA
                    : SincronizacionCorrida::ORIGEN_MANUAL,
                // La corrida lanzada desde el botón del inventario
                // queda a nombre de quien la pidió. El campo ya existía y el sincronizador
                // lo recibía, pero el comando nunca lo pasaba.
                usuarioId: $this->option('usuario') !== null ? (int) $this->option('usuario') : null,
                limite: $this->option('limite') !== null ? (int) $this->option('limite') : null,
                avance: function (int $hechas, int $total) use (&$barra) {
                    if ($barra === null) {
                        $barra = $this->output->createProgressBar($total);
                        $barra->start();
                    }

                    $barra->advance();
                },
            );
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $barra?->finish();
        $this->newLine(2);

        if ($corrida->estado === SincronizacionCorrida::ESTADO_FALLIDA) {
            $this->error('La corrida falló: '.$corrida->mensaje);

            return self::FAILURE;
        }

        $this->mostrarResumen($corrida);
        $this->mostrarCambios($corrida, $aplicar);

        // cambio --- 14/10/2026: un precio rechazado por MELI también es un error de la
        // corrida; el botón del panel lee este código para avisar.
        $preciosConError = collect($corrida->detalle['precios'] ?? [])->filter(fn (array $f) => isset($f['error']))->count();

        return $corrida->bolsillos_con_error > 0 || $preciosConError > 0 ? self::FAILURE : self::SUCCESS;
    }

    private function mostrarResumen(SincronizacionCorrida $corrida): void
    {
        // Una referencia cuyas diferencias quedaron todas omitidas se
        // cuenta en referencias_sin_cambio (no hubo nada que escribir), pero no "coincidía".
        // Se separa aquí para que el resumen no diga que coincidía algo que difiere.
        $omitidos = collect($corrida->detalle['omitidos'] ?? []);
        $conEscritura = collect($corrida->detalle['cambios'] ?? [])->pluck('referencia')->unique();
        $soloOmitidas = $omitidos->pluck('referencia')->unique()->diff($conEscritura)->count();

        $this->info('Corrida #'.$corrida->id.' · '.$corrida->etiqueta());
        $this->table(['Concepto', 'Cantidad'], [
            ['Productos que mandó el ERP', $corrida->productos_erp],
            ['Sin publicación en MELI (se ignoran)', $corrida->referencias_sin_publicacion],
            ['Publicadas solo en Full o dadas de baja', $corrida->referencias_solo_excluidas],
            ['Ya coincidían', $corrida->referencias_sin_cambio - $soloOmitidas],
            ['Con diferencia', $corrida->referencias_con_cambio],
            ['Con diferencia que no se escribe (solo omitidos)', $soloOmitidas],
            [$corrida->simulacion ? 'Bolsillos que se escribirían' : 'Bolsillos escritos',
                $corrida->simulacion
                    ? collect($corrida->detalle['cambios'] ?? [])->count()
                    : $corrida->bolsillos_escritos],
            ['Bolsillos omitidos · pausada por el vendedor', $omitidos->where('motivo', SincronizadorDiario::OMITIDO_PAUSADA)->count()],
            ['Bolsillos con error', $corrida->bolsillos_con_error],
            ['Publicaciones en MELI que el ERP no manda', $corrida->publicaciones_sin_referencia_erp],
        ]);

        $this->mostrarPrecios($corrida);
    }

    /**
     * Resumen de la comparación de precio. Va en su propia tabla: el stock se cuenta por
     * bolsillo y el precio por publicación, y mezclados en una sola lista no se sabría
     * qué unidad es cada número.
     *
     * cambio --- 13/10/2026: la corrida ahora compara precios. Sin esto, quien la lanza
     * por consola no se enteraría de que hay precios distintos hasta abrir el reporte.
     */
    private function mostrarPrecios(SincronizacionCorrida $corrida): void
    {
        $this->newLine();

        if (PrecioMeli::MARCAS_CON_PRECIO === []) {
            $this->line('Precio: no se comparó. PrecioMeli::MARCAS_CON_PRECIO está vacía.');

            return;
        }

        $omitidos = collect($corrida->detalle['precios_omitidos'] ?? []);
        $precios = collect($corrida->detalle['precios'] ?? []);

        // cambio --- 14/10/2026: el título y las filas dicen si el precio se escribió. Misma
        // regla que el sincronizador: la llave decide y --simular solo baja a lectura.
        $aplicarPrecio = SincronizadorDiario::ESCRIBIR_PRECIO_EN_MELI && ! $this->option('simular');

        $this->info($aplicarPrecio
            ? 'Precio · se ESCRIBE en Mercado Libre (ESCRIBIR_PRECIO_EN_MELI = true)'
            : 'Precio · solo reporte, no se escribe en Mercado Libre');
        $this->table(['Concepto', 'Publicaciones'], [
            ['Marcas con precio', implode(', ', PrecioMeli::MARCAS_CON_PRECIO)],
            ['Con precio distinto al calculado', $precios->count()],
            ['Precios escritos', $precios->where('resultado', 'ok')->count()],
            ['Precios con error', $precios->filter(fn (array $f) => isset($f['error']))->count()],
            ['Omitidas · pausada por el vendedor', $omitidos->where('motivo', SincronizadorDiario::OMITIDO_PAUSADA)->count()],
            ['Omitidas · ERP en 0 unidades', $omitidos->where('motivo', SincronizadorDiario::OMITIDO_ERP_EN_CERO)->count()],
            ['Omitidas · ERP con precio $0', $omitidos->where('motivo', SincronizadorDiario::OMITIDO_PRECIO_EN_CERO)->count()],
        ]);
    }

    private function mostrarCambios(SincronizacionCorrida $corrida, bool $aplicar): void
    {
        $cambios = collect($corrida->detalle['cambios'] ?? []);

        if ($cambios->isEmpty()) {
            $this->info('No hay diferencias: Mercado Libre ya refleja el inventario del ERP.');

            return;
        }

        $this->newLine();
        $this->line($aplicar ? 'Escrituras realizadas:' : 'Escrituras que se harían (primeras 20):');

        $this->table(
            ['Referencia', 'Bolsillo', 'Se escribe en', 'Actual', 'Nueva', $aplicar ? 'Resultado' : ''],
            $cambios->take(20)->map(fn (array $c) => [
                $c['referencia'],
                Str::limit($c['user_product_id'], 16),
                $c['item_id'],
                $c['actual'],
                $c['nueva'],
                $aplicar ? ($c['error'] ?? 'ok') : '',
            ])->all()
        );

        if ($cambios->count() > 20) {
            $this->line('… y '.($cambios->count() - 20).' más. El detalle completo queda en la corrida #'.$corrida->id.'.');
        }

        if (! $aplicar) {
            $this->newLine();
            // Sin --aplicar, la salida depende de por qué no escribió.
            $this->info(SincronizadorDiario::ESCRIBIR_EN_MELI
                ? 'SIMULACIÓN (--simular): no se escribió nada. Sin --simular, esta corrida escribiría.'
                : 'SOLO LECTURA: no se escribió nada. Para escribir, ESCRIBIR_EN_MELI = true en SincronizadorDiario.');
        }
    }
}
