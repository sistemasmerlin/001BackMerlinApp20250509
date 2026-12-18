<?php

use App\Http\Controllers\Admin\ComisionesController;
use App\Http\Controllers\Admin\FacturasController;
use App\Http\Controllers\Admin\SolicitudCreditoController;
use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;
use App\Livewire\Admin\Usuarios\Index as UsuariosIndex;
use App\Livewire\Admin\Roles\Index as RolesIndex;
use App\Livewire\Admin\Permisos\Index as PermisosIndex;
use App\Livewire\Admin\Terceros\Index as TercerosIndex;
use App\Livewire\Admin\Promociones\Index as PromocionesIndex;
use App\Livewire\Admin\Fletes\Index as FletesIndex;
use App\Livewire\Admin\InteresesCartera\Index as InteresesCarteraIndex;
use App\Livewire\Admin\Pedidos\Index as PedidosIndex;
use App\Livewire\Admin\BackOrder\Index as BackOrderIndex;
use App\Livewire\Admin\Noticias\Index as NoticiasIndex;
use App\Livewire\Admin\Pedidos\Detalle as PedidosDetalle;
use App\Livewire\Admin\MotivosVisitas\Index as MotivosVisitasIndex;
use App\Livewire\Admin\ReporteVisitas\Index as ReporteVisitasIndex;
use App\Livewire\Admin\Promociones\Detalle;
use App\Livewire\Admin\RelacionAsesores\Index as RelacionAsesoresIndex;
use App\Livewire\Admin\PresupuestosComercialCumplimiento\Index as PresupuestosComercialCumplimientoIndex;
use App\Livewire\Admin\EfectividadClientes\Index as EfectividadClientesIndex;
use App\Livewire\Admin\VentasUnidadesValorPorMes\Index as VentasUnidadesValorPorMesIndex;
use App\Livewire\Admin\PresupuestosComerciales\Index as PresupuestosComercialesIndex;
use App\Livewire\Admin\PresupuestosCartera\Index as PresupuestosCarteraIndex;
use App\Livewire\Admin\Pqrs\Responsables\Index as PqrsResponsablesIndex;
use App\Livewire\Admin\Pqrs\Catalogos\Index as PqrsCatalogosIndex;
use App\Livewire\Admin\Pqrs\Solicitudes\Index as PqrsSolicitudesIndex;
use App\Livewire\Admin\Pqrs\Solicitudes\Detalles as PqrsSolicitudesDetalles;
use App\Livewire\Admin\Pqrs\Orm\Index as PqrsOrmIndex;
use App\Livewire\Admin\Comisiones\Index as ComisionesIndex;
use App\Livewire\Admin\Pqrs\Transportadoras\Index as PqrsTransportadorasIndex;
use App\Http\Controllers\Admin\TercerosController;
use App\Http\Controllers\Admin\PromocionesController;
use App\Http\Controllers\Admin\PedidoController;
use App\Http\Controllers\Admin\PresupuestoComercialController;
use App\Http\Controllers\Admin\SolicitudCredito;
use App\Http\Controllers\Api\InteresesCarteraController;
use App\Livewire\Admin\SolicitudesCredito\Index as SolicitudesCreditoIndex;
use App\Livewire\Admin\SolicitudesCredito\Detalle  as SolicitudesCreditoIDetalle;
use App\Livewire\Admin\BancosRecaudo\Index as BancosRecaudoIndex;
use App\Livewire\Admin\Integradores\Index as IntegradoresIndex;
use App\Livewire\Admin\RecibosCaja\Index as RecibosCajaIndex;
use App\Livewire\Admin\RecibosCaja\Detalle as RecibosCajaDetalle;
use App\Livewire\Admin\MovimientosBancarios\Index as MovimientosBancariosIndex;
use App\Http\Controllers\Admin\MeliEventoController;
use App\Livewire\Admin\Meli\EventosIndex;
use App\Livewire\Admin\ImagenesProductos\Index as ImagenesProductosIndex;
use App\Http\Controllers\Admin\ProductosController;
use App\Http\Controllers\Mercadolibre\CuentaController;
use App\Http\Controllers\Mercadolibre\InventarioController;
use App\Http\Controllers\Mercadolibre\OAuthController;
use App\Http\Controllers\Mercadolibre\SincronizacionController;
use App\Livewire\Admin\ProductosEmpaques\Index as ProductosEmpaquesIndex;
use App\Livewire\Admin\Rutero\Asignaciones as RuteroAsignaciones;
use App\Livewire\Admin\Rutero\Planes as RuteroPlanes;
use App\Livewire\Admin\Meli\ConexionIndex;
use App\Livewire\Admin\Meli\InventarioIndex;
use App\Livewire\Admin\Meli\SincronizacionDetalle;
use App\Livewire\Admin\Meli\SincronizacionIndex;

