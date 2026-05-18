<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\TerapiaC;
use App\Models\TerapiaE;
use App\Models\AuditLog;
use Illuminate\Support\Facades\DB;
use OpenApi\Attributes as OA;

class TerapiaController extends Controller
{
    /* ═══════════════════════════════════════════════════════
     * TERAPIA COGNITIVO-CONDUCTUAL (terapiac)
     * Campos: fecha, colider, fallas, observaciones, ayudas
     * ═══════════════════════════════════════════════════════ */

    #[OA\Get(
        path: "/api/terapias/cognitiva",
        summary: "Listar registros de terapia cognitivo-conductual",
        tags: ["Terapias"],
        security: [["bearerAuth" => []]],
        responses: [new OA\Response(response: "200", description: "Lista de sesiones TerapiaC")]
    )]
    public function indexCognitiva(Request $request)
    {
        $query = TerapiaC::select(
                'terapiac.*',
                'residentes.nombresr',
                'residentes.apellidosr',
                'residentes.nomfund'
            )
            ->join('residentes', 'terapiac.idresidentes', '=', 'residentes.idresidentes');

        if ($request->filled('idresidentes')) {
            $query->where('terapiac.idresidentes', $request->idresidentes);
        }
        if ($request->filled('desde')) {
            $query->where('terapiac.fecha', '>=', $request->desde);
        }
        if ($request->filled('hasta')) {
            $query->where('terapiac.fecha', '<=', $request->hasta);
        }

        return response()->json(
            $query->orderBy('terapiac.fecha', 'desc')->get()
        );
    }

    #[OA\Post(
        path: "/api/terapias/cognitiva",
        summary: "Registrar sesión de terapia cognitivo-conductual",
        tags: ["Terapias"],
        security: [["bearerAuth" => []]],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            properties: [
                new OA\Property(property: "idresidentes",  type: "integer"),
                new OA\Property(property: "fecha",         type: "string", format: "date"),
                new OA\Property(property: "colider",       type: "string"),
                new OA\Property(property: "fallas",        type: "string"),
                new OA\Property(property: "observaciones", type: "string"),
                new OA\Property(property: "ayudas",        type: "string"),
            ]
        )),
        responses: [
            new OA\Response(response: "201", description: "Sesión registrada"),
            new OA\Response(response: "422", description: "Error de validación")
        ]
    )]
    public function storeCognitiva(Request $request)
    {
        $validated = $request->validate([
            'idresidentes'  => 'required|exists:residentes,idresidentes',
            'fecha'         => 'required|date',
            'colider'       => 'required|string|max:250',
            'fallas'        => 'nullable|string|max:1500',
            'observaciones' => 'nullable|string|max:1500',
            'ayudas'        => 'nullable|string|max:1500',
        ]);

        $terapia = TerapiaC::create($validated);

        AuditLog::log(
            "Registró terapia cognitiva para residente #{$validated['idresidentes']} — Fecha: {$validated['fecha']}",
            'TerapiaC',
            $terapia->idterapiac
        );

        return response()->json([
            'message'  => 'Sesión de terapia cognitiva registrada',
            'terapia'  => $terapia
        ], 201);
    }

    #[OA\Put(
        path: "/api/terapias/cognitiva/{id}",
        summary: "Actualizar sesión de terapia cognitivo-conductual",
        tags: ["Terapias"],
        security: [["bearerAuth" => []]],
        parameters: [new OA\Parameter(name: "id", in: "path", required: true, schema: new OA\Schema(type: "integer"))],
        responses: [new OA\Response(response: "200", description: "Sesión actualizada")]
    )]
    public function updateCognitiva(Request $request, $id)
    {
        $terapia = TerapiaC::findOrFail($id);

        $validated = $request->validate([
            'fecha'         => 'nullable|date',
            'colider'       => 'nullable|string|max:250',
            'fallas'        => 'nullable|string|max:1500',
            'observaciones' => 'nullable|string|max:1500',
            'ayudas'        => 'nullable|string|max:1500',
        ]);

        $terapia->update(array_filter($validated, fn($v) => !is_null($v)));

        AuditLog::log("Actualizó terapia cognitiva #{$id}", 'TerapiaC', $id);

        return response()->json(['message' => 'Terapia actualizada', 'terapia' => $terapia->fresh()]);
    }

    /* ═══════════════════════════════════════════════════════
     * TERAPIA ESPIRITUAL (terapiae)
     * Misma estructura que seguimientos: fecha, hora, resumen,
     * evaluacion, tecnicas, tarea, idresidentes, idusuarios
     * ═══════════════════════════════════════════════════════ */

    #[OA\Get(
        path: "/api/terapias/espiritual",
        summary: "Listar registros de terapia espiritual",
        tags: ["Terapias"],
        security: [["bearerAuth" => []]],
        responses: [new OA\Response(response: "200", description: "Lista de sesiones TerapiaE")]
    )]
    public function indexEspiritual(Request $request)
    {
        $query = TerapiaE::select(
                'terapiae.*',
                'residentes.nombresr',
                'residentes.apellidosr',
                'residentes.nomfund',
                DB::raw("CONCAT(usuarios.nombres, ' ', usuarios.apellidos) as orientador")
            )
            ->join('residentes', 'terapiae.idresidentes', '=', 'residentes.idresidentes')
            ->join('usuarios',   'terapiae.idusuarios',   '=', 'usuarios.idusuarios');

        if ($request->filled('idresidentes')) {
            $query->where('terapiae.idresidentes', $request->idresidentes);
        }
        if ($request->filled('desde')) {
            $query->where('terapiae.fecha', '>=', $request->desde);
        }
        if ($request->filled('hasta')) {
            $query->where('terapiae.fecha', '<=', $request->hasta);
        }

        return response()->json(
            $query->orderBy('terapiae.fecha', 'desc')->orderBy('terapiae.hora', 'desc')->get()
        );
    }

    #[OA\Post(
        path: "/api/terapias/espiritual",
        summary: "Registrar sesión de terapia espiritual",
        tags: ["Terapias"],
        security: [["bearerAuth" => []]],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            properties: [
                new OA\Property(property: "idresidentes", type: "integer"),
                new OA\Property(property: "idusuarios",   type: "integer"),
                new OA\Property(property: "fecha",        type: "string", format: "date"),
                new OA\Property(property: "hora",         type: "string"),
                new OA\Property(property: "resumen",      type: "string"),
                new OA\Property(property: "evaluacion",   type: "string"),
                new OA\Property(property: "tecnicas",     type: "string"),
                new OA\Property(property: "tarea",        type: "string"),
            ]
        )),
        responses: [
            new OA\Response(response: "201", description: "Sesión registrada"),
            new OA\Response(response: "422", description: "Error de validación")
        ]
    )]
    public function storeEspiritual(Request $request)
    {
        $validated = $request->validate([
            'idresidentes' => 'required|exists:residentes,idresidentes',
            'idusuarios'   => 'required|exists:usuarios,idusuarios',
            'fecha'        => 'required|date',
            'hora'         => 'required|date_format:H:i',
            'resumen'      => 'nullable|string|max:5000',
            'evaluacion'   => 'nullable|string|max:5000',
            'tecnicas'     => 'nullable|string|max:5000',
            'tarea'        => 'nullable|string|max:5000',
        ]);

        $terapia = TerapiaE::create($validated);

        AuditLog::log(
            "Registró terapia espiritual para residente #{$validated['idresidentes']} — Fecha: {$validated['fecha']}",
            'TerapiaE',
            $terapia->idterapiae
        );

        return response()->json([
            'message' => 'Sesión de terapia espiritual registrada',
            'terapia' => $terapia
        ], 201);
    }

    #[OA\Put(
        path: "/api/terapias/espiritual/{id}",
        summary: "Actualizar sesión de terapia espiritual",
        tags: ["Terapias"],
        security: [["bearerAuth" => []]],
        parameters: [new OA\Parameter(name: "id", in: "path", required: true, schema: new OA\Schema(type: "integer"))],
        responses: [new OA\Response(response: "200", description: "Sesión actualizada")]
    )]
    public function updateEspiritual(Request $request, $id)
    {
        $terapia = TerapiaE::findOrFail($id);

        $validated = $request->validate([
            'fecha'      => 'nullable|date',
            'hora'       => 'nullable|date_format:H:i',
            'resumen'    => 'nullable|string|max:5000',
            'evaluacion' => 'nullable|string|max:5000',
            'tecnicas'   => 'nullable|string|max:5000',
            'tarea'      => 'nullable|string|max:5000',
        ]);

        $terapia->update(array_filter($validated, fn($v) => !is_null($v)));

        AuditLog::log("Actualizó terapia espiritual #{$id}", 'TerapiaE', $id);

        return response()->json(['message' => 'Terapia espiritual actualizada', 'terapia' => $terapia->fresh()]);
    }
}
