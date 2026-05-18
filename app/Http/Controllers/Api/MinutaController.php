<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Minuta;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

class MinutaController extends Controller
{
    #[OA\Get(
        path: "/api/minutas",
        summary: "Listar registros de la minuta de portería",
        tags: ["Minuta"],
        security: [["bearerAuth" => []]],
        responses: [new OA\Response(response: "200", description: "Lista paginada de minutas")]
    )]
    public function index(Request $request)
    {
        $search = $request->input('search');
        $query = Minuta::with('residente')->orderBy('fecha', 'desc')->orderBy('idminutas', 'desc');

        if ($search) {
            $query->where(function($q) use ($search) {
                $q->where('visitante', 'like', "%{$search}%")
                  ->orWhere('cedula', 'like', "%{$search}%")
                  ->orWhere('asunto', 'like', "%{$search}%");
            });
        }

        $minutas = $query->paginate(20);
        return response()->json($minutas);
    }

    #[OA\Post(
        path: "/api/minutas",
        summary: "Registrar una nueva visita en la minuta de portería",
        tags: ["Minuta"],
        security: [["bearerAuth" => []]],
        responses: [
            new OA\Response(response: "200", description: "Registro exitoso"),
            new OA\Response(response: "422", description: "Error de validación")
        ]
    )]
    public function store(Request $request)
    {
        $validated = $request->validate([
            'fecha' => 'nullable|date',
            'visitante' => 'required|string|max:500',
            'cedula' => 'required|string|max:45',
            'asunto' => 'required|string|max:1500',
            'idresidentes' => 'required|exists:residentes,idresidentes'
        ]);

        if (empty($validated['fecha'])) {
            $validated['fecha'] = date('Y-m-d');
        }

        $minuta = Minuta::create($validated);

        // Registrar en bitácora de auditoría
        AuditLog::log('REGISTRO_PORTERIA', 'Minuta', $minuta->idminutas, [
            'visitante' => $validated['visitante'],
            'cedula' => $validated['cedula'],
            'idresidentes' => $validated['idresidentes']
        ]);

        return response()->json([
            'message' => 'Visita registrada en portería correctamente',
            'minuta' => $minuta
        ]);
    }

    #[OA\Get(
        path: "/api/minutas/visitantes",
        summary: "Obtener lista de visitantes registrados para autocompletado",
        tags: ["Minuta"],
        security: [["bearerAuth" => []]],
        responses: [new OA\Response(response: "200", description: "Lista de visitantes únicos")]
    )]
    public function visitantesList()
    {
        $visitantes = Minuta::select('visitante', 'cedula')
            ->distinct()
            ->orderBy('visitante', 'asc')
            ->get();

        return response()->json($visitantes);
    }
}
