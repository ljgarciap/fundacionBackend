<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Concepto;
use App\Models\AuditLog;
use Illuminate\Support\Facades\DB;
use OpenApi\Attributes as OA;

class ConceptoController extends Controller
{
    #[OA\Get(
        path: "/api/conceptos",
        summary: "Listar todos los conceptos contables",
        tags: ["Conceptos"],
        security: [["bearerAuth" => []]],
        responses: [new OA\Response(response: "200", description: "Lista de conceptos contables")]
    )]
    public function index()
    {
        $conceptos = Concepto::orderBy('nombre', 'asc')->get();
        return response()->json($conceptos);
    }

    #[OA\Post(
        path: "/api/conceptos",
        summary: "Crear un nuevo concepto contable",
        tags: ["Conceptos"],
        security: [["bearerAuth" => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [new OA\Property(property: "nombre", type: "string")]
            )
        ),
        responses: [
            new OA\Response(response: "201", description: "Concepto creado"),
            new OA\Response(response: "422", description: "Error de validación")
        ]
    )]
    public function store(Request $request)
    {
        $validated = $request->validate([
            'nombre' => 'required|string|max:45|unique:conceptos,nombre'
        ]);

        $concepto = Concepto::create([
            'nombre' => strtoupper(trim($validated['nombre']))
        ]);

        AuditLog::log(
            "Creó concepto contable: {$concepto->nombre}",
            'Concepto',
            $concepto->idconceptos
        );

        return response()->json([
            'message'   => 'Concepto creado correctamente',
            'concepto'  => $concepto
        ], 201);
    }

    #[OA\Put(
        path: "/api/conceptos/{id}",
        summary: "Actualizar el nombre de un concepto contable",
        tags: ["Conceptos"],
        security: [["bearerAuth" => []]],
        parameters: [new OA\Parameter(name: "id", in: "path", required: true, schema: new OA\Schema(type: "integer"))],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [new OA\Property(property: "nombre", type: "string")]
            )
        ),
        responses: [
            new OA\Response(response: "200", description: "Concepto actualizado"),
            new OA\Response(response: "422", description: "Error de validación")
        ]
    )]
    public function update(Request $request, $id)
    {
        $concepto = Concepto::findOrFail($id);

        $validated = $request->validate([
            'nombre' => "required|string|max:45|unique:conceptos,nombre,{$id},idconceptos"
        ]);

        $nombreAnterior = $concepto->nombre;
        $concepto->update(['nombre' => strtoupper(trim($validated['nombre']))]);

        AuditLog::log(
            "Renombró concepto: '{$nombreAnterior}' → '{$concepto->nombre}'",
            'Concepto',
            $concepto->idconceptos
        );

        return response()->json([
            'message'  => 'Concepto actualizado correctamente',
            'concepto' => $concepto
        ]);
    }

    #[OA\Delete(
        path: "/api/conceptos/{id}",
        summary: "Eliminar un concepto contable (si no tiene asientos asociados)",
        tags: ["Conceptos"],
        security: [["bearerAuth" => []]],
        parameters: [new OA\Parameter(name: "id", in: "path", required: true, schema: new OA\Schema(type: "integer"))],
        responses: [
            new OA\Response(response: "200", description: "Concepto eliminado"),
            new OA\Response(response: "409", description: "Concepto en uso — no se puede eliminar")
        ]
    )]
    public function destroy($id)
    {
        $concepto = Concepto::findOrFail($id);

        // Proteger conceptos que ya tienen asientos asociados
        $enUso = DB::table('asientos')->where('concepto', $concepto->nombre)->count();
        if ($enUso > 0) {
            return response()->json([
                'message' => "No se puede eliminar: el concepto '{$concepto->nombre}' está asociado a {$enUso} asiento(s) contable(s)."
            ], 409);
        }

        $nombre = $concepto->nombre;
        $concepto->delete();

        AuditLog::log("Eliminó concepto contable: '{$nombre}'", 'Concepto', $id);

        return response()->json(['message' => "Concepto '{$nombre}' eliminado correctamente"]);
    }

    #[OA\Get(
        path: "/api/tipologias",
        summary: "Listar tipologías (Entrada / Salida)",
        tags: ["Conceptos"],
        security: [["bearerAuth" => []]],
        responses: [new OA\Response(response: "200", description: "Lista de tipologías contables")]
    )]
    public function tipologias()
    {
        $tipologias = DB::table('tipologia')->orderBy('idtipologia')->get();
        return response()->json($tipologias);
    }
}
