<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Seguimiento;
use App\Models\Residente;

use App\Models\AuditLog;

class SeguimientoController extends Controller
{
    public function index($id)
    {
        $seguimientos = Seguimiento::where('idresidentes', $id)
            ->orderBy('fecha', 'desc')
            ->orderBy('hora', 'desc')
            ->get();

        return response()->json($seguimientos);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'idresidentes' => 'required|exists:residentes,idresidentes',
            'resumen' => 'required|string',
            'evaluacion' => 'required|string',
            'tecnicas' => 'required|string',
            'tarea' => 'required|string',
            'fecha' => 'required|date',
            'hora' => 'required'
        ]);

        $validated['idusuarios'] = auth()->id();

        $seguimiento = Seguimiento::create($validated);

        AuditLog::log('REGISTRO_PSICOLOGIA', 'Residente', $validated['idresidentes'], [
            'fecha' => $validated['fecha'],
            'resumen' => substr($validated['resumen'], 0, 50) . '...'
        ]);

        return response()->json([
            'message' => 'Seguimiento registrado correctamente',
            'seguimiento' => $seguimiento
        ]);
    }
}
