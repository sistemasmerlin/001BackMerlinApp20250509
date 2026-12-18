<?php

use App\Http\Controllers\Api\SolicitudCreditoController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\TercerosController;
use App\Http\Controllers\Api\ProductosController;
use App\Http\Controllers\Api\PromocionesController;
use App\Http\Controllers\Api\FleteController;
use App\Http\Controllers\Api\PedidoController;
use App\Http\Controllers\Api\FacturasController;
use App\Http\Controllers\Api\CarteraController;
use App\Http\Controllers\Api\NoticiasController;
use App\Http\Controllers\Api\BackorderController;
use App\Http\Controllers\Api\MotivosVisitaController;
use App\Http\Controllers\Api\ComercialController;
use App\Http\Controllers\Api\PQRSController;
use App\Http\Controllers\Api\IntegracionesController;
use App\Http\Controllers\Api\RecaudoController;
use Illuminate\Http\Request;
use App\Http\Controllers\Api\SolicitudCreditoDocumentoController;
use App\Http\Controllers\Api\ListaPreciosController;
use App\Http\Controllers\Api\ProductosEmpaquesController;
use App\Http\Controllers\Api\CalendarioRuteroController;
use App\Http\Controllers\Api\PlanRuteroController;
use App\Http\Controllers\Api\ListaPreciosPdfController;

Route::post('/login', [AuthController::class, 'login']);

Route::middleware('auth:sanctum')->get('/perfil', function (\Illuminate\Http\Request $request) {
    return $request->user();
});

Route::middleware('auth:sanctum')->get('/terceros/{id}', [TercerosController::class, 'index']);

Route::middleware('auth:sanctum')->get('/terceros/consulta/{codigo_asesor}/{nit}', [TercerosController::class, 'consultarTercero']);

Route::middleware('auth:sanctum')->get('/productos', [ProductosController::class, 'index']);

Route::middleware('auth:sanctum')->get('/promociones', [PromocionesController::class, 'index']);

Route::middleware('auth:sanctum')->get('/fletes', [FleteController::class, 'index']);

Route::middleware('auth:sanctum')->post('/pedidos/guardar', [PedidoController::class, 'guardar']);

Route::middleware('auth:sanctum')->post('/pedidos/guardar/especial', [PedidoController::class, 'guardarPedidoEspecial']);

Route::middleware('auth:sanctum')->get('/backorders/{codigo_asesor}', [BackorderController::class, 'index']);

Route::middleware('auth:sanctum')->post('/backorders/crear/pedido', [BackorderController::class, 'crearPedido']);

Route::middleware('auth:sanctum')->patch('/backorders/{backorder}/eliminar',[BackorderController::class, 'eliminar']);

Route::middleware('auth:sanctum')->get('/pedidos/error/{codigo_asesor}', [PedidoController::class, 'pedidosConError']);

Route::middleware('auth:sanctum')->get('/pedidos/erp/{codigo_asesor}', [PedidoController::class, 'pedidosErp']);

Route::middleware('auth:sanctum')->get('/pedidos/especiales/{codigo_asesor}', [PedidoController::class, 'pedidosEspeciales']);

Route::middleware('auth:sanctum')->get('/pedidos/especial/detalle/{id_pedido}', [PedidoController::class, 'detallePedidoEspecial']);

Route::middleware('auth:sanctum')->get('/pedidos/erp/detalle/{prefijo}/{consecutivo}', [PedidoController::class, 'detallePedidoErp']);

Route::middleware('auth:sanctum')->get('/facturas/erp/asesor/{codigo_asesor}', [FacturasController::class, 'cargarFacturasAsesor']);

Route::middleware('auth:sanctum')->get('/facturas/erp/cliente/{nit}', [FacturasController::class, 'cargarFacturasCliente']);

Route::middleware('auth:sanctum')->get('/facturas/consultar/{prefijo}/{consecutivo}', [FacturasController::class, 'consultarFactura']);

Route::middleware('auth:sanctum')->get('/facturas/consultar/erp/fecha/cliente/{codico_asesor}/{nit}/{desde}/{hasta}', [FacturasController::class, 'cargarFacturasFechaCliente']);

Route::middleware('auth:sanctum')->get('/cartera/cliente/{nit}', [CarteraController::class, 'cargarFacturasCliente']);

Route::middleware('auth:sanctum')->get('/noticias', [NoticiasController::class, 'index']);

Route::middleware('auth:sanctum')->get('/motivos/visita', [MotivosVisitaController::class, 'index']);

Route::middleware('auth:sanctum')->post('/motivos/visita/guardar', [MotivosVisitaController::class, 'store']);

//Indicadores

Route::middleware('auth:sanctum')->get(
    '/indicadores/clientes/impactados/{asesor}/{periodo}',
    [ComercialController::class, 'clientesImpactados']
);

Route::middleware('auth:sanctum')->get(
    '/indicadores/clientes/facturacion/{asesor}/{periodo}',
    [ComercialController::class, 'efectividadVentas']
);

Route::middleware('auth:sanctum')->get(
    '/indicadores/clientes/cartera/{asesor}/{periodo}/{categoria_asesor}',
    [CarteraController::class, 'recuadoPresupuesto']
);



