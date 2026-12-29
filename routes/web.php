<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Cache;

use App\Http\Controllers\auditoriaController;
use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\ResetPasswordController;
use App\Http\Controllers\ClienteController;
use App\Http\Controllers\PedidoComprasController;
use App\Http\Controllers\stock_ventas_sucursales_Controller;
use App\Http\Controllers\StockController;
use App\Http\Controllers\OtController;
use App\Http\Controllers\ProcesadorImagenController;
use App\Http\Controllers\RedistribucionSugeridaController;
use App\Http\Controllers\RemisionesController;
use App\Http\Controllers\SeguimientoPedidoController;
use App\Http\Controllers\PedidoAdministracionController;
use App\Http\Controllers\SeguimientoPedidoProduccionController;
use App\Http\Controllers\SeguimientoPedidoIngresoTerminacionController;
use App\Http\Controllers\PedidosController;
use App\Http\Controllers\MaestroCodigoController;
use App\Http\Controllers\VentaController;
use App\Http\Controllers\VentaMayoristaController;
use App\Http\Controllers\MayoristaMatrizController;
use App\Http\Controllers\MayoristaAuditoriaController;
use App\Http\Controllers\InviernoTrazabilidadController;
use App\Http\Controllers\InviernoDisponibilidadController;
use App\Http\Controllers\MariaPirelliController;
use App\Http\Controllers\MariaPirelliStockController;


/*
|--------------------------------------------------------------------------
| HOME / AUTH
|--------------------------------------------------------------------------
*/

Route::get('/', function () {
    return view('auth.login');
});

Route::get('/home', [
    App\Http\Controllers\HomeController::class,
    'index'
])->name('home');

Auth::routes();

// Seguimiento documental: devolución de invierno a Central y salidas a locales.
Route::middleware(['auth', 'permission:ot index'])->prefix('prendas-invierno')->name('invierno.')->group(function () {
    Route::get('/', [InviernoTrazabilidadController::class, 'index'])->name('index');
    Route::get('/disponibilidad', [InviernoDisponibilidadController::class, 'index'])->name('disponibilidad');
    Route::get('/disponibilidad/datos', [InviernoDisponibilidadController::class, 'datos'])->name('disponibilidad.datos');
    Route::get('/disponibilidad/grupo', [InviernoDisponibilidadController::class, 'detalle'])->name('disponibilidad.detalle');
    Route::get('/disponibilidad/excel', [InviernoDisponibilidadController::class, 'exportar'])->name('disponibilidad.exportar');
    Route::get('/disponibilidad/codigos-sin-imagen/excel', [InviernoDisponibilidadController::class, 'exportarCodigosSinImagen'])
        ->name('disponibilidad.codigos-sin-imagen.exportar');
    Route::get('/articulos', [InviernoDisponibilidadController::class, 'articulos'])->name('articulos');
    Route::get('/articulos/excel', [InviernoDisponibilidadController::class, 'exportarArticulos'])->name('articulos.exportar');
    Route::get('/imagenes/importar', [\App\Http\Controllers\InviernoImagenController::class, 'index'])->middleware('permission:ot importar')->name('imagenes.index');
    Route::post('/imagenes/importar', [\App\Http\Controllers\InviernoImagenController::class, 'importar'])->middleware('permission:ot importar')->name('imagenes.importar');
    Route::get('/imagenes/{codigo}/foto', [\App\Http\Controllers\InviernoImagenController::class, 'foto'])->name('imagenes.foto');
    Route::get('/plantilla', [InviernoTrazabilidadController::class, 'plantilla'])->name('plantilla');
    Route::get('/exportar', [InviernoTrazabilidadController::class, 'exportar'])->name('exportar');
    Route::post('/importar', [InviernoTrazabilidadController::class, 'importar'])->middleware('permission:ot importar')->name('importar');
    Route::post('/', [InviernoTrazabilidadController::class, 'registrar'])->middleware('permission:ot importar')->name('registrar');
    Route::get('/{id}', [InviernoTrazabilidadController::class, 'show'])->whereNumber('id')->name('show');
    Route::post('/{id}/asociaciones', [InviernoTrazabilidadController::class, 'asociar'])->whereNumber('id')->middleware('permission:ot edit')->name('asociar');
    Route::patch('/{id}/asociaciones/{asignacion}/anular', [InviernoTrazabilidadController::class, 'anular'])->whereNumber(['id', 'asignacion'])->middleware('permission:ot edit')->name('anular');
    Route::delete('/{id}', [InviernoTrazabilidadController::class, 'retirar'])->whereNumber('id')->middleware('permission:ot edit')->name('retirar');
});

