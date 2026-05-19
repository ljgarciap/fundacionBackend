<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Bitacora;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

class BitacoraController extends Controller
{
    #[OA\Get(
        path: "/api/bitacora",
        summary: "Obtener bitácora completa de peticiones y respuestas HTTP",
        tags: ["Sistema"],
        security: [["bearerAuth" => []]],
        responses: [new OA\Response(response: "200", description: "Lista de logs de peticiones")]
    )]
    public function index(Request $request)
    {
        $query = Bitacora::with('user');

        // Optional filtering by search term (search in URL, Request, or Response)
        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function($q) use ($search) {
                $q->where('url', 'like', "%{$search}%")
                  ->orWhere('request_body', 'like', "%{$search}%")
                  ->orWhere('response_body', 'like', "%{$search}%")
                  ->orWhere('method', 'like', "%{$search}%");
            });
        }

        // Optional filtering by response status
        if ($request->filled('status')) {
            $query->where('response_status', $request->input('status'));
        }

        // Optional filtering by method
        if ($request->filled('method')) {
            $query->where('method', strtoupper($request->input('method')));
        }

        $logs = $query->orderBy('created_at', 'desc')
            ->paginate($request->input('per_page', 50));

        return response()->json($logs);
    }
}
