<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ResidenteController;
use App\Http\Controllers\Api\IngresoController;
use App\Http\Controllers\Api\FormatosController;
use App\Http\Controllers\Api\PagoController;
use App\Http\Controllers\Api\SeguimientoController;
use App\Http\Controllers\Api\BitacoraController;
use App\Http\Controllers\Api\AgendaController;
use App\Http\Controllers\Api\TiendaController;
use App\Http\Controllers\Api\ReporteController;
use App\Http\Controllers\Api\MinutaController;
use App\Http\Controllers\Api\AhorroController;
use App\Http\Controllers\Api\ProveedorController;
use App\Http\Controllers\Api\PedidoController;
use App\Http\Controllers\Api\UniformeController;
use App\Http\Controllers\Api\LavadaController;
use App\Http\Controllers\Api\AlmuerzoController;
use App\Http\Controllers\Api\PracticanteController;
use App\Http\Controllers\Api\ConceptoController;
use App\Http\Controllers\Api\PermisoController;
use App\Http\Controllers\Api\TerapiaController;
use App\Http\Controllers\Api\DiezmoController;
use App\Http\Controllers\Api\SystemController;

Route::get('/unauthorized', function () {
    return response()->json(['error' => 'Unauthenticated.'], 401);
})->name('login');

Route::post('/login', [AuthController::class, 'login']);

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/user', function (Request $request) {
        return $request->user();
    });
    Route::post('/logout', [AuthController::class, 'logout']);

    Route::get('/residentes', [ResidenteController::class, 'index']);
    Route::get('/residentes/{id}/history', [ResidenteController::class, 'history']);
    Route::patch('/residentes/{id}/status', [ResidenteController::class, 'updateStatus']);
    Route::post('/residentes/{id}/biometrics', [ResidenteController::class, 'uploadBiometrics']);
    Route::put('/residentes/{id}', [ResidenteController::class, 'update']);
    Route::post('/ingresos', [IngresoController::class, 'store']);
    Route::get('/ingresos/{id}/pdf', [IngresoController::class, 'downloadPdf']);
    Route::get('/formatos/ingreso/{id}', [FormatosController::class, 'formularioIngreso']);
    Route::get('/formatos/residentes/reporte', [FormatosController::class, 'listaResidentesReporte']);
    Route::get('/formatos/carnet/multiple', [FormatosController::class, 'carnetsMultiple']);
    Route::get('/formatos/carnet/{id}', [FormatosController::class, 'carnet']);
    Route::get('/formatos/barcodes/productos', [FormatosController::class, 'listaBarcodesProductos']);
    Route::get('/formatos/barcodes/residentes', [FormatosController::class, 'listaBarcodesResidentes']);
    Route::get('/formatos/psicologia/{id}', [FormatosController::class, 'seguimientoPsicologico']);

    Route::get('/pagos', [PagoController::class, 'index']);
    Route::post('/pagos/abono', [PagoController::class, 'storeAbono']);
    Route::post('/pagos/cargo', [PagoController::class, 'storeCargo']);
    Route::get('/pagos/{id}/abonos', [PagoController::class, 'getAbonos']);

    Route::get('/residentes/{id}/seguimientos', [SeguimientoController::class, 'index']);
    Route::post('/seguimientos', [SeguimientoController::class, 'store']);

    Route::get('/agenda', [AgendaController::class, 'index']);
    Route::post('/agenda', [AgendaController::class, 'store']);
    Route::patch('/agenda/{id}/status', [AgendaController::class, 'updateStatus']);

    Route::get('/reportes/inventory', [ReporteController::class, 'inventory']);
    Route::get('/bitacora', [BitacoraController::class, 'index']);

    Route::get('/tienda/inventario', [TiendaController::class, 'inventory']);
    Route::get('/tienda/residentes', [TiendaController::class, 'residentsWithBalance']);
    Route::post('/tienda/venta', [TiendaController::class, 'storeSale']);

    Route::get('/reportes/dashboard', [ReporteController::class, 'dashboardStats']);
    Route::get('/reportes/ingresos-mensuales', [ReporteController::class, 'incomeByMonth']);
    Route::get('/reportes/inventory', [ReporteController::class, 'inventory']);
    Route::get('/reportes/reingresos', [ReporteController::class, 'reingresos']);
    Route::get('/reportes/psicologia', [ReporteController::class, 'seguimientosPsicologia']);
    Route::get('/reportes/permisos', [ReporteController::class, 'reportePermisos']);
    Route::get('/reportes/resumen', [ReporteController::class, 'resumenGlobal']);

    // Módulo Minuta (Portería)
    Route::get('/minutas', [MinutaController::class, 'index']);
    Route::post('/minutas', [MinutaController::class, 'store']);
    Route::get('/minutas/visitantes', [MinutaController::class, 'visitantesList']);

    // Módulo Ahorro
    Route::get('/ahorros', [AhorroController::class, 'index']);
    Route::post('/ahorros', [AhorroController::class, 'store']);

    // Módulo Contable y ERP Financiero (Caja y Bancos)
    Route::get('/contabilidad/balances', [\App\Http\Controllers\Api\ContabilidadController::class, 'getBalances']);
    Route::get('/contabilidad/movimientos', [\App\Http\Controllers\Api\ContabilidadController::class, 'getMovimientos']);
    Route::post('/contabilidad/movimientos', [\App\Http\Controllers\Api\ContabilidadController::class, 'store']);
    Route::put('/contabilidad/movimientos/{id}', [\App\Http\Controllers\Api\ContabilidadController::class, 'update']);
    Route::get('/actores', [\App\Http\Controllers\Api\ContabilidadController::class, 'getActores']);

    // Módulo de Abastecimiento (Compras y Proveedores)
    Route::get('/proveedores', [ProveedorController::class, 'index']);
    Route::post('/proveedores', [ProveedorController::class, 'store']);
    Route::put('/proveedores/{id}', [ProveedorController::class, 'update']);
    Route::delete('/proveedores/{id}', [ProveedorController::class, 'destroy']);

    Route::get('/pedidos', [PedidoController::class, 'index']);
    Route::post('/pedidos', [PedidoController::class, 'store']);
    Route::get('/pedidos/{id}', [PedidoController::class, 'show']);
    Route::post('/pedidos/{id}/items', [PedidoController::class, 'addItem']);
    Route::delete('/pedidos/{id}/items/{itemId}', [PedidoController::class, 'removeItem']);
    Route::post('/pedidos/{id}/finalizar', [PedidoController::class, 'finalize']);

    // Módulo de Dotación (Uniformes) y Lavandería (Lavadas)
    Route::get('/uniformes', [UniformeController::class, 'index']);
    Route::get('/uniformes/{id}', [UniformeController::class, 'show']);
    Route::put('/uniformes/{id}', [UniformeController::class, 'update']);
    Route::post('/uniformes/{id}/abonos', [UniformeController::class, 'storeAbono']);

    Route::get('/lavadas', [LavadaController::class, 'index']);
    Route::post('/lavadas', [LavadaController::class, 'store']);
    Route::post('/lavadas/{id}/pagos', [LavadaController::class, 'pay']);

    // Módulo de Diezmos y Ofrendas
    Route::get('/diezmos/calculate', [DiezmoController::class, 'calculate']);
    Route::post('/diezmos/abono', [DiezmoController::class, 'abono']);

    // Módulo de Almuerzos Extra
    Route::get('/almuerzos', [AlmuerzoController::class, 'index']);
    Route::post('/almuerzos', [AlmuerzoController::class, 'store']);
    Route::post('/almuerzos/{id}/pagos', [AlmuerzoController::class, 'pay']);

    // Módulo de Practicantes
    Route::get('/practicantes', [PracticanteController::class, 'index']);
    Route::post('/practicantes', [PracticanteController::class, 'store']);
    Route::patch('/practicantes/{id}/estado', [PracticanteController::class, 'updateEstado']);

    // Módulo de Conceptos y Tipologías Contables
    Route::get('/conceptos', [ConceptoController::class, 'index']);
    Route::post('/conceptos', [ConceptoController::class, 'store']);
    Route::put('/conceptos/{id}', [ConceptoController::class, 'update']);
    Route::delete('/conceptos/{id}', [ConceptoController::class, 'destroy']);
    Route::get('/tipologias', [ConceptoController::class, 'tipologias']);

    // Módulo de Control de Salidas y Permisos
    Route::get('/permisos', [PermisoController::class, 'index']);
    Route::post('/permisos', [PermisoController::class, 'store']);
    Route::put('/permisos/{id}', [PermisoController::class, 'update']);
    Route::get('/permisos/stats', [PermisoController::class, 'stats']);

    // Módulo de Terapias
    Route::get('/terapias/cognitiva', [TerapiaController::class, 'indexCognitiva']);
    Route::post('/terapias/cognitiva', [TerapiaController::class, 'storeCognitiva']);
    Route::put('/terapias/cognitiva/{id}', [TerapiaController::class, 'updateCognitiva']);
    Route::get('/terapias/espiritual', [TerapiaController::class, 'indexEspiritual']);
    Route::post('/terapias/espiritual', [TerapiaController::class, 'storeEspiritual']);
    Route::put('/terapias/espiritual/{id}', [TerapiaController::class, 'updateEspiritual']);

    // Módulo de Gestión de Usuarios y Personal Administrativo/Planta
    Route::get('/usuarios', [\App\Http\Controllers\Api\UserController::class, 'index']);
    Route::post('/usuarios', [\App\Http\Controllers\Api\UserController::class, 'store']);
    Route::put('/usuarios/{id}', [\App\Http\Controllers\Api\UserController::class, 'update']);
    Route::patch('/usuarios/{id}/estado', [\App\Http\Controllers\Api\UserController::class, 'updateEstado']);

    // Módulo de Sistema, Diagnóstico y Notificaciones
    Route::get('/system/status', [SystemController::class, 'getStatus']);
    Route::post('/system/autofix', [SystemController::class, 'autoFix']);
    Route::get('/system/notifications', [SystemController::class, 'getNotifications']);
    Route::post('/system/notifications/dismiss-all', [SystemController::class, 'dismissAllNotifications']);
    Route::post('/system/notifications/{id}/dismiss', [SystemController::class, 'dismissNotification']);

    Route::get('/ciudades', function () {
        return response()->json(
            \Illuminate\Support\Facades\DB::table('ciudades')
                ->orderBy('DETALLE_CIUDADES', 'asc')
                ->pluck('DETALLE_CIUDADES')
        );
    });
});