Route::post('/login', [
    App\Http\Controllers\Auth\Logincontroller::class,
    'login'
]);


/*
|--------------------------------------------------------------------------
| CRUD PRINCIPALES
|--------------------------------------------------------------------------
*/

Route::resource(
    'ciudades',
    App\Http\Controllers\Ciudadcontroller::class
);

Route::resource(
    'Departamentos',
    App\Http\Controllers\DepartamentoController::class
);

Route::resource(
    'clientes',
    App\Http\Controllers\ClienteController::class
);

Route::resource(
    'articulos',
    App\Http\Controllers\ArticuloController::class
);

Route::resource(
    'sucursal',
    App\Http\Controllers\sucursalController::class
);

Route::resource(
    'lineas',
    App\Http\Controllers\LineaController::class
);

Route::resource(
    'carga_fotos',
    App\Http\Controllers\CargaFotosController::class
);

Route::resource(
    'usuarios',
    App\Http\Controllers\UsuarioController::class
);

Route::resource(
    'auditoria',
    App\Http\Controllers\auditoriaController::class
);

Route::resource(
    'permissions',
    App\Http\Controllers\PermissionController::class
);

Route::resource(
    'roles',
    App\Http\Controllers\RoleController::class
);

Route::resource(
    'pedido_compras',
    App\Http\Controllers\PedidoComprasController::class
);

Route::resource(
    'stocks',
    App\Http\Controllers\StockController::class
);

Route::resource(
    'stock_ventas_sucursales',
    App\Http\Controllers\stock_ventas_sucursales_Controller::class
);


/*
|--------------------------------------------------------------------------
| REDISTRIBUCIÓN - RESOURCE
|--------------------------------------------------------------------------
*/

Route::resource(
    'RedistribucionSugeridas',
    RedistribucionSugeridaController::class
);


/*
|--------------------------------------------------------------------------
| REDISTRIBUCIÓN - ANALIZAR
|--------------------------------------------------------------------------
*/

Route::post(
    '/RedistribucionSugeridas/analizar',
    [
        RedistribucionSugeridaController::class,
        'analizar'
    ]
)->name('RedistribucionSugeridas.analizar');


/*
|--------------------------------------------------------------------------
| REDISTRIBUCIÓN - APROBAR
|--------------------------------------------------------------------------
*/

Route::post(
    '/RedistribucionSugeridas/aprobar',
    [
        RedistribucionSugeridaController::class,
        'aprobar'
    ]
)->name('RedistribucionSugeridas.aprobar');


/*
|--------------------------------------------------------------------------
| REDISTRIBUCIÓN - RECHAZAR
|--------------------------------------------------------------------------
*/

Route::post(
    '/RedistribucionSugeridas/rechazar',
    [
        RedistribucionSugeridaController::class,
        'rechazar'
    ]
)->name('RedistribucionSugeridas.rechazar');


/*
|--------------------------------------------------------------------------
| REDISTRIBUCIÓN - VER PROCESO
|--------------------------------------------------------------------------
*/

Route::get(
    '/redistribucion-sugeridas/proceso/{id}',
    [
        RedistribucionSugeridaController::class,
        'proceso'
    ]
)->name('RedistribucionSugeridas.proceso');


/*
|--------------------------------------------------------------------------
| REDISTRIBUCIÓN - VER LOTE
|--------------------------------------------------------------------------
*/

Route::get(
    '/redistribucion-sugeridas/lote/{id}',
    [
        RedistribucionSugeridaController::class,
        'lote'
    ]
)->name('RedistribucionSugeridas.lote');


/*
|--------------------------------------------------------------------------
| USUARIO / PERFIL
|--------------------------------------------------------------------------
*/

Route::get(
    'users/detail/perfil',
    [
        App\Http\Controllers\UsuarioController::class,
        'perfil'
    ]
);

Route::post(
    'users/perfil/cambiar-password',
    [
        App\Http\Controllers\UsuarioController::class,
        'cambiarPassword'
    ]
);


/*
|--------------------------------------------------------------------------
| PEDIDOS DE COMPRA
|--------------------------------------------------------------------------
*/

Route::patch(
    '/pedido_compras/confirm/{id}',
    [
        PedidoComprasController::class,
        'confirm'
    ]
)->name('pedido_compras.confirm');

Route::get(
    'pedido_compras/{id}/edit',
    [
        PedidoComprasController::class,
        'edit'
    ]
)->name('pedido_compras.edit');

Route::put(
    'pedido_compras/{id}',
    [
        PedidoComprasController::class,
        'update'
    ]
)->name('pedido_compras.update');

Route::get(
    'pedido_compras/{id}/imprimir',
    [
        PedidoComprasController::class,
        'imprimir'
    ]
)->name('pedido_compras.imprimir')
    ->middleware('auth');

