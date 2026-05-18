<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Proveedor;
use OpenApi\Attributes as OA;

class ProveedorController extends Controller
{
    #[OA\Get(
        path: "/api/proveedores",
        summary: "Obtener lista de proveedores",
        tags: ["Proveedores"],
        security: [["bearerAuth" => []]],
        responses: [new OA\Response(response: "200", description: "Lista de proveedores")]
    )]
    public function index()
    {
        $proveedores = Proveedor::orderBy('nombre', 'asc')->get();
        return response()->json($proveedores);
    }

    #[OA\Post(
        path: "/api/proveedores",
        summary: "Crear un nuevo proveedor",
        tags: ["Proveedores"],
        security: [["bearerAuth" => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: "nombre", type: "string")
                ]
            )
        ),
        responses: [
            new OA\Response(response: "201", description: "Proveedor creado"),
            new OA\Response(response: "422", description: "Error de validación")
        ]
    )]
    public function store(Request $request)
    {
        $validated = $request->validate([
            'nombre' => 'required|string|max:150|unique:proveedores,nombre'
        ]);

        $proveedor = Proveedor::create([
            'nombre' => $validated['nombre'],
            'estado' => 1
        ]);

        return response()->json($proveedor, 201);
    }

    #[OA\Put(
        path: "/api/proveedores/{id}",
        summary: "Actualizar un proveedor",
        tags: ["Proveedores"],
        security: [["bearerAuth" => []]],
        parameters: [new OA\Parameter(name: "id", in: "path", required: true, schema: new OA\Schema(type: "integer"))],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: "nombre", type: "string"),
                    new OA\Property(property: "estado", type: "integer")
                ]
            )
        ),
        responses: [
            new OA\Response(response: "200", description: "Proveedor actualizado"),
            new OA\Response(response: "404", description: "Proveedor no encontrado")
        ]
    )]
    public function update(Request $request, $id)
    {
        $proveedor = Proveedor::findOrFail($id);

        $validated = $request->validate([
            'nombre' => 'required|string|max:150|unique:proveedores,nombre,' . $id . ',idproveedores',
            'estado' => 'required|integer|in:0,1'
        ]);

        $proveedor->update([
            'nombre' => $validated['nombre'],
            'estado' => $validated['estado']
        ]);

        return response()->json($proveedor);
    }

    #[OA\Delete(
        path: "/api/proveedores/{id}",
        summary: "Desactivar/Eliminar un proveedor",
        tags: ["Proveedores"],
        security: [["bearerAuth" => []]],
        parameters: [new OA\Parameter(name: "id", in: "path", required: true, schema: new OA\Schema(type: "integer"))],
        responses: [
            new OA\Response(response: "200", description: "Proveedor desactivado"),
            new OA\Response(response: "404", description: "Proveedor no encontrado")
        ]
    )]
    public function destroy($id)
    {
        $proveedor = Proveedor::findOrFail($id);
        $proveedor->update(['estado' => 0]);

        return response()->json(['message' => 'Proveedor desactivado con éxito']);
    }
}
