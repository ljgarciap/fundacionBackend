<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AsientoAhorro;
use App\Models\Ahorro;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use OpenApi\Attributes as OA;

class AhorroController extends Controller
{
    #[OA\Get(
        path: "/api/ahorros",
        summary: "Obtener historial general de ahorros con su acumulado",
        tags: ["Ahorro"],
        security: [["bearerAuth" => []]],
        responses: [new OA\Response(response: "200", description: "Historial de transacciones de ahorros")]
    )]
    public function index(Request $request)
    {
        $search = $request->input('search');
        $query = AsientoAhorro::with('ahorro')
            ->orderBy('fecha', 'desc')
            ->orderBy('idasientosahorro', 'desc');

        if ($search) {
            $query->where(function($q) use ($search) {
                $q->where('concepto', 'like', "%{$search}%")
                  ->orWhere('detalle', 'like', "%{$search}%");
            });
        }

        $transacciones = $query->paginate(20);

        // También enviamos el acumulado actual como metadata. Ordenado por
        // fecha (no por idahorro): tras un movimiento con fecha atrasada,
        // el registro insertado más recientemente ya no es necesariamente
        // el último cronológicamente (ver hallazgo QA 2026-09-06 en store()).
        $saldoActual = DB::table('ahorro')
            ->join('asientosahorro', 'ahorro.idasientosahorro', '=', 'asientosahorro.idasientosahorro')
            ->orderBy('asientosahorro.fecha', 'desc')
            ->orderBy('ahorro.idahorro', 'desc')
            ->value('ahorro.acumulado') ?? 0;

        return response()->json([
            'transacciones' => $transacciones,
            'saldo_actual' => $saldoActual
        ]);
    }

    #[OA\Post(
        path: "/api/ahorros",
        summary: "Registrar un movimiento en el libro de ahorros",
        tags: ["Ahorro"],
        security: [["bearerAuth" => []]],
        responses: [
            new OA\Response(response: "200", description: "Movimiento registrado con éxito"),
            new OA\Response(response: "422", description: "Error en la validación de datos")
        ]
    )]
    public function store(Request $request)
    {
        $validated = $request->validate([
            'fecha' => 'required|date',
            'concepto' => 'required|string|max:250',
            'detalle' => 'required|string|max:250', // Nombre del residente u origen
            'idtipologia' => 'required|in:1,2', // 1 = Entrada, 2 = Salida
            'valor' => 'required|numeric|min:0'
        ]);

        $movimiento = DB::transaction(function () use ($validated) {
            $tipologia = intval($validated['idtipologia']);
            $valor = intval($validated['valor']);

            if ($tipologia === 1) {
                $entrada = $valor;
                $salida = 0;
                $diezmo = intval($entrada * 0.10); // 10% diezmo automático en Entrada
            } else {
                $entrada = 0;
                $salida = $valor;
                $diezmo = 0;
            }

            // Hallazgo QA 2026-09-06 (comparación en vivo contra el legado,
            // ver docs/memory.md): el acumulado se calculaba a partir del
            // último registro por orden de INSERCIÓN (idahorro desc), no por
            // fecha -- una fecha atrasada rompía la cronología del libro
            // (el acumulado dejaba de ser monótono respecto a la fecha). El
            // legado (ahorrosmovimiento.php) recalcula en cascada TODO el
            // libro tras cada inserción; acá se aplica el mismo patrón ya
            // usado en AlmuerzoController/DiezmoController/ContabilidadController
            // en vez de recorrer la tabla entera: solo se ubica el acumulado
            // base (el registro vigente justo antes de esta fecha) y se
            // recalculan en cascada únicamente los posteriores.
            $prevRow = DB::table('ahorro')
                ->join('asientosahorro', 'ahorro.idasientosahorro', '=', 'asientosahorro.idasientosahorro')
                ->where(function ($q) use ($validated) {
                    $q->where('asientosahorro.fecha', '<', $validated['fecha'])
                      ->orWhere('asientosahorro.fecha', '=', $validated['fecha']);
                })
                ->orderBy('asientosahorro.fecha', 'desc')
                ->orderBy('ahorro.idahorro', 'desc')
                ->select('ahorro.acumulado')
                ->first();
            $baseAcumulado = $prevRow->acumulado ?? 0;

            $nuevoAcumulado = $baseAcumulado + $entrada - $salida;

            // 2. Crear el asiento de ahorro
            $asiento = AsientoAhorro::create([
                'fecha' => $validated['fecha'],
                'concepto' => $validated['concepto'],
                'detalle' => $validated['detalle'],
                'idtipologia' => $tipologia
            ]);

            // 3. Crear el registro en ahorro
            $ahorro = Ahorro::create([
                'valorentrada' => $entrada,
                'valorsalida' => $salida,
                'acumulado' => $nuevoAcumulado,
                'idasientosahorro' => $asiento->idasientosahorro,
                'diezmo' => $diezmo
            ]);

            // 4. Recálculo en cascada de los movimientos posteriores a esta
            // fecha (o del mismo día, insertados antes) para que el
            // acumulado siga siendo cronológicamente consistente.
            $subsequent = DB::table('ahorro')
                ->join('asientosahorro', 'ahorro.idasientosahorro', '=', 'asientosahorro.idasientosahorro')
                ->where(function ($q) use ($validated, $ahorro) {
                    $q->where('asientosahorro.fecha', '>', $validated['fecha'])
                      ->orWhere(function ($q2) use ($validated, $ahorro) {
                          $q2->where('asientosahorro.fecha', '=', $validated['fecha'])
                             ->where('ahorro.idahorro', '>', $ahorro->idahorro);
                      });
                })
                ->orderBy('asientosahorro.fecha', 'asc')
                ->orderBy('ahorro.idahorro', 'asc')
                ->select('ahorro.idahorro', 'ahorro.valorentrada', 'ahorro.valorsalida')
                ->get();

            $currentAcumulado = $nuevoAcumulado;
            foreach ($subsequent as $row) {
                $currentAcumulado = $currentAcumulado + $row->valorentrada - $row->valorsalida;
                DB::table('ahorro')->where('idahorro', $row->idahorro)->update(['acumulado' => $currentAcumulado]);
            }

            return [
                'asiento' => $asiento,
                'ahorro' => $ahorro
            ];
        });

        // Registrar en bitácora de auditoría
        AuditLog::log('MOVIMIENTO_AHORRO', 'AsientoAhorro', $movimiento['asiento']->idasientosahorro, [
            'concepto' => $validated['concepto'],
            'detalle' => $validated['detalle'],
            'valor' => $validated['valor'],
            'tipo' => $validated['idtipologia'] == 1 ? 'Entrada' : 'Salida',
            'nuevo_acumulado' => $movimiento['ahorro']->acumulado
        ]);

        return response()->json([
            'message' => 'Movimiento de ahorro registrado correctamente',
            'transaccion' => $movimiento
        ]);
    }
}