Route::get(
    '/pedido/export/{id}',
    [
        PedidoComprasController::class,
        'export'
    ]
)->name('pedido.export');

Route::get(
    '/pedido_compras/{id}/detalle',
    [
        PedidoComprasController::class,
        'detalle'
    ]
)->name('pedido_compras.detalle');


/*
|--------------------------------------------------------------------------
| ARTÍCULOS
|--------------------------------------------------------------------------
*/

Route::get(
    '/buscar-productos',
    [
        App\Http\Controllers\ArticuloController::class,
        'buscarProductos'
    ]
)->name('buscar.productos');

Route::get(
    '/articulos/importar',
    [
        App\Http\Controllers\ArticuloController::class,
        'showImportForm'
    ]
)->name('articulos.importar.form');

Route::post(
    '/articulos/importar',
    [
        App\Http\Controllers\ArticuloController::class,
        'import'
    ]
)->name('articulos.importar');


/*
|--------------------------------------------------------------------------
| VENTAS
|--------------------------------------------------------------------------
*/

/*
|--------------------------------------------------------------------------
| ACCESORIOS - LECTURA ADMIN / VISUALIZADOR
|--------------------------------------------------------------------------
| Los visualizadores solo consultan páginas; toda escritura, importación
| y exportación permanece exclusivamente para ADMIN.
*/
Route::middleware(['auth', 'role:ADMIN|visualizador_accesorios'])->group(function () {
    Route::get('/accesorios', [\App\Http\Controllers\AccesoriosDashboardController::class, 'index'])->name('accesorios.index');
    Route::get('/accesorios/movimientos', [\App\Http\Controllers\AccesoriosDashboardController::class, 'movimientos'])->name('accesorios.movimientos');
    Route::get('/accesorios/listado', [\App\Http\Controllers\AccesoriosController::class, 'index'])->name('accesorios.listado');
    Route::get('/accesorios/detalle/resumen', [\App\Http\Controllers\AccesoriosDashboardController::class, 'detalleAgrupado'])->name('accesorios.detalle.resumen');
    Route::get('/accesorios/compras-facturas', [\App\Http\Controllers\AccesoriosFacturasController::class, 'index'])->name('accesorios.facturas.index');
    Route::get('/accesorios/{id}', [\App\Http\Controllers\AccesoriosController::class, 'show'])->whereNumber('id')->name('accesorios.show');
});