Route::get('/', function () {
    return redirect()->route('login');
});

Route::get('/', function () {
    return redirect()->route('login');
    })->name('home');
    
Route::view('dashboard', 'dashboard')
    ->middleware(['auth', 'verified'])
    ->name('dashboard');

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', 'settings/profile');

    Volt::route('settings/profile', 'settings.profile')->name('settings.profile');
    Volt::route('settings/password', 'settings.password')->name('settings.password');
    Volt::route('settings/appearance', 'settings.appearance')->name('settings.appearance');
});


Route::middleware(['auth'])->prefix('admin/solicitudes-credito')->group(function () {
    Route::get('', SolicitudesCreditoIndex::class)->name('admin.solicitudes-credito.index');
    Route::get('/{solicitud}/pdf/solicitud', [SolicitudCreditoController::class, 'pdfSolicitud'])->name('admin.solicitudes-credito.pdf.solicitud');
    Route::get('/{solicitud}/pdf/tratamiento-datos', [SolicitudCreditoController::class, 'pdfTratamientoDatos'])->name('admin.solicitudes-credito.pdf.tratamiento');
    Route::post('/{solicitud}/firmar/solicitud', [SolicitudCreditoController::class, 'enviarSolicitudAFirma'])->name('admin.solicitudes-credito.firmar.solicitud');
    Route::get('/{solicitud}/pdf/unificado/ver', [SolicitudCreditoController::class, 'verPdfUnificado'])->name('admin.solicitudes-credito.pdf.unificado.ver');
    Route::get('/{solicitud}/pdf/unificado/descargar', [SolicitudCreditoController::class, 'descargarPdfUnificado'])->name('admin.solicitudes-credito.pdf.unificado.descargar');    
    Route::get('/{solicitud}', SolicitudesCreditoIDetalle::class)->name('admin.solicitudes-credito.show');
});

Route::middleware(['auth'])->prefix('admin/pqrs')->group(function () {
    Route::get('/responsables', PqrsResponsablesIndex::class)->name('pqrs.responsables');
    Route::get('/catalogos', PqrsCatalogosIndex::class)->name('pqrs.catalogos');
    Route::get('/orm', PqrsOrmIndex::class)->name('pqrs.orm');
    Route::get('/transportadoras', PqrsTransportadorasIndex::class)->name('pqrs.transportadoras');
    Route::get('', PqrsSolicitudesIndex::class)->name('pqrs.inicio');
    Route::get('/detalle/{pqrs}', PqrsSolicitudesDetalles::class)->name('pqrs.detalle');

});

Route::middleware(['auth'])->prefix('admin')->group(function () {
    Route::get('/usuarios', UsuariosIndex::class)->middleware('can:Usuarios')->name('usuarios.index');
    Route::get('/roles', RolesIndex::class)->name('roles.index');
    Route::get('/permisos', PermisosIndex::class)->name('permisos.index');
    Route::get('/presupuesto', PresupuestosComercialesIndex::class)->name('presupuesto.index');
    
    Route::get('/efectividad-clientes', EfectividadClientesIndex::class)->name('efectividad.clientes');

    Route::get('/terceros', TercerosIndex::class)->name('terceros.index');
    Route::get('/terceros/consultar', [TercerosController::class, 'index']);
    Route::get('/terceros/todos', [TercerosController::class, 'index']);

    Route::get('/promociones', PromocionesIndex::class)->name('promociones.index');

    Route::get('/promociones/{promocion}/detalle', Detalle::class)->name('admin.promociones.detalle');

    Route::get('/pedidos', PedidosIndex::class)->name('pedidos.index');
    Route::get('/presupuesto-cartera', PresupuestosCarteraIndex::class)->name('presupuesto.cartera.index');

    

    Route::get('/motivosVisita', MotivosVisitasIndex::class)->name('motivosVisita.index');

    Route::get('/reporte/visitas', ReporteVisitasIndex::class)->name('reporte/visitas.index');

    Route::get('/backOrder', BackOrderIndex::class)->name('backOrder.index');

    Route::get('/noticias', NoticiasIndex::class)->name('noticias.index');

    Route::get('/pedidos/{pedido}/detalle', PedidosDetalle::class)->name('admin.pedidos.detalle');

    Route::get('/intereses/cartera', InteresesCarteraIndex::class)->name('intereses.cartera.index');

    Route::get('/fletes', FletesIndex::class)->name('fletes.index');

    Route::get('/comisiones', ComisionesIndex::class)->name('comisiones.index');

    Route::get('/relacion/asesores', RelacionAsesoresIndex::class)->name('relacion.asesores.index');

    Route::get('/presupuestos-comerciales/cumplimiento', PresupuestosComercialCumplimientoIndex::class)
        ->name('presupuestos.comercial.cumplimiento');

    Route::get('/presupuestos-comerciales/ventas/unidades', VentasUnidadesValorPorMesIndex::class)->name('presupuestos.ventas.unidades');
        
    Route::get('/enviar-envio/{id}', [PedidoController::class, 'enviarPedido'])->name('pedidos.enviar');

    Route::get('/cartera/intereses/calcular', [InteresesCarteraController::class, 'calcularInteresesDiarios'])->name('cartera.intereses.calcular');

    Route::get('/presupuestos-comerciales/plantilla',[PresupuestoComercialController::class, 'plantilla'])->name('presupuestos.plantilla');
    
    Route::get('/presupuestos-comerciales/plantilla',[PresupuestoComercialController::class, 'plantilla'])->name('presupuestos.plantilla');

    Route::get('/facturas/descargar/{prefijo}/{consecutivo}', [FacturasController::class, 'descargar'])->name('facturas.descargar');


   // Route::get('/presupuestos-comerciales/cumplimiento',[PresupuestoComercialController::class, 'cumplimiento'])->name('presupuestos.cumplimiento');
});


