<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Pedido;
use App\Models\DetallePedido;
use App\Models\Proveedor;
use App\Models\PagoProveedor;
use App\Models\AuditLog;
use Illuminate\Support\Facades\DB;
use OpenApi\Attributes as OA;

class PedidoController extends Controller
{
    #[OA\Get(
        path: "/api/pedidos",
        summary: "Obtener lista de pedidos de compra",
        tags: ["Pedidos"],
        security: [["bearerAuth" => []]],
        parameters: [
            new OA\Parameter(name: "search", in: "query", required: false, schema: new OA\Schema(type: "string")),
            new OA\Parameter(name: "start_date", in: "query", required: false, schema: new OA\Schema(type: "string")),
            new OA\Parameter(name: "end_date", in: "query", required: false, schema: new OA\Schema(type: "string")),
            new OA\Parameter(name: "idproveedores", in: "query", required: false, schema: new OA\Schema(type: "integer")),
            new OA\Parameter(name: "page", in: "query", required: false, schema: new OA\Schema(type: "integer"))
        ],
        responses: [new OA\Response(response: "200", description: "Historial de compras paginado")]
    )]
    public function index(Request $request)
    {
        $query = Pedido::with('proveedor');

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function($q) use ($search) {
                $q->where('documento', 'like', "%{$search}%")
                  ->orWhereHas('proveedor', function($qp) use ($search) {
                      $qp->where('nombre', 'like', "%{$search}%");
                  });
            });
        }

        if ($request->filled('start_date')) {
            $query->where('fecha', '>=', $request->input('start_date'));
        }

        if ($request->filled('end_date')) {
            $query->where('fecha', '<=', $request->input('end_date'));
        }

        if ($request->filled('idproveedores')) {
            $query->where('idproveedores', $request->input('idproveedores'));
        }

        $pedidos = $query->orderBy('fecha', 'desc')
                         ->orderBy('idpedidos', 'desc')
                         ->paginate(15);

        return response()->json($pedidos);
    }

    #[OA\Post(
        path: "/api/pedidos",
        summary: "Crear una nueva factura de compra (Borrador)",
        tags: ["Pedidos"],
        security: [["bearerAuth" => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: "fecha", type: "string", format: "date"),
                    new OA\Property(property: "documento", type: "string"),
                    new OA\Property(property: "idproveedores", type: "integer"),
                    new OA\Property(property: "valor", type: "number"),
                    new OA\Property(property: "observaciones", type: "string")
                ]
            )
        ),
        responses: [
            new OA\Response(response: "201", description: "Factura borrador iniciada"),
            new OA\Response(response: "422", description: "Error de validación")
        ]
    )]
    public function store(Request $request)
    {
        $validated = $request->validate([
            'fecha' => 'required|date',
            'documento' => 'required|string|max:50',
            'idproveedores' => 'required|exists:proveedores,idproveedores',
            'valor' => 'required|numeric|min:0',
            'observaciones' => 'nullable|string|max:500'
        ]);

        $pedido = Pedido::create([
            'fecha' => $validated['fecha'],
            'documento' => $validated['documento'],
            'valor' => $validated['valor'],
            'observaciones' => $validated['observaciones'] ?? '',
            'idproveedores' => $validated['idproveedores']
        ]);

        return response()->json($pedido, 201);
    }

    #[OA\Get(
        path: "/api/pedidos/{id}",
        summary: "Ver el detalle de una compra",
        tags: ["Pedidos"],
        security: [["bearerAuth" => []]],
        parameters: [new OA\Parameter(name: "id", in: "path", required: true, schema: new OA\Schema(type: "integer"))],
        responses: [
            new OA\Response(response: "200", description: "Detalle de compra e ítems"),
            new OA\Response(response: "404", description: "Compra no encontrada")
        ]
    )]
    public function show($id)
    {
        $pedido = Pedido::with(['proveedor', 'items.producto'])->findOrFail($id);
        return response()->json($pedido);
    }

    #[OA\Post(
        path: "/api/pedidos/{id}/items",
        summary: "Añadir producto a la factura de compra",
        tags: ["Pedidos"],
        security: [["bearerAuth" => []]],
        parameters: [new OA\Parameter(name: "id", in: "path", required: true, schema: new OA\Schema(type: "integer"))],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: "idproductos", type: "integer"),
                    new OA\Property(property: "cantidad", type: "integer"),
                    new OA\Property(property: "valor", type: "number")
                ]
            )
        ),
        responses: [
            new OA\Response(response: "201", description: "Producto añadido con éxito"),
            new OA\Response(response: "422", description: "Error de validación")
        ]
    )]
    public function addItem(Request $request, $id)
    {
        $pedido = Pedido::findOrFail($id);

        $validated = $request->validate([
            'idproductos' => 'required|exists:productos,idproductos',
            'cantidad' => 'required|integer|min:1',
            'valor' => 'required|numeric|min:0'
        ]);

        $item = DetallePedido::create([
            'idproductos' => $validated['idproductos'],
            'cantidad' => $validated['cantidad'],
            'valor' => $validated['valor'],
            'idpedidos' => $pedido->idpedidos
        ]);

        // Recalculate estimated value to match sum of items automatically
        $totalCost = DetallePedido::where('idpedidos', $pedido->idpedidos)->sum(DB::raw('cantidad * valor'));
        $pedido->update(['valor' => $totalCost]);

        return response()->json($item, 201);
    }

    #[OA\Delete(
        path: "/api/pedidos/{id}/items/{itemId}",
        summary: "Eliminar producto de la factura de compra",
        tags: ["Pedidos"],
        security: [["bearerAuth" => []]],
        parameters: [
            new OA\Parameter(name: "id", in: "path", required: true, schema: new OA\Schema(type: "integer")),
            new OA\Parameter(name: "itemId", in: "path", required: true, schema: new OA\Schema(type: "integer"))
        ],
        responses: [
            new OA\Response(response: "200", description: "Producto eliminado"),
            new OA\Response(response: "404", description: "Producto no encontrado")
        ]
    )]
    public function removeItem($id, $itemId)
    {
        $pedido = Pedido::findOrFail($id);
        $item = DetallePedido::where('idpedidos', $pedido->idpedidos)
                             ->where('iddetallepedido', $itemId)
                             ->firstOrFail();

        $item->delete();

        // Recalculate estimated value
        $totalCost = DetallePedido::where('idpedidos', $pedido->idpedidos)->sum(DB::raw('cantidad * valor'));
        $pedido->update(['valor' => $totalCost]);

        return response()->json(['message' => 'Producto eliminado con éxito']);
    }

    #[OA\Post(
        path: "/api/pedidos/{id}/finalizar",
        summary: "Finalizar y pagar factura de compra",
        tags: ["Pedidos"],
        security: [["bearerAuth" => []]],
        parameters: [new OA\Parameter(name: "id", in: "path", required: true, schema: new OA\Schema(type: "integer"))],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: "channel", type: "string", enum: ["colombia", "colpatria", "efectivo"]),
                    new OA\Property(property: "fecha", type: "string", format: "date")
                ]
            )
        ),
        responses: [
            new OA\Response(response: "200", description: "Factura finalizada y pagada con éxito"),
            new OA\Response(response: "422", description: "Error de validación")
        ]
    )]
    public function finalize(Request $request, $id)
    {
        $pedido = Pedido::with('proveedor')->findOrFail($id);

        $validated = $request->validate([
            'channel' => 'required|string|in:colombia,colpatria,efectivo',
            'fecha' => 'required|date'
        ]);

        return DB::transaction(function() use ($pedido, $validated) {
            $totalCost = DetallePedido::where('idpedidos', $pedido->idpedidos)->sum(DB::raw('cantidad * valor'));

            // 1. Insert into pagos table (legacy credit entry)
            DB::table('pagos')->insert([
                'fechaabono' => $validated['fecha'],
                'valorpago' => 0, // Entrada = 0
                'abono' => $totalCost, // Salida = totalCost
                'idpedidos' => $pedido->idpedidos
            ]);

            // 2. Insert into pagoproveedores table to keep balance
            PagoProveedor::create([
                'fecha' => $validated['fecha'],
                'valorentrada' => 0,
                'valorsalida' => $totalCost,
                'observaciones' => "Compra Factura #{$pedido->documento}",
                'idproveedores' => $pedido->idproveedores
            ]);

            // 3. Create accounting seat in asientos
            $observacion = "{$pedido->proveedor->nombre} {$pedido->documento}";
            $idasiento = DB::table('asientos')->insertGetId([
                'fecha' => $validated['fecha'],
                'concepto' => 'Pedido',
                'detalle' => $observacion,
                'idtipologia' => 2 // 2 = Salida / Egresos
            ]);

            // 4. Register payment in the selected financial channel and execute chronological cascade recalculation
            $channel = $validated['channel'];
            $channelTable = $channel === 'efectivo' ? 'efectivorobert' : $channel;
            $primaryKey = "id{$channelTable}";

            // Find last balance chronologically prior to this transaction date
            $prevTrans = DB::table($channelTable)
                ->where('fecha', '<', $validated['fecha'])
                ->orWhere(function($query) use ($validated, $primaryKey) {
                    $query->where('fecha', '=', $validated['fecha']);
                })
                ->orderBy('fecha', 'desc')
                ->orderBy($primaryKey, 'desc')
                ->first();

            $baseAcumulado = $prevTrans ? $prevTrans->acumulado : 0;

            // Insert new transaction
            $newId = DB::table($channelTable)->insertGetId([
                'fecha' => $validated['fecha'],
                'concepto' => "Pago Proveedor {$observacion}",
                'valorentrada' => 0,
                'valorsalida' => $totalCost,
                'acumulado' => $baseAcumulado - $totalCost
            ]);

            // Recalculate subsequent records chronologically in cascade
            $subsequent = DB::table($channelTable)
                ->where('fecha', '>', $validated['fecha'])
                ->orWhere(function($query) use ($validated, $newId, $primaryKey) {
                    $query->where('fecha', '=', $validated['fecha'])
                          ->where($primaryKey, '>', $newId);
                })
                ->orderBy('fecha', 'asc')
                ->orderBy($primaryKey, 'asc')
                ->get();

            $currentAcumulado = $baseAcumulado - $totalCost;
            foreach ($subsequent as $trans) {
                $currentAcumulado = $currentAcumulado + $trans->valorentrada - $trans->valorsalida;
                DB::table($channelTable)
                    ->where($primaryKey, $trans->{$primaryKey})
                    ->update(['acumulado' => $currentAcumulado]);
            }

            // 5. Update final valor in pedidos
            $pedido->update(['valor' => $totalCost]);

            // 6. Register Audit trail
            AuditLog::log(
                "Finalizó y Pagó Factura Compra #{$pedido->documento} por valor total de $" . number_of_format_legacy($totalCost),
                'Pedido',
                $pedido->idpedidos
            );

            return response()->json([
                'message' => 'Factura de compra finalizada y pagada con éxito',
                'total' => $totalCost
            ]);
        });
    }
}

// Auxiliar function matching system legacy log format
if (!function_exists('number_of_format_legacy')) {
    function number_of_format_legacy($val) {
        return number_format($val, 2, ',', '.');
    }
}