/*
|--------------------------------------------------------------------------
| ACCESORIOS - OPERACIONES RESERVADAS A ADMIN
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'role:ADMIN'])->group(function () {
    Route::get('/accesorios/dashboard/exportar', [\App\Http\Controllers\AccesoriosDashboardController::class, 'exportar'])->name('accesorios.exportar');
    Route::get('/accesorios/movimientos/exportar', [\App\Http\Controllers\AccesoriosDashboardController::class, 'exportarMovimientos'])->name('accesorios.movimientos.exportar');
    Route::get('/accesorios/stock/exportar', [\App\Http\Controllers\AccesoriosDashboardController::class, 'exportarStock'])->name('accesorios.stock.exportar');
    Route::get('/accesorios/retencion/exportar', [\App\Http\Controllers\AccesoriosDashboardController::class, 'exportarRetencion'])->name('accesorios.retencion.exportar');
    Route::post('/accesorios/stock/ajustar/{id}', [\App\Http\Controllers\AccesoriosAjusteStockController::class, 'guardar'])->whereNumber('id')->name('accesorios.stock.ajustar');
    Route::get('/accesorios/importar', [\App\Http\Controllers\AccesoriosController::class, 'importarForm'])->name('accesorios.importar.form');
    Route::post('/accesorios/importar', [\App\Http\Controllers\AccesoriosController::class, 'importar'])->name('accesorios.importar');
    Route::patch('/accesorios/compras-facturas/{compraId}', [\App\Http\Controllers\AccesoriosFacturasController::class, 'actualizar'])->whereNumber('compraId')->name('accesorios.facturas.actualizar');
    Route::patch('/accesorios/{id}/compras/{compraId}', [\App\Http\Controllers\AccesoriosController::class, 'actualizarCompra'])->whereNumber('id')->whereNumber('compraId')->name('accesorios.compras.actualizar');
});

Route::middleware(['auth', 'role:ADMIN|visualizador_accesorios'])->group(function () {
    Route::get('/maria-pirelli', [MariaPirelliController::class, 'index'])->name('maria-pirelli.index');
    Route::get('/maria-pirelli/stock', [MariaPirelliStockController::class, 'index'])->name('maria-pirelli.stock');

    // Entrada de los enlaces al historial compartidos antes de mover el módulo.
    Route::get('/accesorios/maria-pirelli', [MariaPirelliController::class, 'index'])->name('accesorios.maria-pirelli.index');
});

Route::middleware(['auth', 'role:ADMIN'])->group(function () {
    Route::get('/maria-pirelli/exportar', [MariaPirelliController::class, 'exportar'])->name('maria-pirelli.exportar');
    Route::post('/maria-pirelli/importar', [MariaPirelliController::class, 'importar'])->name('maria-pirelli.importar');
    Route::post('/maria-pirelli/stock/importar', [MariaPirelliStockController::class, 'importar'])->name('maria-pirelli.stock.importar');

    Route::get('/accesorios/maria-pirelli/exportar', [MariaPirelliController::class, 'exportar'])->name('accesorios.maria-pirelli.exportar');
    Route::post('/accesorios/maria-pirelli/importar', [MariaPirelliController::class, 'importar'])->name('accesorios.maria-pirelli.importar');
});

Route::get(
    '/ventas',
    [VentaController::class, 'index']
)->name('ventas.index');

Route::get(
    '/ventas/mayoristas',
    [MayoristaMatrizController::class, 'index']
)->name('ventas.mayoristas.index');

// Ranking de clientes: cliente -> comprobantes/tickets -> detalle de factura.
Route::get('/ventas/mayoristas/clientes', [MayoristaMatrizController::class, 'cliente'])
    ->name('ventas.mayoristas.cliente');

// Consulta de transferencias: sucursal -> documentos -> líneas de remisión.
Route::get('/ventas/mayoristas/sucursales',
    [MayoristaMatrizController::class, 'sucursal'])->name('ventas.mayoristas.sucursal');
Route::get('/ventas/mayoristas/remisiones/{id}',
    [MayoristaMatrizController::class, 'remision'])->whereNumber('id')->name('ventas.mayoristas.remision');

// Conciliación factura-remisión: cada vínculo registra responsable y evidencia.
// Conciliación masiva FIFO: vista previa y aprobación auditada.
Route::get('/ventas/mayoristas/fifo',
    [App\Http\Controllers\MayoristaFifoController::class, 'index'])->name('ventas.mayoristas.fifo');
Route::post('/ventas/mayoristas/fifo/aprobar',
    [App\Http\Controllers\MayoristaFifoController::class, 'aprobar'])->name('ventas.mayoristas.fifo.aprobar');

Route::get('/ventas/mayoristas/facturas/{clave}',
    [MayoristaMatrizController::class, 'factura'])->name('ventas.mayoristas.factura');
Route::post('/ventas/mayoristas/facturas/{clave}/vincular',
    [MayoristaAuditoriaController::class, 'vincular'])->name('ventas.mayoristas.vincular');
Route::post('/ventas/mayoristas/facturas/{clave}/vinculos/{id}/desvincular',
    [MayoristaAuditoriaController::class, 'desvincular'])->name('ventas.mayoristas.desvincular');
Route::post('/ventas/mayoristas/separaciones',
    [MayoristaAuditoriaController::class, 'registrarSeparacion'])->name('ventas.mayoristas.separar');
Route::post('/ventas/mayoristas/separaciones/{id}/anular',
    [MayoristaAuditoriaController::class, 'anularSeparacion'])->name('ventas.mayoristas.anular_sep');
Route::post('/ventas/mayoristas/saldos-iniciales',
    [MayoristaAuditoriaController::class, 'registrarSaldo'])->name('ventas.mayoristas.saldo');

Route::get(
    '/ventas/vendedores/todos',
    [VentaController::class, 'vendedoresTodos']
)->name('ventas.vendedores.todos');

Route::get(
    '/ventas/clientes/opciones',
    [VentaController::class, 'opcionesClientes']
)->name('ventas.clientes.opciones');

Route::get(
    '/ventas/clientes/resumen',
    [VentaController::class, 'clientesResumen']
)->name('ventas.clientes.resumen');


Route::get(
    '/ventas/clientes',
    [VentaController::class, 'clientesIndex']
)->name('ventas.clientes.index');

Route::get(
    '/ventas/clientes/detalle',
    [VentaController::class, 'clienteDetalle']
)->name('ventas.clientes.detalle');


Route::get(
    '/ventas/producto/{codigo}/detalle',
    [VentaController::class, 'detalleProducto']
)->name('ventas.producto.detalle');

Route::get(
    '/ventas/importaciones/{id}/omitidas',
    [VentaController::class, 'omitidasImportacion']
)->name('ventas.importaciones.omitidas');

Route::get(
    '/ventas/importar',
    [VentaController::class, 'importarForm']
)->name('ventas.importar.form');

Route::post(
    '/ventas/importar',
    [VentaController::class, 'importar']
)->name('ventas.importar');

Route::get(
    '/ventas/importar/progreso/{token}',
    [VentaController::class, 'progreso']
)->name('ventas.progreso');


/*
|--------------------------------------------------------------------------
| MAESTRO DE CÓDIGOS
|--------------------------------------------------------------------------
*/

