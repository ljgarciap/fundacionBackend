<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Agenda;

use App\Models\AuditLog;

class AgendaController extends Controller
{
    public function index(Request $request)
    {
        $query = Agenda::with('residente')
            ->join('residentes', 'agenda.idresidentes', '=', 'residentes.idresidentes')
            ->select('agenda.*', 'residentes.nombresr', 'residentes.apellidosr')
            ->orderBy('fecha', 'desc')
            ->orderBy('hora', 'asc');

        if ($request->has('estado')) {
            $query->where('agenda.estado', $request->estado);
        }

        if ($request->has('encargado')) {
            $query->where('agenda.encargado', $request->encargado);
        }

        return response()->json($query->get());
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'fecha' => 'required|date',
            'hora' => 'required',
            'idresidentes' => 'required|exists:residentes,idresidentes',
            'encargado' => 'required|string',
            'idusuarios' => 'required|exists:usuarios,idusuarios'
        ]);

        $agenda = Agenda::create($validated);

        AuditLog::log('AGENDA_PROGRAMADA', 'Residente', $validated['idresidentes'], [
            'fecha' => $validated['fecha'],
            'encargado' => $validated['encargado']
        ]);

        return response()->json([
            'message' => 'Cita programada correctamente',
            'agenda' => $agenda
        ]);
    }

    public function updateStatus(Request $request, $id)
    {
        $validated = $request->validate([
            'estado' => 'required|in:E,A,N' // Espera, Atendido, No asistió
        ]);

        $agenda = Agenda::findOrFail($id);
        $oldStatus = $agenda->estado;
        $agenda->update(['estado' => $validated['estado']]);

        AuditLog::log('AGENDA_ESTADO_CAMBIO', 'Agenda', $id, [
            'anterior' => $oldStatus,
            'nuevo' => $validated['estado']
        ]);

        return response()->json([
            'message' => 'Estado de la cita actualizado',
            'agenda' => $agenda
        ]);
    }
}