Route::middleware('auth:sanctum')->get('/comisiones/ventas',[ComisionesController::class, 'indexVentas'])->name('admin.comisiones.ventas');

Route::middleware('auth:sanctum')->get('/comisiones/cartera',[ComisionesController::class, 'indexCartera'])->name('admin.comisiones.cartera');

Route::middleware('auth:sanctum')->get(
    '/indicadores/clientes/impactados/{asesor}/{periodo}',
    [ComisionesController::class, 'clientesImpactados']
);

Route::middleware(['auth'])->group(function () {
    Route::get('/admin/bancos-recaudo', BancosRecaudoIndex::class)
        ->name('admin.bancos-recaudo.index');

    Route::get('/admin/integradores', IntegradoresIndex::class)
    ->name('integradores.index');
});


Route::middleware([
    'auth',
])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/recibos-caja', RecibosCajaIndex::class)
        ->name('recibos-caja.index');
    Route::get('/recibos-caja/{recibo}', RecibosCajaDetalle::class)
        ->name('recibos-caja.show');
});



Route::middleware('auth')
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get(
            '/movimientos-bancarios',
            MovimientosBancariosIndex::class
        )->name('movimientos-bancarios.index');

        Route::get('/imagenes-productos', ImagenesProductosIndex::class)
        ->middleware('can:Administrar imagenes productos')
        ->name('imagenes-productos.index');
    });


    Route::middleware(['auth', 'can:Administrar pedidos meli'])->group(function () {
        Route::get('/admin/meli/eventos', EventosIndex::class)
            ->name('admin.meli.eventos');
    });

    Route::get('/meli/callback', [MeliEventoController::class, 'callback'])
        ->name('meli.callback');

    Route::post('/meli/webhook', [MeliEventoController::class, 'webhook'])
        ->name('meli.webhook');


        Route::middleware('auth')->group(function () {
    Route::get(
        '/admin/listas-precios',
        [ProductosController::class, 'listasPrecios']
    )->name('admin.listas-precios.index');

    Route::post(
        '/admin/listas-precios/exportar',
        [ProductosController::class, 'exportarListaPrecios']
    )->name('admin.listas-precios.exportar');
});

Route::get(
    '/admin/listas-precios/descargar/{id}',
    [ProductosController::class, 'descargarListaPrecios']
)
    ->whereNumber('id')
    ->name('admin.listas-precios.descargar');

Route::get('/fletes/unidades-por-empaque', ProductosEmpaquesIndex::class)
    ->middleware([
        'auth',
        'can:Logistica',
        'can:Administrar fletes',
    ])
    ->name('fletes.empaques.index');

    Route::get('/admin/rutero/asignaciones', RuteroAsignaciones::class)
    ->middleware(['auth', 'can:Administrar reporte visitas'])
    ->name('rutero.asignaciones');

    Route::get('/admin/rutero/planes', RuteroPlanes::class)
    ->middleware('auth')
    ->name('rutero.planes');

