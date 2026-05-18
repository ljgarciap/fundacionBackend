<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Practicante;
use App\Models\AuditLog;
use OpenApi\Attributes as OA;

class PracticanteController extends Controller
{
    #[OA\Get(
        path: "/api/practicantes",
        summary: "Listar todos los practicantes registrados",
        tags: ["Practicantes"],
        security: [["bearerAuth" => []]],
        responses: [new OA\Response(response: "200", description: "Lista de practicantes")]
    )]
    public function index()
    {
        $practicantes = Practicante::orderBy('nombresp', 'asc')->get();
        return response()->json($practicantes);
    }

    #[OA\Post(
        path: "/api/practicantes",
        summary: "Registrar un nuevo practicante de psicología",
        tags: ["Practicantes"],
        security: [["bearerAuth" => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: "documentop", type: "string"),
                    new OA\Property(property: "nombresp", type: "string"),
                    new OA\Property(property: "apellidosp", type: "string"),
                    new OA\Property(property: "telefono", type: "string"),
                    new OA\Property(property: "email", type: "string"),
                    new OA\Property(property: "eps", type: "string"),
                    new OA\Property(property: "universidad", type: "string"),
                    new OA\Property(property: "carrera", type: "string"),
                    new OA\Property(property: "semestre", type: "string"),
                    new OA\Property(property: "fechanacimiento", type: "string", format: "date"),
                ]
            )
        ),
        responses: [
            new OA\Response(response: "201", description: "Practicante creado"),
            new OA\Response(response: "422", description: "Error de validación")
        ]
    )]
    public function store(Request $request)
    {
        $validated = $request->validate([
            'documentop'      => 'required|string|max:20|unique:practicantes,documentop',
            'nombresp'        => 'required|string|max:100',
            'apellidosp'      => 'required|string|max:100',
            'telefono'        => 'nullable|string|max:20',
            'email'           => 'nullable|email|max:150',
            'eps'             => 'nullable|string|max:100',
            'universidad'     => 'nullable|string|max:200',
            'carrera'         => 'nullable|string|max:100',
            'semestre'        => 'nullable|string|max:10',
            'fechanacimiento' => 'nullable|date',
        ]);

        $practicante = Practicante::create(array_merge($validated, ['estado' => 'A']));

        AuditLog::log(
            "Registró nuevo practicante: {$practicante->nombresp} {$practicante->apellidosp}",
            'Practicante',
            $practicante->idpracticantes
        );

        return response()->json([
            'message'     => 'Practicante registrado correctamente',
            'practicante' => $practicante
        ], 201);
    }

    #[OA\Patch(
        path: "/api/practicantes/{id}/estado",
        summary: "Activar o desactivar un practicante",
        tags: ["Practicantes"],
        security: [["bearerAuth" => []]],
        parameters: [new OA\Parameter(name: "id", in: "path", required: true, schema: new OA\Schema(type: "integer"))],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [new OA\Property(property: "estado", type: "string", enum: ["A", "I"])]
            )
        ),
        responses: [new OA\Response(response: "200", description: "Estado actualizado")]
    )]
    public function updateEstado(Request $request, $id)
    {
        $practicante = Practicante::findOrFail($id);
        $request->validate(['estado' => 'required|in:A,I']);

        $practicante->update(['estado' => $request->estado]);

        $accion = $request->estado === 'A' ? 'activó' : 'desactivó';
        AuditLog::log(
            "Se {$accion} el practicante: {$practicante->nombresp} {$practicante->apellidosp}",
            'Practicante',
            $practicante->idpracticantes
        );

        return response()->json([
            'message'     => "Practicante {$accion} correctamente",
            'practicante' => $practicante
        ]);
    }
}
