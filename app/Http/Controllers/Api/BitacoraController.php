<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

class BitacoraController extends Controller
{
    #[OA\Get(
        path: "/api/bitacora",
        summary: "Obtener bitácora de movimientos (Audit Log)",
        tags: ["Sistema"],
        security: [["bearerAuth" => []]],
        responses: [new OA\Response(response: "200", description: "Lista de logs")]
    )]
    public function index(Request $request)
    {
        $logs = AuditLog::with('user')
            ->orderBy('created_at', 'desc')
            ->paginate(50);

        return response()->json($logs);
    }
}
