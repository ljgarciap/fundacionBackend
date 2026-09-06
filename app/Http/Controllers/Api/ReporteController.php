<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use OpenApi\Attributes as OA;

class ReporteController extends Controller
{
    /* ─────────────────────────────────────────────────────────
     * DASHBOARD GENERAL
     * ───────────────────────────────────────────────────────── */
    public function dashboardStats()
    {
        $activeResidents = DB::table('residentes')->whereIn('estado', ['A', 'E'])->count();
        $totalAbonosMonth = DB::table('abonopensiones')
            ->whereMonth('fechaabono', now()->month)
            ->whereYear('fechaabono', now()->year)
            ->sum('abono');
        $totalSalesMonth = DB::table('venta')
            ->whereMonth('fecha', now()->month)
            ->whereYear('fecha', now()->year)
            ->sum('valor');
        $pendingAppointments = DB::table('agenda')
            ->where('fecha', '>=', now()->toDateString())
            ->where('estado', 'E')
            ->count();

        return response()->json([
            'active_residents'    => $activeResidents,
            'monthly_income'      => $totalAbonosMonth,
            'monthly_sales'       => $totalSalesMonth,
            'pending_appointments'=> $pendingAppointments
        ]);
    }

    public function incomeByMonth()
    {
        $stats = DB::table('abonopensiones')
            ->select(
                DB::raw("DATE_FORMAT(fechaabono, '%Y-%m') as month"),
                DB::raw('SUM(abono) as total')
            )
            ->groupBy('month')
            ->orderBy('month', 'desc')
            ->limit(6)
            ->get();

        return response()->json($stats);
    }

    /* ─────────────────────────────────────────────────────────
     * INVENTARIO
     * ───────────────────────────────────────────────────────── */
    public function inventory()
    {
        // Hallazgo QA 2026-09-05: seleccionaba nombre/stock/precio, columnas
        // que no existen en productos (reales: detalle/valorcompra/
        // valorventa; stock es calculado, no una columna) -- crashea en
        // MySQL real con "Unknown column" cada vez. Mismo cálculo que ya
        // usa TiendaController::inventory().
        $items = DB::table('productos')
            ->select(
                'idproductos',
                'detalle as nombre',
                'valorventa as precio',
                DB::raw('(SELECT COALESCE(SUM(cantidad), 0) FROM detallepedido WHERE idproductos = productos.idproductos) as total_comprado'),
                DB::raw('(SELECT COALESCE(SUM(cantidad), 0) FROM detalleventa WHERE idproductos = productos.idproductos) as total_vendido')
            )
            ->get()
            ->map(function ($p) {
                $p->stock = $p->total_comprado - $p->total_vendido;
                return $p;
            })
            ->sortBy('stock')
            ->values();

        return response()->json($items);
    }

    /* ─────────────────────────────────────────────────────────
     * REPORTE DE REINGRESOS
     * Tabla historiali: residentes con fecharetiro != '0000-00-00'
     * ───────────────────────────────────────────────────────── */
    public function reingresos(Request $request)
    {
        $query = DB::table('historiali')
            ->join('residentes', 'historiali.idresidentes', '=', 'residentes.idresidentes')
            ->select(
                'residentes.tipodocumento',
                'residentes.documentor',
                'residentes.nombresr',
                'residentes.apellidosr',
                'residentes.nomfund',
                'residentes.estado',
                'historiali.fechaingreso',
                'historiali.fecharetiro',
                'historiali.motivo'
            )
            ->where('historiali.fecharetiro', '!=', '0000-00-00')
            ->where('historiali.fecharetiro', '!=', '0001-01-01');

        if ($request->filled('sede')) {
            $query->where('residentes.nomfund', $request->sede);
        }

        if ($request->filled('desde')) {
            $query->where('historiali.fecharetiro', '>=', $request->desde);
        }

        if ($request->filled('hasta')) {
            $query->where('historiali.fecharetiro', '<=', $request->hasta);
        }

        $data = $query->orderBy('historiali.fecharetiro', 'desc')->get();

        // Stats summary
        $total    = $data->count();
        $activos  = $data->whereIn('estado', ['A', 'E'])->count();
        $inactivos= $data->where('estado', 'I')->count();
        $reingresantes = $data->groupBy('documentor')->filter(fn($g) => $g->count() > 1)->count();

        return response()->json([
            'data'         => $data,
            'stats'        => compact('total', 'activos', 'inactivos', 'reingresantes')
        ]);
    }

