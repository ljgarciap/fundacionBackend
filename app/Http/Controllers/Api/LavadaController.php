<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\CobrosLavada;
use App\Models\Residente;
use App\Models\AuditLog;
use Illuminate\Support\Facades\DB;
use OpenApi\Attributes as OA;

class LavadaController extends Controller
{
    #[OA\Get(
        path: "/api/lavadas",
        summary: "Obtener lista de cargos de lavandería de residentes",
        tags: ["Lavandería"],
        security: [["bearerAuth" => []]],
        responses: [new OA\Response(response: "200", description: "Lista de cargos de lavadas")]
    )]
    public function index()
    {
        $lavadas = CobrosLavada::select(
            'cobroslavada.*',
            'residentes.nombresr',
            'residentes.apellidosr',
            'residentes.estado'
        )
        ->join('residentes', 'cobroslavada.idresidentes', '=', 'residentes.idresidentes')
        ->whereIn('residentes.estado', ['A', 'E'])
        ->orderBy('cobroslavada.diacobro', 'desc')
        ->get();

        return response()->json($lavadas);
    }

    #[OA\Post(
        path: "/api/lavadas",
        summary: "Crear un nuevo cobro/cargo de lavandería para un residente",
        tags: ["Lavandería"],
        security: [["bearerAuth" => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: "idresidentes", type: "integer"),
                    new OA\Property(property: "valorinicial", type: "integer"),
                    new OA\Property(property: "diacobro", type: "string", format: "date"),
                    new OA\Property(property: "nomfund", type: "string")
                ]
            )
        ),
        responses: [
            new OA\Response(response: "201", description: "Cargo de lavandería creado"),
            new OA\Response(response: "422", description: "Error de validación")
        ]
    )]
    public function store(Request $request)
    {
        $validated = $request->validate([
            'idresidentes' => 'required|exists:residentes,idresidentes',
            'valorinicial' => 'required|integer|min:1',
            'diacobro' => 'required|date',
            'nomfund' => 'nullable|string|max:255'
        ]);

        $residente = Residente::findOrFail($validated['idresidentes']);
        $nomfund = $validated['nomfund'] ?? $residente->nomfund ?? '';

        $lavada = CobrosLavada::create([
            'diacobro' => $validated['diacobro'],
            'valorinicial' => $validated['valorinicial'],
            'fechaabono' => $validated['diacobro'],
            'abono' => 0,
            'nuevosaldo' => $validated['valorinicial'],
            'nomfund' => $nomfund,
            'idresidentes' => $validated['idresidentes']
        ]);

        AuditLog::log("Creó cargo de lavandería por $" . number_format($validated['valorinicial']) . " para el residente: {$residente->nombresr} {$residente->apellidosr}", 'CobrosLavada', $lavada->idcobroslavada);

        return response()->json([
            'message' => 'Cargo de lavandería creado correctamente',
            'lavada' => $lavada
        ], 201);
    }

    #[OA\Post(
        path: "/api/lavadas/{id}/pagos",
        summary: "Registrar un abono/pago a un cobro de lavandería",
        tags: ["Lavandería"],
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
            new OA\Response(response: "200", description: "Pago registrado con éxito"),
            new OA\Response(response: "422", description: "Error de validación")
        ]
    )]
    public function pay(Request $request, $id)
    {
        $lavada = CobrosLavada::with('residente')->findOrFail($id);

        $validated = $request->validate([
            'abono' => 'required|integer|min:1|max:' . $lavada->nuevosaldo,
            'fechaabono' => 'required|date',
            'channel' => 'nullable|string|in:colombia,colpatria,efectivo,none'
        ]);

        return DB::transaction(function() use ($lavada, $validated) {
            $nuevoAbonoTotal = $lavada->abono + $validated['abono'];
            $nuevosaldo = $lavada->valorinicial - $nuevoAbonoTotal;

            $lavada->update([
                'fechaabono' => $validated['fechaabono'],
                'abono' => $nuevoAbonoTotal,
                'nuevosaldo' => $nuevosaldo
            ]);

            // Integration with accounting Cajas/Bancos if channel is selected
            $channel = $validated['channel'] ?? 'none';
            if ($channel !== 'none') {
                $channelTable = $channel === 'efectivo' ? 'efectivorobert' : $channel;
                $primaryKey = "id{$channelTable}";

                // Insert seat in asientos
                $nomResidente = "{$lavada->residente->nombresr} {$lavada->residente->apellidosr}";
                $idasiento = DB::table('asientos')->insertGetId([
                    'fecha' => $validated['fechaabono'],
                    'concepto' => 'Abono Lavadas',
                    'detalle' => "Abono de Lavadas del Residente: {$nomResidente}",
                    'idtipologia' => 1 // 1 = Entrada / Ingresos
                ]);

                // Get prior cumulative balance
                $prevTrans = DB::table($channelTable)
                    ->where('fecha', '<', $validated['fechaabono'])
                    ->orWhere(function($query) use ($validated, $primaryKey) {
                        $query->where('fecha', '=', $validated['fechaabono']);
                    })
                    ->orderBy('fecha', 'desc')
                    ->orderBy($primaryKey, 'desc')
                    ->first();

                $baseAcumulado = $prevTrans ? $prevTrans->acumulado : 0;

                // Insert transaction
                $newId = DB::table($channelTable)->insertGetId([
                    'fecha' => $validated['fechaabono'],
                    'concepto' => "Abono Lavadas Residente {$nomResidente}",
                    'valorentrada' => $validated['abono'],
                    'valorsalida' => 0,
                    'acumulado' => $baseAcumulado + $validated['abono'],
                    'idasientos' => $idasiento
                ]);

                // Cascade update subsequent balances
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

            AuditLog::log("Registró abono por $" . number_format($validated['abono']) . " al cargo de lavandería de: {$lavada->residente->nombresr} {$lavada->residente->apellidosr}", 'CobrosLavada', $lavada->idcobroslavada);

            return response()->json([
                'message' => 'Abono registrado con éxito',
                'lavada' => $lavada
            ]);
        });
    }
}