Route::middleware('auth:sanctum')->get('/pqrs/consulta-productos/{query}', [PQRSController::class, 'consultaProductos']);
Route::middleware('auth:sanctum')->get('/pqrs/consulta-factura/{query}', [PQRSController::class, 'consultaFactura']);
Route::middleware('auth:sanctum')->get('/pqrs/consulta-causales', [PQRSController::class, 'causalesAsesores']);
Route::middleware('auth:sanctum')->post('/pqrs/guardar', [PQRSController::class, 'store']);
Route::middleware('auth:sanctum')->post('/pqrs/departamentos', [PQRSController::class, 'departamentos']);
Route::middleware('auth:sanctum')->post('/pqrs/ciudades', [PQRSController::class, 'ciudadesPorDepartamento']);
Route::middleware('auth:sanctum')->get('/pqrs/mis-pqrs', [PQRSController::class, 'index']);
Route::middleware('auth:sanctum')->get('/pqrs/detalle/{id}', [PQRSController::class, 'show']);

Route::middleware(['auth:sanctum', 'role:Integrador|web'])->get('/productos-tienda', [IntegracionesController::class, 'index']);
Route::middleware(['auth:sanctum', 'role:Integrador|web'])->post('/pedidos/integracion/guardar', [IntegracionesController::class, 'guardarPedido']);
Route::middleware(['auth:sanctum', 'role:Integrador|web'])->post('/pedidos/integracion/guardar/integrador', [IntegracionesController::class, 'guardarPedidoIntegrador']);
Route::middleware(['auth:sanctum', 'role:Integrador'])->post('/flete/calcular', [IntegracionesController::class, 'calcularFlete']);

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/solicitudes-credito', [SolicitudCreditoController::class, 'store']);
    Route::get('/solicitudes-credito/enviadas', [SolicitudCreditoController::class, 'enviadas']);
    Route::get('/solicitudes-credito/{solicitud}/pdf-unificado', [SolicitudCreditoController::class, 'verPdfUnificadoApi']);
    Route::get('/solicitudes-credito/{solicitud}/documentos', [SolicitudCreditoDocumentoController::class, 'index']);
    Route::post('/solicitudes-credito/documentos/subir', [SolicitudCreditoDocumentoController::class, 'store']);
    Route::delete('/solicitudes-credito/documentos/{documento}', [SolicitudCreditoDocumentoController::class, 'destroy']);
    Route::put('/solicitudes-credito/{solicitud}/numero-cotizacion', [SolicitudCreditoController::class, 'actualizarNumeroCotizacion']);
});

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/recaudo-cliente', [RecaudoController::class, 'consultar']);
    Route::get('/bancos-recaudo', [RecaudoController::class, 'bancos']);
});
    
Route::middleware('auth:sanctum')->get(
    '/listas-precios/descargar',
    [ListaPreciosController::class, 'descargar']
);

Route::middleware('auth:sanctum')->get('/productos/tienda', [IntegracionesController::class, 'sincronizarConTienda']);

Route::middleware('auth:sanctum')->group(function () {
    /*
    |--------------------------------------------------------------------------
    | Recaudos
    |--------------------------------------------------------------------------
    */

    Route::get('/bancos-recaudo', [
        RecaudoController::class,
        'bancos',
    ]);

    Route::post('/recaudos', [
        RecaudoController::class,
        'store',
    ]);

    Route::get('/recaudos/{recibo}', [
        RecaudoController::class,
        'show',
    ]);

    /*
     * Conserva aquí la ruta que ya tienes para consultar
     * la cartera del cliente.
     */
    Route::post('/recaudo-cliente', [
        RecaudoController::class,
        'consultar',
    ]);

Route::middleware('auth:sanctum')
    ->get('/productos-empaques', [ProductosEmpaquesController::class, 'index'])
    ->name('api.productos-empaques.index');
});

Route::get('/rutero/calendario/{mes}', CalendarioRuteroController::class)
    ->where('mes', '[1-9][0-9]{3}-(0[1-9]|1[0-2])')
    ->middleware('auth:sanctum');

Route::middleware('auth:sanctum')->prefix('rutero')->group(function () {
    $formatoMes = '[1-9][0-9]{3}-(0[1-9]|1[0-2])';
    $formatoFecha = $formatoMes . '-(0[1-9]|[12][0-9]|3[01])';

    Route::get('/calendario/{mes}', CalendarioRuteroController::class)
        ->where('mes', $formatoMes);

    Route::get('/planes/{mes}', [PlanRuteroController::class, 'consultar'])
        ->where('mes', $formatoMes);

    Route::put('/planes/{mes}', [PlanRuteroController::class, 'crear'])
        ->where('mes', $formatoMes);

    Route::get('/dias/{fecha}', [PlanRuteroController::class, 'consultarDia'])
        ->where('fecha', $formatoFecha);

    Route::put('/dias/{fecha}', [PlanRuteroController::class, 'guardarDia'])
        ->where('fecha', $formatoFecha);

    Route::get('/planes/{mes}/gastos', [PlanRuteroController::class, 'consultarGastos'])
        ->where('mes', $formatoMes);

    Route::put('/planes/{mes}/gastos/{lunes}', [PlanRuteroController::class, 'guardarGastosSemana'])
        ->where(['mes' => $formatoMes, 'lunes' => $formatoFecha]);

    Route::get('/planes/{mes}/pdf', [PlanRuteroController::class, 'descargarPdf'])
        ->where('mes', $formatoMes);

    Route::post('/planes/{mes}/enviar-revision', [PlanRuteroController::class, 'enviarRevision'])
        ->where('mes', $formatoMes);


        Route::middleware('auth:sanctum')->group(function () {
    Route::get('/listas-precios-pdf', [
        ListasPreciosPdfController::class, 'index',
    ]);
    Route::get('/listas-precios-pdf/{id}/descargar', [
        ListasPreciosPdfController::class, 'descargar',
    ])->where('id', '[a-f0-9]{64}');
});

});
