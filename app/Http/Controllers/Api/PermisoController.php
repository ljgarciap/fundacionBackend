<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Permiso;
use App\Models\Residente;
use App\Models\AuditLog;
use Illuminate\Support\Facades\DB;
use OpenApi\Attributes as OA;

class PermisoController extends Controller
{
    #[OA\Get(
        path: "/api/permisos",
        summary: "Listar historial de salidas de todos los residentes activos",
        tags: ["Permisos"],
        security: [["bearerAuth" => []]],
        parameters: [
            new OA\Parameter(name: "idresidentes", in: "query", required: false, schema: new OA\Schema(type: "integer")),
            new OA\Parameter(name: "desde", in: "query", required: false, schema: new OA\Schema(type: "string", format: "date")),
            new OA\Parameter(name: "hasta", in: "query", required: false, schema: new OA\Schema(type: "string", format: "date")),
        ],
        responses: [new OA\Response(response: "200", description: "Historial de salidas / permisos")]
    )]
    public function index(Request $request)
    {
        $query = Permiso::select(
                'permisos.*',
                'residentes.nombresr',
                'residentes.apellidosr',
                'residentes.estado',
                'residentes.nomfund'
            )
            ->join('residentes', 'permisos.idresidentes', '=', 'residentes.idresidentes');

        if ($request->filled('idresidentes')) {
            $query->where('permisos.idresidentes', $request->idresidentes);
        }

        if ($request->filled('desde')) {
            $query->where('permisos.fechasalida', '>=', $request->desde);
        }

        if ($request->filled('hasta')) {
            $query->where('permisos.fechasalida', '<=', $request->hasta);
        }

        $permisos = $query->orderBy('permisos.fechasalida', 'desc')->get();

        return response()->json($permisos);
    }

    #[OA\Post(
        path: "/api/permisos",
        summary: "Registrar una nueva salida / permiso de residente",
        tags: ["Permisos"],
        security: [["bearerAuth" => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: "idresidentes", type: "integer"),
                    new OA\Property(property: "motivo", type: "string"),
                    new OA\Property(property: "fechasalida", type: "string", format: "date"),
                    new OA\Property(property: "fechaingreso", type: "string", format: "date"),
                    new OA\Property(property: "observaciones", type: "string"),
                ]
            )
        ),
        responses: [
            new OA\Response(response: "201", description: "Salida registrada"),
            new OA\Response(response: "422", description: "Error de validación")
        ]
    )]
    public function store(Request $request)
    {
        $validated = $request->validate([
            'idresidentes' => 'required|exists:residentes,idresidentes',
            'motivo'       => 'required|string|max:2500',
            'fechasalida'  => 'required|date',
            'fechaingreso' => 'nullable|date|after_or_equal:fechasalida',
            'observaciones'=> 'nullable|string|max:2500',
        ]);

        $residente = Residente::findOrFail($validated['idresidentes']);

        $permiso = Permiso::create([
            'idresidentes' => $validated['idresidentes'],
            'motivo'       => $validated['motivo'],
            'fechasalida'  => $validated['fechasalida'],
            'fechaingreso' => $validated['fechaingreso'] ?? '0000-00-00',
            'observaciones'=> $validated['observaciones'] ?? '.',
        ]);

        AuditLog::log(
            "Registró salida de '{$residente->nombresr} {$residente->apellidosr}' — Motivo: {$permiso->motivo}",
            'Permiso',
            $permiso->idpermisos
        );

        return response()->json([
            'message' => 'Salida registrada correctamente',
            'permiso' => $permiso
        ], 201);
    }

    #[OA\Put(
        path: "/api/permisos/{id}",
        summary: "Actualizar un permiso de salida (registrar retorno u observaciones)",
        tags: ["Permisos"],
        security: [["bearerAuth" => []]],
        parameters: [new OA\Parameter(name: "id", in: "path", required: true, schema: new OA\Schema(type: "integer"))],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: "fechaingreso", type: "string", format: "date"),
                    new OA\Property(property: "motivo", type: "string"),
                    new OA\Property(property: "observaciones", type: "string"),
                ]
            )
        ),
        responses: [
            new OA\Response(response: "200", description: "Permiso actualizado"),
            new OA\Response(response: "404", description: "Permiso no encontrado")
        ]
    )]
    public function update(Request $request, $id)
    {
        $permiso = Permiso::with('residente')->findOrFail($id);

        $validated = $request->validate([
            'fechaingreso'  => 'nullable|date',
            'motivo'        => 'nullable|string|max:2500',
            'observaciones' => 'nullable|string|max:2500',
        ]);

        $permiso->update(array_filter($validated, fn($v) => !is_null($v)));

        AuditLog::log(
            "Actualizó permiso de '{$permiso->residente->nombresr} {$permiso->residente->apellidosr}'",
            'Permiso',
            $permiso->idpermisos
        );

        return response()->json([
            'message' => 'Permiso actualizado correctamente',
            'permiso' => $permiso->fresh()
        ]);
    }

    #[OA\Get(
        path: "/api/permisos/stats",
        summary: "Estadísticas de salidas: activos fuera, retornados, pendientes",
        tags: ["Permisos"],
        security: [["bearerAuth" => []]],
        responses: [new OA\Response(response: "200", description: "Estadísticas de salidas")]
    )]
    public function stats()
    {
        $total   = Permiso::count();
        $fuera   = Permiso::where('fechaingreso', '0000-00-00')
                          ->orWhereNull('fechaingreso')
                          ->count();
        $retorno = $total - $fuera;

        // Residentes con al menos 1 salida sin retorno (actualmente fuera)
        $residentesFuera = DB::table('permisos')
            ->join('residentes', 'permisos.idresidentes', '=', 'residentes.idresidentes')
            ->where(function($q) {
                $q->where('permisos.fechaingreso', '0000-00-00')
                  ->orWhereNull('permisos.fechaingreso');
            })
            ->select('residentes.nombresr', 'residentes.apellidosr', 'permisos.fechasalida', 'permisos.motivo')
            ->orderBy('permisos.fechasalida', 'desc')
            ->get();

        return response()->json([
            'total'           => $total,
            'fuera'           => $fuera,
            'retorno'         => $retorno,
            'residentes_fuera'=> $residentesFuera,
        ]);
    }
}