    /* ─────────────────────────────────────────────────────────
     * REPORTE DE SEGUIMIENTOS PSICOLÓGICOS
     * Tabla seguimientos: sesiones registradas por profesional
     * ───────────────────────────────────────────────────────── */
    public function seguimientosPsicologia(Request $request)
    {
        $query = DB::table('seguimientos')
            ->join('residentes', 'seguimientos.idresidentes', '=', 'residentes.idresidentes')
            ->join('usuarios',   'seguimientos.idusuarios',   '=', 'usuarios.idusuarios')
            ->select(
                'seguimientos.idseguimientos',
                'seguimientos.fecha',
                'seguimientos.hora',
                'seguimientos.resumen',
                'seguimientos.evaluacion',
                'seguimientos.tecnicas',
                'seguimientos.tarea',
                DB::raw("CONCAT(residentes.nombresr, ' ', residentes.apellidosr) as residente"),
                'residentes.nomfund',
                DB::raw("CONCAT(usuarios.nombres, ' ', usuarios.apellidos) as profesional")
            );

        if ($request->filled('idresidentes')) {
            $query->where('seguimientos.idresidentes', $request->idresidentes);
        }

        if ($request->filled('desde')) {
            $query->where('seguimientos.fecha', '>=', $request->desde);
        }

        if ($request->filled('hasta')) {
            $query->where('seguimientos.fecha', '<=', $request->hasta);
        }

        $data = $query->orderBy('seguimientos.fecha', 'desc')
                      ->orderBy('seguimientos.hora', 'desc')
                      ->limit(200)
                      ->get();

        // Resumen por profesional
        $porProfesional = DB::table('seguimientos')
            ->join('usuarios', 'seguimientos.idusuarios', '=', 'usuarios.idusuarios')
            ->select(
                DB::raw("CONCAT(usuarios.nombres, ' ', usuarios.apellidos) as profesional"),
                DB::raw('COUNT(*) as total')
            )
            ->groupBy('profesional')
            ->orderBy('total', 'desc')
            ->get();

        // Sesiones por mes (últimos 6 meses)
        $porMes = DB::table('seguimientos')
            ->select(
                DB::raw("DATE_FORMAT(fecha, '%Y-%m') as mes"),
                DB::raw('COUNT(*) as total')
            )
            ->groupBy('mes')
            ->orderBy('mes', 'desc')
            ->limit(6)
            ->get();

        return response()->json([
            'data'            => $data,
            'por_profesional' => $porProfesional,
            'por_mes'         => $porMes,
            'total'           => $data->count()
        ]);
    }

    /* ─────────────────────────────────────────────────────────
     * REPORTE DE PERMISOS Y SALIDAS
     * Reutiliza datos de la tabla permisos (resumen por fecha)
     * ───────────────────────────────────────────────────────── */
    public function reportePermisos(Request $request)
    {
        $query = DB::table('permisos')
            ->join('residentes', 'permisos.idresidentes', '=', 'residentes.idresidentes')
            ->select(
                'permisos.idpermisos',
                'permisos.fechasalida',
                'permisos.fechaingreso',
                'permisos.motivo',
                'permisos.observaciones',
                DB::raw("CONCAT(residentes.nombresr, ' ', residentes.apellidosr) as residente"),
                'residentes.nomfund'
            );

        if ($request->filled('desde')) {
            $query->where('permisos.fechasalida', '>=', $request->desde);
        }

        if ($request->filled('hasta')) {
            $query->where('permisos.fechasalida', '<=', $request->hasta);
        }

        $data = $query->orderBy('permisos.fechasalida', 'desc')->get();

        $fuera    = $data->filter(fn($p) => !$p->fechaingreso || $p->fechaingreso === '0000-00-00')->count();
        $retornos = $data->count() - $fuera;

        return response()->json([
            'data'     => $data,
            'total'    => $data->count(),
            'fuera'    => $fuera,
            'retornos' => $retornos,
        ]);
    }

    /* ─────────────────────────────────────────────────────────
     * RESUMEN GLOBAL DE MÓDULOS (para portada de reportes)
     * ───────────────────────────────────────────────────────── */
    public function resumenGlobal()
    {
        return response()->json([
            'residentes_activos'     => DB::table('residentes')->whereIn('estado', ['A', 'E'])->count(),
            'residentes_inactivos'   => DB::table('residentes')->where('estado', 'I')->count(),
            'sesiones_psicologia'    => DB::table('seguimientos')->count(),
            'reingresos_historicos'  => DB::table('historiali')
                                          ->where('fecharetiro', '!=', '0000-00-00')
                                          ->where('fecharetiro', '!=', '0001-01-01')
                                          ->count(),
            'permisos_total'         => DB::table('permisos')->count(),
            'permisos_sin_retorno'   => DB::table('permisos')
                                          ->where(function($q) {
                                              $q->where('fechaingreso', '0000-00-00')
                                                ->orWhereNull('fechaingreso');
                                          })->count(),
            'ventas_mes'             => DB::table('venta')
                                          ->whereMonth('fecha', now()->month)
                                          ->whereYear('fecha', now()->year)
                                          ->count(),
            'pensiones_mes'          => DB::table('abonopensiones')
                                          ->whereMonth('fechaabono', now()->month)
                                          ->whereYear('fechaabono', now()->year)
                                          ->sum('abono'),
            'practicantes_activos'   => DB::table('practicantes')->where('estado', 'A')->count(),
            'conceptos_total'        => DB::table('conceptos')->count(),
        ]);
    }
}