Route::get(
    '/gestion/codigos',
    [MaestroCodigoController::class, 'index']
)->name('maestro-codigos.index');

Route::get(
    '/gestion/codigos/importar',
    [MaestroCodigoController::class, 'importarForm']
)->name('maestro-codigos.importar.form');

Route::post(
    '/gestion/codigos/importar',
    [MaestroCodigoController::class, 'importar']
)->name('maestro-codigos.importar');

Route::get(
    '/gestion/codigos/importar/progreso/{token}',
    [MaestroCodigoController::class, 'progreso']
)->name('maestro-codigos.progreso');


/*
|--------------------------------------------------------------------------
| PEDIDO COMPRA - BÚSQUEDA
|--------------------------------------------------------------------------
*/

Route::get(
    'buscar-productos-ped',
    [
        App\Http\Controllers\PedidoComprasController::class,
        'buscarProductoPed'
    ]
)->name('buscar-productos-ped');


/*
|--------------------------------------------------------------------------
| STOCK
|--------------------------------------------------------------------------
*/

Route::post(
    '/import-stock',
    [
        StockController::class,
        'importStock'
    ]
)->name('import.stock');

Route::post(
    '/import-stock-ventas-sucursales',
    [
        stock_ventas_sucursales_Controller::class,
        'importStock'
    ]
)->name('import.stock.ventas.sucursales');


/*
|--------------------------------------------------------------------------
| AUDITORÍA
|--------------------------------------------------------------------------
*/

Route::get(
    '/auditoria',
    [
        auditoriaController::class,
        'index'
    ]
)->name('auditoria.index');


/*
|--------------------------------------------------------------------------
| IMPORT PROGRESS
|--------------------------------------------------------------------------
*/

Route::get(
    '/import-progress',
    function () {
        return response()->json([
            'progress' => Cache::get(
                'import_progress',
                0
            )
        ]);
    }
)->name('import.progress');


/*
|--------------------------------------------------------------------------
| PASSWORD RESET
|--------------------------------------------------------------------------
*/

Route::get(
    'password/reset',
    [
        ForgotPasswordController::class,
        'showLinkRequestForm'
    ]
)->name('password.request');

Route::get(
    'password/reset/{token}',
    [
        ResetPasswordController::class,
        'showResetForm'
    ]
)->name('password.reset');

Route::post(
    'password/reset',
    [
        ResetPasswordController::class,
        'reset'
    ]
)->name('password.update');


/*
|--------------------------------------------------------------------------
| OT
|--------------------------------------------------------------------------
*/

/*
|--------------------------------------------------------------------------
| OT - INDEX
|--------------------------------------------------------------------------
*/

Route::get(
    '/ot',
    [
        OtController::class,
        'index'
    ]
)->name('ot.index');


/*
|--------------------------------------------------------------------------
| OT - IMPORTACIÓN
|--------------------------------------------------------------------------
*/

Route::post(
    '/ot/importar',
    [
        OtController::class,
        'importar'
    ]
)->name('ot.importar');


/*
|--------------------------------------------------------------------------
| OT - BÚSQUEDA
|--------------------------------------------------------------------------
*/

Route::get(
    '/ot/buscar',
    [
        OtController::class,
        'buscar'
    ]
)->name('ot.buscar');


/*
|--------------------------------------------------------------------------
| OT - DASHBOARD
|--------------------------------------------------------------------------
*/

Route::get(
    '/dashboard/ot',
    [
        OtController::class,
        'dashboard'
    ]
)->name('dashboard.ot');

Route::post(
    '/dashboard/ot/distribucion/{idTrazabilidad}/actualizar',
    [
        OtController::class,
        'actualizarDistribucionDashboard'
    ]
)->name('dashboard.ot.distribucion.actualizar');




/*
|--------------------------------------------------------------------------
| OT - IMPORTACIÓN LOGÍSTICA
|--------------------------------------------------------------------------
*/

Route::post(
    '/ot/importar-logistica',
    [
        OtController::class,
        'importarLogistica'
    ]
)->name('ot.importar.logistica');


/*
|--------------------------------------------------------------------------
| OT - BÚSQUEDA PARA EDITAR
|--------------------------------------------------------------------------
|
| IMPORTANTE:
| Esta ruta debe estar ANTES de Route::resource('ots', ...)
| para que "buscar-editar" no sea interpretado como {ot}.
|
|--------------------------------------------------------------------------
*/

