<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Uniforme;
use App\Models\AbonoUniforme;
use App\Models\AuditLog;
use Illuminate\Support\Facades\DB;
use OpenApi\Attributes as OA;

class UniformeController extends Controller
{
    #[OA\Get(
        path: "/api/uniformes",
        summary: "Obtener lista de control de uniformes de residentes",
        tags: ["Uniformes"],
        security: [["bearerAuth" => []]],
        responses: [new OA\Response(response: "200", description: "Lista de uniformes")]
    )]
    public function index()
    {
        $abonosSubquery = DB::table('abonouniformes')
            ->select('iduniformes', DB::raw('COALESCE(SUM(abono), 0) as total_abonado'))
            ->groupBy('iduniformes');

        $uniformes = Uniforme::select(
            'uniformes.*',
            'residentes.nombresr',
            'residentes.apellidosr',
            'residentes.estado',
            DB::raw('COALESCE(abonos_sum.total_abonado, 0) as total_abonado'),
            DB::raw('uniformes.valorcobro - COALESCE(abonos_sum.total_abonado, 0) as saldo')
        )
        ->join('residentes', 'uniformes.idresidentes', '=', 'residentes.idresidentes')
        ->leftJoinSub($abonosSubquery, 'abonos_sum', 'uniformes.iduniformes', '=', 'abonos_sum.iduniformes')
        ->whereIn('residentes.estado', ['A', 'E'])
        ->get();

        return response()->json($uniformes);
    }

    #[OA\Get(
        path: "/api/uniformes/{id}",
        summary: "Obtener detalle y abonos de uniforme",
        tags: ["Uniformes"],
        security: [["bearerAuth" => []]],
        parameters: [new OA\Parameter(name: "id", in: "path", required: true, schema: new OA\Schema(type: "integer"))],
        responses: [
            new OA\Response(response: "200", description: "Detalle del uniforme"),
            new OA\Response(response: "404", description: "Uniforme no encontrado")
        ]
    )]
    public function show($id)
    {
        $uniforme = Uniforme::with(['residente', 'abonos'])->findOrFail($id);

        $totalAbonado = $uniforme->abonos->sum('abono');
        $uniforme->total_abonado = $totalAbonado;
        $uniforme->saldo = $uniforme->valorcobro - $totalAbonado;

        return response()->json($uniforme);
    }

    #[OA\Put(
        path: "/api/uniformes/{id}",
        summary: "Actualizar estado de entrega física y comentarios de uniformes",
        tags: ["Uniformes"],
        security: [["bearerAuth" => []]],
        parameters: [new OA\Parameter(name: "id", in: "path", required: true, schema: new OA\Schema(type: "integer"))],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: "nuevo", type: "string", enum: ["Entregado", "Pendiente"]),
                    new OA\Property(property: "antiguo", type: "string", enum: ["Entregado", "Pendiente"]),
                    new OA\Property(property: "visita", type: "string", enum: ["Entregado", "Pendiente"]),
                    new OA\Property(property: "buzo", type: "string", enum: ["Entregado", "Pendiente"]),
                    new OA\Property(property: "valorcobro", type: "integer"),
                    new OA\Property(property: "comentario", type: "string")
                ]
            )
        ),
        responses: [
            new OA\Response(response: "200", description: "Estado de uniformes actualizado"),
            new OA\Response(response: "404", description: "Uniforme no encontrado")
        ]
    )]
    public function update(Request $request, $id)
    {
        $uniforme = Uniforme::findOrFail($id);

        $validated = $request->validate([
            'nuevo' => 'nullable|string|in:Entregado,Pendiente',
            'antiguo' => 'nullable|string|in:Entregado,Pendiente',
            'visita' => 'nullable|string|in:Entregado,Pendiente',
            'buzo' => 'nullable|string|in:Entregado,Pendiente',
            'valorcobro' => 'nullable|integer|min:0',
            'comentario' => 'nullable|string|max:1500'
        ]);

        $uniforme->update(array_filter($validated, function($value) {
            return $value !== null;
        }));

        AuditLog::log('UPDATE_UNIFORMES', 'Uniforme', $uniforme->iduniformes, $validated);

        return response()->json([
            'message' => 'Control de uniformes actualizado correctamente',
            'uniforme' => $uniforme
        ]);
    }

    #[OA\Post(
        path: "/api/uniformes/{id}/abonos",
        summary: "Registrar un abono al uniforme del residente",
        tags: ["Uniformes"],
        security: [["bearerAuth" => []]],
        parameters: [new OA\Parameter(name: "id", in: "path", required: true, schema: new OA\Schema(type: "integer"))],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: "abono", type: "integer"),
                    new OA\Property(property: "fechaabono", type: "string", format: "date"),
                    new OA\Property(property: "channel", type: "string", enum: ["colombia", "colpatria", "efectivo", "none"])
                ]
            )
        ),
        responses: [
            new OA\Response(response: "201", description: "Abono registrado"),
            new OA\Response(response: "422", description: "Error de validación")
        ]
    )]
    public function storeAbono(Request $request, $id)
    {
        $uniforme = Uniforme::with('residente')->findOrFail($id);

        $validated = $request->validate([
            'abono' => 'required|integer|min:1',
            'fechaabono' => 'required|date',
            'channel' => 'nullable|string|in:colombia,colpatria,efectivo,none'
        ]);

        return DB::transaction(function() use ($uniforme, $validated) {
            // 1. Create abono entry
            $abono = AbonoUniforme::create([
                'fechaabono' => $validated['fechaabono'],
                'abono' => $validated['abono'],
                'iduniformes' => $uniforme->iduniformes
            ]);

            // 2. Integration with accounting Cajas/Bancos if channel is selected
            $channel = $validated['channel'] ?? 'none';
            if ($channel !== 'none') {
                $channelTable = $channel === 'efectivo' ? 'efectivorobert' : $channel;
                $primaryKey = "id{$channelTable}";

                // 2.1 Insert seat in asientos
                $nomResidente = "{$uniforme->residente->nombresr} {$uniforme->residente->apellidosr}";
                $idasiento = DB::table('asientos')->insertGetId([
                    'fecha' => $validated['fechaabono'],
                    'concepto' => 'Abono Uniformes',
                    'detalle' => "Abono Uniformes de Residente: {$nomResidente}",
                    'idtipologia' => 1 // 1 = Entrada / Ingresos
                ]);

                // 2.2 Get prior cumulative balance
                $prevTrans = DB::table($channelTable)
                    ->where('fecha', '<', $validated['fechaabono'])
                    ->orWhere(function($query) use ($validated, $primaryKey) {
                        $query->where('fecha', '=', $validated['fechaabono']);
                    })
                    ->orderBy('fecha', 'desc')
                    ->orderBy($primaryKey, 'desc')
                    ->first();

                $baseAcumulado = $prevTrans ? $prevTrans->acumulado : 0;

                // 2.3 Insert new transaction in the selected financial channel
                $newId = DB::table($channelTable)->insertGetId([
                    'fecha' => $validated['fechaabono'],
                    'concepto' => "Abono Uniformes Residente {$nomResidente}",
                    'valorentrada' => $validated['abono'],
                    'valorsalida' => 0,
                    'acumulado' => $baseAcumulado + $validated['abono'],
                    'idasientos' => $idasiento
                ]);

                // 2.4 Cascade update subsequent balances
                $subsequent = DB::table($channelTable)
                    ->where('fecha', '>', $validated['fechaabono'])
                    ->orWhere(function($query) use ($validated, $newId, $primaryKey) {
                        $query->where('fecha', '=', $validated['fechaabono'])
                              ->where($primaryKey, '>', $newId);
                    })
                    ->orderBy('fecha', 'asc')
                    ->orderBy($primaryKey, 'asc')
                    ->get();

                $currentAcumulado = $baseAcumulado + $validated['abono'];
                foreach ($subsequent as $trans) {
                    $currentAcumulado = $currentAcumulado + $trans->valorentrada - $trans->valorsalida;
                    DB::table($channelTable)
                        ->where($primaryKey, $trans->{$primaryKey})
                        ->update(['acumulado' => $currentAcumulado]);
                }
            }

            AuditLog::log("Abonó $" . number_format($validated['abono']) . " a dotación de uniformes", 'Uniforme', $uniforme->iduniformes);

            return response()->json([
                'message' => 'Abono registrado con éxito',
                'abono' => $abono
            ], 201);
        });
    }
}
