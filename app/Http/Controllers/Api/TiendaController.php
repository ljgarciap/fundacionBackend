<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Producto;
use Illuminate\Support\Facades\DB;

use OpenApi\Attributes as OA;

class TiendaController extends Controller
{
    #[OA\Get(
        path: "/api/tienda/inventario",
        summary: "Listar inventario de tienda",
        tags: ["Tienda"],
        security: [["bearerAuth" => []]],
        responses: [new OA\Response(response: "200", description: "Inventario actual")]
    )]
    public function inventory()
    {
        $products = DB::table('productos')
            ->join('proveedores', 'productos.idproveedores', '=', 'proveedores.idproveedores')
            ->select(
                'productos.*',
                'proveedores.nombre as proveedor_nombre',
                DB::raw('(SELECT COALESCE(SUM(cantidad), 0) FROM detallepedido WHERE idproductos = productos.idproductos) as total_comprado'),
                DB::raw('(SELECT COALESCE(SUM(cantidad), 0) FROM detalleventa WHERE idproductos = productos.idproductos) as total_vendido')
            )
            ->where('productos.estado', '1')
            ->where('proveedores.estado', '1')
            ->get();

        $products = $products->map(function($p) {
            $p->stock = $p->total_comprado - $p->total_vendido;
            return $p;
        });

        return response()->json($products);
    }

    #[OA\Get(
        path: "/api/tienda/residentes",
        summary: "Listar residentes con su saldo de tienda",
        tags: ["Tienda"],
        security: [["bearerAuth" => []]],
        responses: [new OA\Response(response: "200", description: "Lista de residentes y saldos")]
    )]
    public function residentsWithBalance()
    {
        $residents = DB::table('residentes')
            ->where('estado', 'A')
            ->get(['idresidentes', 'nombresr', 'apellidosr']);

        $data = $residents->map(function($r) {
            $balance = DB::table('tienda')
                ->where('idresidentes', $r->idresidentes)
                ->select(DB::raw('SUM(valorentrada) - SUM(valorsalida) as balance'))
                ->first();
            
            $r->tienda_balance = $balance->balance ?? 0;
            return $r;
        });

        return response()->json($data);
    }

    #[OA\Post(
        path: "/api/tienda/venta",
        summary: "Procesar una venta en tienda",
        tags: ["Tienda"],
        security: [["bearerAuth" => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: "idresidentes", type: "integer"),
                    new OA\Property(property: "items", type: "array", items: new OA\Items(
                        properties: [
                            new OA\Property(property: "idproductos", type: "integer"),
                            new OA\Property(property: "cantidad", type: "integer"),
                            new OA\Property(property: "precio", type: "number")
                        ]
                    ))
                ]
            )
        ),
        responses: [new OA\Response(response: "200", description: "Venta procesada")]
    )]
    public function storeSale(Request $request)
    {
        $validated = $request->validate([
            'idresidentes' => 'required|exists:residentes,idresidentes',
            'items' => 'required|array',
            'items.*.idproductos' => 'required|exists:productos,idproductos',
            'items.*.cantidad' => 'required|integer|min:1',
            'items.*.precio' => 'required|numeric'
        ]);

        // Validar stock disponible ANTES de tocar la base — venta atómica,
        // si un solo ítem no tiene stock suficiente se rechaza el carrito
        // completo (hallazgo QA 2026-09-05: el endpoint insertaba la venta
        // sin chequear stock en ningún punto, permitiendo vender en negativo
        // pese a que consolidado.md documenta "validar stock" como parte del
        // proceso ya implementado).
        foreach ($validated['items'] as $item) {
            $comprado = DB::table('detallepedido')->where('idproductos', $item['idproductos'])->sum('cantidad');
            $vendido = DB::table('detalleventa')->where('idproductos', $item['idproductos'])->sum('cantidad');
            $stockDisponible = $comprado - $vendido;

            if ($item['cantidad'] > $stockDisponible) {
                $producto = DB::table('productos')->where('idproductos', $item['idproductos'])->first();
                return response()->json([
                    'message' => 'Stock insuficiente para ' . ($producto->detalle ?? 'el producto #' . $item['idproductos']) . " (disponible: {$stockDisponible}, solicitado: {$item['cantidad']})"
                ], 422);
            }
        }

        return DB::transaction(function() use ($validated) {
            $total = 0;
            foreach ($validated['items'] as $item) {
                $total += $item['cantidad'] * $item['precio'];
            }

            // 1. Create Venta
            $idventa = DB::table('venta')->insertGetId([
                'fecha' => now()->toDateString(),
                'valor' => $total,
                'idresidentes' => $validated['idresidentes'],
                'idusuarios' => auth()->id()
            ]);

            // 2. Create DetalleVenta
            foreach ($validated['items'] as $item) {
                DB::table('detalleventa')->insert([
                    'cantidad' => $item['cantidad'],
                    'valor' => $item['cantidad'] * $item['precio'],
                    'idproductos' => $item['idproductos'],
                    'idventa' => $idventa
                ]);
            }

            // 3. Update Tienda balance (salida)
            DB::table('tienda')->insert([
                'fecha' => now()->toDateString(),
                'valorentrada' => 0,
                'valorsalida' => $total,
                'idresidentes' => $validated['idresidentes'],
                'idusuarios' => auth()->id(),
                'comentario' => 'Venta Tienda #' . $idventa
            ]);

            return response()->json([
                'message' => 'Venta procesada con éxito',
                'idventa' => $idventa
            ]);
        });
    }
}