Route::get(
    '/ots/buscar-editar',
    [
        OtController::class,
        'buscarEditar'
    ]
)->name('ots.buscarEditar');


/*
|--------------------------------------------------------------------------
| OT - RESOURCE
|--------------------------------------------------------------------------
|
| Esta ruta genera automáticamente:
|
| GET       /ots
| GET       /ots/create
| POST      /ots
| GET       /ots/{ot}
| GET       /ots/{ot}/edit
| PUT/PATCH /ots/{ot}
| DELETE    /ots/{ot}
|
|--------------------------------------------------------------------------
*/

Route::resource(
    'ots',
    App\Http\Controllers\OtController::class
);


/*
|--------------------------------------------------------------------------
| OT - PROCESOS
|--------------------------------------------------------------------------
*/

Route::get(
    'ots/{id}/proceso/crear',
    [
        OtController::class,
        'nuevoProceso'
    ]
)->name('ots.proceso.create');

Route::post(
    'ots/{id}/proceso',
    [
        OtController::class,
        'guardarProceso'
    ]
)->name('ots.proceso.store');


/*
|--------------------------------------------------------------------------
| OT - DETALLES
|--------------------------------------------------------------------------
*/

Route::get(
    '/get-ot-details/{id}',
    [
        OtController::class,
        'getOtDetails'
    ]
);


/*
|--------------------------------------------------------------------------
| OT - TRAZABILIDAD
|--------------------------------------------------------------------------
*/

Route::delete(
    '/ot/trazabilidad/{id}',
    [
        OtController::class,
        'destroyTrazabilidad'
    ]
)->name('ot.trazabilidad.destroy');


/*
|--------------------------------------------------------------------------
| OT - DASHBOARD ATRASADAS
|--------------------------------------------------------------------------
*/

Route::get(
    '/dashboard/ot-atrasadas',
    [
        OtController::class,
        'otAtrasadas'
    ]
)->name('dashboard.ot-atrasadas');


/*
|--------------------------------------------------------------------------
| OT - DASHBOARD ESTADO
|--------------------------------------------------------------------------
*/

Route::get(
    '/dashboard/ot-estado',
    [
        OtController::class,
        'otEstado'
    ]
)->name('dashboard.ot-estado');


/*
|--------------------------------------------------------------------------
| IA PRENDAS
|--------------------------------------------------------------------------
*/

Route::get(
    '/ia-prendas',
    [
        ProcesadorImagenController::class,
        'index'
    ]
)->name('ia.index');

Route::post(
    '/ia-prendas/subir',
    [
        ProcesadorImagenController::class,
        'subir'
    ]
)->name('ia.subir');

Route::get(
    '/ia-prendas/descargar',
    [
        ProcesadorImagenController::class,
        'descargarZip'
    ]
)->name('ia.descargar');


/*
|--------------------------------------------------------------------------
| REDISTRIBUCIÓN - PROCESAR LOTE
|--------------------------------------------------------------------------
*/

Route::post(
    '/redistribucion-sugeridas/lote/{lote}/procesar',
    [
        RedistribucionSugeridaController::class,
        'procesarLote'
    ]
)->name('RedistribucionSugeridas.procesarLote');


/*
|--------------------------------------------------------------------------
| REDISTRIBUCIÓN - FINALIZAR LOTE
|--------------------------------------------------------------------------
*/

Route::post(
    '/redistribucion-sugeridas/lote/{id}/finalizar',
    [
        RedistribucionSugeridaController::class,
        'finalizarLote'
    ]
)->name('RedistribucionSugeridas.finalizarLote');


/*
|--------------------------------------------------------------------------
| REDISTRIBUCIÓN - GENERAR LOTE
|--------------------------------------------------------------------------
*/

Route::post(
    '/redistribucion-sugeridas/generar-lote',
    [
        RedistribucionSugeridaController::class,
        'generarLote'
    ]
)->name('RedistribucionSugeridas.generarLote');


/*
|--------------------------------------------------------------------------
| REDISTRIBUCIÓN - GESTIÓN DE LOTES
|--------------------------------------------------------------------------
*/

Route::get(
    '/redistribucion-sugeridas/lotes',
    [
        RedistribucionSugeridaController::class,
        'lotes'
    ]
)->name('RedistribucionSugeridas.lotes');


/*
|--------------------------------------------------------------------------
| REDISTRIBUCIÓN - VER LOTE INDIVIDUAL
|--------------------------------------------------------------------------
*/

Route::get(
    '/redistribucion-sugeridas/lote/{id}',
    [
        RedistribucionSugeridaController::class,
        'lote'
    ]
)->name('RedistribucionSugeridas.lote');