/*
    |--------------------------------------------------------------------------
| Mercado Libre
|--------------------------------------------------------------------------
| Autorización OAuth de la cuenta de Mercado Libre.
|
| 'callback' queda detrás de 'auth' a propósito. MELI solo devuelve el navegador
| del operador —que ya venía logueado en Merlin—, así que la sesión sigue viva y
| exigirla evita que un tercero canjee un code contra nuestra instalación.
|
| La ruta debe quedar en /meli/callback exactamente: es lo registrado en el
| DevCenter y MELI compara carácter por carácter.
|
| 'callback' tampoco lleva 'can': lo invoca el redirect de MELI, y exigir un
| permiso ahí rompería el canje del code a mitad del flujo.
*/
Route::middleware('auth')->prefix('meli')->name('meli.')->group(function () {
  
Route::get('/', ConexionIndex::class)
    ->middleware('can:meli.ver')
    ->name('index');

    Route::get('conectar', [OAuthController::class, 'conectar'])
        ->middleware('can:meli.conectar')
        ->name('conectar');

    Route::get('callback', [OAuthController::class, 'callback'])->name('callback');

    // cambio --- 14/10/2026: pantalla operativa de la sincronización: estado, próxima corrida,
    // qué escribe hoy y la lista de corridas con su detalle. Se ve con el mismo permiso que
    // el inventario: quien consulta el inventario necesita saber si la sincronización corre.
Route::get('sincronizacion', SincronizacionIndex::class)
    ->middleware('can:inventario.ver')
    ->name('sincronizacion.index');

    // Corrida manual desde el panel, para cuando no se puede esperar a la programada.
    // Es la misma corrida; el permiso va aparte de inventario.ver porque dispara unas
    // 50 llamadas a MELI.
    // cambio --- 14/10/2026: antes POST inventario/sincronizar; el botón pasó de Inventario a
    // Sincronización. Mismo permiso.
    Route::post('sincronizacion', [SincronizacionController::class, 'ejecutar'])
        ->middleware('can:inventario.sincronizar')
        ->name('sincronizacion.ejecutar');

    // cambio --- 14/10/2026: detalle de una corrida, la foto completa de lo que comparó.
Route::get('sincronizacion/{corrida}', SincronizacionDetalle::class)
    ->whereNumber('corrida')
    ->middleware('can:inventario.ver')
    ->name('sincronizacion.show');

    // El inventario es solo de consulta: los datos llegan del API del ERP y la corrida
    // programada (8 am; cambio --- 01/10/2026, antes 6 am) los impone en Mercado Libre. Editarlos aquí solo crearía conflictos.
Route::get('inventario', InventarioIndex::class)
    ->middleware('can:inventario.ver')
    ->name('inventario.index');

    // cambio --- 14/10/2026: Pendientes reemplaza a Diferencias y a Sin emparejar: lo que
    // sigue sin cuadrar y por qué. Las dos rutas viejas redirigen para no romper enlaces.
    Route::get('inventario/pendientes', [InventarioController::class, 'pendientes'])
        ->middleware('can:inventario.ver')
        ->name('inventario.pendientes');

    Route::get('inventario/diferencias', fn (Request $request) => redirect()->route('meli.inventario.pendientes', $request->query()))
        ->middleware('can:inventario.ver')
        ->name('inventario.diferencias');

    Route::get('inventario/sin-emparejar', fn () => redirect()->route('meli.inventario.pendientes', ['motivo' => 'sin_publicacion']))
        ->middleware('can:inventario.ver')
        ->name('inventario.sin-emparejar');

    // cambio --- 14/10/2026: ficha de una referencia, todo de ella en un solo lugar.
    Route::get('inventario/referencia/{referencia}', [InventarioController::class, 'ficha'])
        ->middleware('can:inventario.ver')
        ->name('inventario.ficha');

    // Historial de lo que se escribió en Mercado Libre (qué había
    // y qué quedó). También cuelga de "Reportes" en el menú.
    // cambio --- 14/10/2026: ahora con filtro de fechas; absorbió "Sincronizaciones por fecha".
    Route::get('inventario/historial', [InventarioController::class, 'historial'])
        ->middleware('can:inventario.ver')
        ->name('inventario.historial');

    // cambio --- 14/10/2026: "Sincronizaciones por fecha" se unió al historial el mismo día
    // en que se creó. La ruta queda como redirección, con el filtro de fechas, para no
    // romper un enlace guardado.
    Route::get('inventario/sincronizadas', fn (Request $request) => redirect()->route('meli.inventario.historial', $request->query()))
        ->middleware('can:inventario.ver')
        ->name('inventario.sincronizadas');
});

Route::get('/admin/rutero/seguimiento', \App\Livewire\Admin\Rutero\Seguimiento::class)
    ->middleware('auth')
    ->name('rutero.seguimiento');

Route::get(
    '/admin/fletes-empaques',
    \App\Livewire\Admin\FletesEmpaques\Index::class
)->middleware([
    'auth',
    'can:Logistica',
    'can:Administrar fletes',
])->name('admin.fletes-empaques.index');

Route::get(
    '/admin/listas-precios/pdf-marca',
    [
        \App\Http\Controllers\Admin\ListaPreciosPdfController::class,
        'descargar',
    ]
)
    ->middleware('auth')
    ->name('admin.listas-precios.pdf-marca');
    
require __DIR__ . '/auth.php';
