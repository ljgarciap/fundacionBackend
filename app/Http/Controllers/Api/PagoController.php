<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\CobroPension;
use App\Models\AbonoPension;
use Illuminate\Support\Facades\DB;

use App\Models\AuditLog;

class PagoController extends Controller
{
    public function index(Request $request)
    {
        $pensiones = CobroPension::select(
            'cobrospension.*',
            'residentes.nombresr',
            'residentes.apellidosr',
            'residentes.estado',
            'residentes.nomfund',
            DB::raw('COALESCE(SUM(abonopensiones.valorinicial), 0) as total_cobrado'),
            DB::raw('COALESCE(SUM(abonopensiones.abono), 0) as total_abonado')
        )
        ->join('residentes', 'cobrospension.idresidentes', '=', 'residentes.idresidentes')
        ->leftJoin('abonopensiones', 'cobrospension.idcobrospension', '=', 'abonopensiones.idcobrospension')
        ->whereIn('residentes.estado', ['A', 'E'])
        ->groupBy('cobrospension.idcobrospension', 'residentes.idresidentes')
        ->get();

        return response()->json($pensiones);
    }

    public function storeAbono(Request $request)
    {
        $validated = $request->validate([
            'idcobrospension' => 'required|exists:cobrospension,idcobrospension',
            'abono' => 'required|numeric|min:0',
            'comentario' => 'nullable|string',
            'fechaabono' => 'required|date'
        ]);

        $abono = AbonoPension::create([
            'valorinicial' => 0, // It's a payment, not a new charge
            'fechaabono' => $validated['fechaabono'],
            'abono' => $validated['abono'],
            'comentario' => $validated['comentario'] ?? '',
            'idcobrospension' => $validated['idcobrospension']
        ]);

        AuditLog::log('PAGO_PENSION', 'CobroPension', $validated['idcobrospension'], [
            'monto' => $validated['abono'],
            'fecha' => $validated['fechaabono']
        ]);

        return response()->json([
            'message' => 'Abono registrado correctamente',
            'abono' => $abono
        ]);
    }

    public function storeCargo(Request $request)
    {
        $validated = $request->validate([
            'idcobrospension' => 'required|exists:cobrospension,idcobrospension',
            'valorinicial' => 'required|numeric|min:0',
            'comentario' => 'nullable|string',
            'fechaabono' => 'required|date'
        ]);

        $cargo = AbonoPension::create([
            'valorinicial' => $validated['valorinicial'],
            'fechaabono' => $validated['fechaabono'],
            'abono' => 0,
            'comentario' => $validated['comentario'] ?? 'Cobro mensual',
            'idcobrospension' => $validated['idcobrospension']
        ]);

        AuditLog::log('CARGO_PENSION', 'CobroPension', $validated['idcobrospension'], [
            'monto' => $validated['valorinicial'],
            'fecha' => $validated['fechaabono']
        ]);

        return response()->json([
            'message' => 'Cargo registrado correctamente',
            'cargo' => $cargo
        ]);
    }

    public function getAbonos($id)
    {
        $abonos = AbonoPension::where('idcobrospension', $id)
            ->orderBy('fechaabono', 'desc')
            ->orderBy('idabonopensiones', 'desc')
            ->get();

        return response()->json($abonos);
    }
}