/*
|--------------------------------------------------------------------------
| REDISTRIBUCIÓN - PDF LOTE
|--------------------------------------------------------------------------
*/

Route::get(
    '/redistribucion-sugeridas/lote/{id}/pdf',
    [
        RedistribucionSugeridaController::class,
        'exportarLotePdf'
    ]
)->name('RedistribucionSugeridas.lote.pdf');


/*
|--------------------------------------------------------------------------
| REDISTRIBUCIÓN - EXCEL LOTE
|--------------------------------------------------------------------------
*/

Route::get(
    '/redistribucion-sugeridas/lote/{id}/excel',
    [
        RedistribucionSugeridaController::class,
        'exportarLoteExcel'
    ]
)->name('RedistribucionSugeridas.lote.excel');


/*
|--------------------------------------------------------------------------
| REDISTRIBUCIÓN - FIN
|--------------------------------------------------------------------------
*/

Route::get(
    '/dashboard/ot-analisis',
    [OtController::class, 'dashboardOT']
)->name('dashboard.otAnalisis');



Route::get(
    '/dashboard/ot-logistica',
    [OtController::class, 'dashboardlogistica']
)->name('dashboard.ot-logistica');

Route::get(
    '/dashboard/logistica/exportar',
    [OtController::class, 'exportarDashboardLogistica']
)->name('dashboard.logistica.exportar');

Route::get(
    '/reportes/logistica-semanal',
    [OtController::class, 'reporteSemanalLogistica']
)->name('reporte.logistica-semanal');

Route::get(
    '/reportes/logistica-semanal/exportar',
    [OtController::class, 'exportarReporteSemanalLogistica']
)->name('reporte.logistica-semanal.exportar');

Route::get('/clientes/ciudades', [ClienteController::class, 'getCiudades'])
    ->name('clientes.ciudades');

Route::get('/ot/historia-general', [OtController::class, 'historiaGeneral'])
    ->name('ots.historia-general');

use App\Http\Controllers\ControlTerminacionController;

Route::get(
    '/control/terminacion',
    [ControlTerminacionController::class, 'index']
)->name('control.terminacion');

Route::get(
    '/control/terminacion/pendiente-remitir/excel',
    [ControlTerminacionController::class, 'exportarPendienteRemitirExcel']
)->name('control.terminacion.pendiente-remitir.excel');

Route::get(
    '/control/flujo-diario',
    [ControlTerminacionController::class, 'flujoDiario']
)->name('control.flujo-diario');

Route::get(
    '/control/terminacion/{idOt}/detalle',
    [ControlTerminacionController::class, 'detalle']
)->name('control.terminacion.detalle');

Route::post(
    '/redistribucion-sugeridas/importar-remisiones',
    [RedistribucionSugeridaController::class, 'importarRemisiones']
)->name('RedistribucionSugeridas.importarRemisiones');

Route::post(
    '/control/terminacion/importar-remisiones',
    [ControlTerminacionController::class, 'importarRemisiones']
)->middleware('auth')->name('control.terminacion.importar-remisiones');

Route::get(
    '/control/terminacion/importar-remisiones/progreso/{token}',
    [ControlTerminacionController::class, 'progresoRemisiones']
)->middleware('auth')->where('token', '[A-Za-z0-9_-]{1,100}')
    ->name('control.terminacion.remisiones.progreso');

Route::get('/remisiones/importar', [RemisionesController::class, 'index'])->name('remisiones.index');
Route::post('/remisiones/importar', [RemisionesController::class, 'importar'])->name('remisiones.importar');

Route::resource('redistribucion-configs', App\Http\Controllers\RedistribucionConfigController::class)
    ->only(['index', 'store']);

/*
|--------------------------------------------------------------------------
| SECTOR PEDIDOS
|--------------------------------------------------------------------------
*/
Route::get('/pedidos', [PedidosController::class, 'index'])->name('pedidos.index');
Route::get('/pedidos/importar-datos', [PedidosController::class, 'importar'])->name('pedidos.importar');
Route::get('/pedidos/administrar', [PedidoAdministracionController::class, 'index'])->name('pedidos.administrar.index');
Route::get('/pedidos/administrar/{id}', [PedidoAdministracionController::class, 'show'])->name('pedidos.administrar.show');
Route::post('/pedidos/administrar/{id}/renombrar', [PedidoAdministracionController::class, 'renombrar'])->name('pedidos.administrar.renombrar');
Route::post('/pedidos/administrar/{id}/ot/{detalle}', [PedidoAdministracionController::class, 'cambiarOt'])->name('pedidos.administrar.ot');


