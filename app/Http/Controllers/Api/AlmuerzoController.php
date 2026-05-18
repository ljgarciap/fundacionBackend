<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\CobroAlmuerzo;
use App\Models\Residente;
use App\Models\AuditLog;
use Illuminate\Support\Facades\DB;
use OpenApi\Attributes as OA;

class AlmuerzoController extends Controller
{
    #[OA\Get(
        path: "/api/almuerzos",
        summary: "Obtener lista de cobros de almuerzos de residentes activos",
        tags: ["Almuerzos"],
        security: [["bearerAuth" => []]],
        responses: [new OA\Response(response: "200", description: "Lista de cobros de almuerzos")]
    )]
    public function index()
    {
        $almuerzos = CobroAlmuerzo::select(
            'cobroalmuerzos.*',
            'residentes.nombresr',
            'residentes.apellidosr',
            'residentes.estado'
        )
        ->join('residentes', 'cobroalmuerzos.idresidentes', '=', 'residentes.idresidentes')
        ->whereIn('residentes.estado', ['A', 'E'])
        ->orderBy('cobroalmuerzos.fechaventa', 'desc')
        ->get();

        return response()->json($almuerzos);
    }

    #[OA\Post(
        path: "/api/almuerzos",
        summary: "Facturar un almuerzo extra a un residente",
        tags: ["Almuerzos"],
        security: [["bearerAuth" => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: "idresidentes", type: "integer"),
                    new OA\Property(property: "valorinicial", type: "integer"),
                    new OA\Property(property: "fechaventa", type: "string", format: "date"),
                    new OA\Property(property: "observaciones", type: "string")
                ]
            )
        ),
        responses: [
            new OA\Response(response: "201", description: "Cobro de almuerzo registrado"),
            new OA\Response(response: "422", description: "Error de validación")
        ]
    )]
    public function store(Request $request)
    {
        $validated = $request->validate([
            'idresidentes' => 'required|exists:residentes,idresidentes',
            'valorinicial'  => 'required|integer|min:1',
            'fechaventa'    => 'required|date',
            'observaciones' => 'nullable|string|max:500'
        ]);

        $residente = Residente::findOrFail($validated['idresidentes']);

        $cobro = CobroAlmuerzo::create([
            'fechaventa'   => $validated['fechaventa'],
            'valorinicial' => $validated['valorinicial'],
            'fechaabono'   => null,
            'abono'        => 0,
            'saldo'        => $validated['valorinicial'],
            'observaciones'=> $validated['observaciones'] ?? '',
            'idresidentes' => $validated['idresidentes'],
        ]);

        AuditLog::log(
            "Facturó almuerzo por $" . number_format($validated['valorinicial']) .
            " para el residente: {$residente->nombresr} {$residente->apellidosr}",
            'CobroAlmuerzo',
            $cobro->idcobroalmuerzos
        );

        return response()->json([
            'message' => 'Cobro de almuerzo registrado correctamente',
            'cobro'   => $cobro
        ], 201);
    }

    #[OA\Post(
        path: "/api/almuerzos/{id}/pagos",
        summary: "Registrar un abono a un cobro de almuerzo",
        tags: ["Almuerzos"],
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
            new OA\Response(response: "200", description: "Abono registrado con éxito"),
            new OA\Response(response: "422", description: "Error de validación")
        ]
    )]
    public function pay(Request $request, $id)
    {
        $cobro = CobroAlmuerzo::with('residente')->findOrFail($id);

        $validated = $request->validate([
            'abono'      => 'required|integer|min:1|max:' . $cobro->saldo,
            'fechaabono' => 'required|date',
            'channel'    => 'nullable|string|in:colombia,colpatria,efectivo,none'
        ]);

        return DB::transaction(function () use ($cobro, $validated) {
            $nuevoAbonoTotal = $cobro->abono + $validated['abono'];
            $nuevoSaldo      = $cobro->valorinicial - $nuevoAbonoTotal;

            $cobro->update([
                'fechaabono' => $validated['fechaabono'],
                'abono'      => $nuevoAbonoTotal,
                'saldo'      => $nuevoSaldo,
            ]);

            // Integración contable si se elige canal bancario/caja
            $channel = $validated['channel'] ?? 'none';
            if ($channel !== 'none') {
                $channelTable = $channel === 'efectivo' ? 'efectivorobert' : $channel;
                $primaryKey   = "id{$channelTable}";

                $nomResidente = "{$cobro->residente->nombresr} {$cobro->residente->apellidosr}";

                // Crear asiento contable
                $idasiento = DB::table('asientos')->insertGetId([
                    'fecha'       => $validated['fechaabono'],
                    'concepto'    => 'Abono Almuerzo',
                    'detalle'     => "Abono de Almuerzo Residente: {$nomResidente}",
                    'idtipologia' => 1
                ]);

                // Último saldo previo en el libro contable
                $prevTrans = DB::table($channelTable)
                    ->where(function ($q) use ($validated) {
                        $q->where('fecha', '<', $validated['fechaabono'])
                          ->orWhere('fecha', '=', $validated['fechaabono']);
                    })
                    ->orderBy('fecha', 'desc')
                    ->orderBy($primaryKey, 'desc')
                    ->first();

                $baseAcumulado = $prevTrans ? $prevTrans->acumulado : 0;

                // Insertar movimiento de ingreso
                $newId = DB::table($channelTable)->insertGetId([
                    'fecha'        => $validated['fechaabono'],
                    'concepto'     => "Abono Almuerzo Residente {$nomResidente}",
                    'valorentrada' => $validated['abono'],
                    'valorsalida'  => 0,
                    'acumulado'    => $baseAcumulado + $validated['abono'],
                    'idasientos'   => $idasiento
                ]);

                // Recálculo en cascada de movimientos posteriores
                $subsequent = DB::table($channelTable)
                    ->where(function ($q) use ($validated, $newId, $primaryKey) {
                        $q->where('fecha', '>', $validated['fechaabono'])
                          ->orWhere(function ($q2) use ($validated, $newId, $primaryKey) {
                              $q2->where('fecha', '=', $validated['fechaabono'])
                                 ->where($primaryKey, '>', $newId);
                          });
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

            AuditLog::log(
                "Registró abono de $" . number_format($validated['abono']) .
                " al cobro de almuerzo de: {$cobro->residente->nombresr} {$cobro->residente->apellidosr}",
                'CobroAlmuerzo',
                $cobro->idcobroalmuerzos
            );

            return response()->json([
                'message' => 'Abono registrado con éxito',
                'cobro'   => $cobro->fresh()
            ]);
        });
    }
}