/*
|--------------------------------------------------------------------------
| SEGUIMIENTO DE PEDIDOS
|--------------------------------------------------------------------------
*/
Route::get('/seguimiento-pedidos', [SeguimientoPedidoController::class, 'index'])->name('seguimiento-pedidos.index');
Route::get('/seguimiento-pedidos-informe-gerencial', [SeguimientoPedidoController::class, 'informeGerencial'])->name('seguimiento-pedidos.informe-gerencial');
Route::post('/seguimiento-pedidos/importar', [SeguimientoPedidoController::class, 'importar'])->name('seguimiento-pedidos.importar');
Route::get('/seguimiento-pedidos/{id}', [SeguimientoPedidoController::class, 'show'])->name('seguimiento-pedidos.show');

Route::get('/seguimiento-terminacion', [SeguimientoPedidoController::class, 'index'])->name('seguimiento-terminacion.index');
Route::get('/seguimiento-terminacion/informe-gerencial', [SeguimientoPedidoController::class, 'informeGerencial'])->name('seguimiento-terminacion.informe-gerencial');
Route::get('/seguimiento-terminacion/informe-gerencial/excel', [SeguimientoPedidoController::class, 'exportarInformeGerencialExcel'])->name('seguimiento-terminacion.informe-gerencial.excel');
Route::get('/seguimiento-terminacion/seguimiento-diario', [SeguimientoPedidoController::class, 'seguimientoDiario'])->name('seguimiento-terminacion.seguimiento-diario');
Route::get('/seguimiento-terminacion/{id}', [SeguimientoPedidoController::class, 'show'])->name('seguimiento-terminacion.show');

/*
|--------------------------------------------------------------------------
| SEGUIMIENTO DE PEDIDO A PRODUCCIÓN
|--------------------------------------------------------------------------
*/
Route::get('/seguimiento-produccion', [SeguimientoPedidoProduccionController::class, 'index'])->name('seguimiento-produccion.index');
Route::get('/seguimiento-produccion/dashboard-mensual', [SeguimientoPedidoProduccionController::class, 'dashboardMensual'])->name('seguimiento-produccion.dashboard-mensual');
Route::get('/seguimiento-produccion/informe-gerencial', [SeguimientoPedidoProduccionController::class, 'informeGerencial'])->name('seguimiento-produccion.informe-gerencial');
Route::post('/seguimiento-produccion/importar', [SeguimientoPedidoController::class, 'importar'])->name('seguimiento-produccion.importar');
Route::get('/seguimiento-produccion/{id}', [SeguimientoPedidoProduccionController::class, 'show'])->name('seguimiento-produccion.show');

/*
|--------------------------------------------------------------------------
| SEGUIMIENTO DE PEDIDO A INGRESO TERMINACIÓN
|--------------------------------------------------------------------------
*/
Route::get('/seguimiento-ingreso-terminacion', [SeguimientoPedidoIngresoTerminacionController::class, 'index'])->name('seguimiento-ingreso-terminacion.index');
Route::get('/seguimiento-ingreso-terminacion/informe-gerencial', [SeguimientoPedidoIngresoTerminacionController::class, 'informeGerencial'])->name('seguimiento-ingreso-terminacion.informe-gerencial');
Route::get('/seguimiento-ingreso-terminacion/seguimiento-diario', [SeguimientoPedidoIngresoTerminacionController::class, 'seguimientoDiario'])->name('seguimiento-ingreso-terminacion.seguimiento-diario');
Route::get('/seguimiento-ingreso-terminacion/{id}', [SeguimientoPedidoIngresoTerminacionController::class, 'show'])->name('seguimiento-ingreso-terminacion.show');


Route::get(
    '/control/terminacion/reporte-pendientes-envio',
    [ControlTerminacionController::class, 'reportePendientesEnvio']
)->name('control.terminacion.reporte-pendientes-envio');

Route::get(
    '/control/terminacion/reporte-pendientes-envio/excel',
    [ControlTerminacionController::class, 'exportarReportePendientesEnvioExcel']
)->name('control.terminacion.reporte-pendientes-envio.excel');


/*
|--------------------------------------------------------------------------
| REDISTRIBUCION POR EXCEL (MODULO INDEPENDIENTE)
|--------------------------------------------------------------------------
| Consulta stock_sucursales, genera propuestas, no modifica stock ni lotes.
*/
Route::get('/redistribucion-excel', [\App\Http\Controllers\RedistribucionExcelController::class, 'index'])
    ->name('redistribucion-excel.index');
Route::post('/redistribucion-excel/consultar', [\App\Http\Controllers\RedistribucionExcelController::class, 'consultar'])
    ->name('redistribucion-excel.consultar');
