<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\Asiento;
use App\Models\Roca;
use App\Models\Jorec;
use App\Models\Diezmo;
use App\Models\Colombia;
use App\Models\Colpatria;
use App\Models\EfectivoRobert;
use OpenApi\Annotations as OA;

class DiezmoController extends Controller
{
    /**
     * @OA\Get(
     *     path="/api/diezmos/calculate",
     *     summary="Calcular ingresos de sedes y diezmo sugerido por rango de fechas",
     *     tags={"Diezmos"},
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(
     *         name="fechaini",
     *         in="query",
     *         required=true,
     *         description="Fecha de inicio (YYYY-MM-DD)",
     *         @OA\Schema(type="string", format="date")
     *     ),
     *     @OA\Parameter(
     *         name="fechafin",
     *         in="query",
     *         required=true,
     *         description="Fecha de fin (YYYY-MM-DD)",
     *         @OA\Schema(type="string", format="date")
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Cálculo del diezmo realizado exitosamente"
     *     ),
     *     @OA\Response(
     *         response=400,
     *         description="Parámetros inválidos"
     *     )
     * )
     */
    public function calculate(Request $request)
    {
        $request->validate([
            'fechaini' => 'required|date_format:Y-m-d',
            'fechafin' => 'required|date_format:Y-m-d|after_or_equal:fechaini',
        ]);

        $fechaini = $request->input('fechaini');
        $fechafin = $request->input('fechafin');

        // Sumar ingresos (valorentrada) en Roca
        $rocaIngresos = Roca::whereHas('asiento', function ($q) use ($fechaini, $fechafin) {
            $q->whereBetween('fecha', [$fechaini, $fechafin]);
        })->sum('valorentrada');

        // Sumar ingresos (valorentrada) en Jorec
        $jorecIngresos = Jorec::whereHas('asiento', function ($q) use ($fechaini, $fechafin) {
            $q->whereBetween('fecha', [$fechaini, $fechafin]);
        })->sum('valorentrada');

        $totalIngresos = $rocaIngresos + $jorecIngresos;
        $diezmoSugerido = intval($totalIngresos * 0.10);

        // Sumar abonos de diezmo ya realizados en ese mismo rango (valorentrada en diezmos)
        $diezmoPagado = Diezmo::whereHas('asiento', function ($q) use ($fechaini, $fechafin) {
            $q->whereBetween('fecha', [$fechaini, $fechafin]);
        })->sum('valorentrada');

        $saldoPendiente = max(0, $diezmoSugerido - $diezmoPagado);

        return response()->json([
            'fechaini' => $fechaini,
            'fechafin' => $fechafin,
            'roca_ingresos' => (int) $rocaIngresos,
            'jorec_ingresos' => (int) $jorecIngresos,
            'total_ingresos' => (int) $totalIngresos,
            'diezmo_sugerido' => $diezmoSugerido,
            'diezmo_pagado' => (int) $diezmoPagado,
            'saldo_pendiente' => $saldoPendiente,
        ]);
    }

    /**
     * @OA\Post(
     *     path="/api/diezmos/abono",
     *     summary="Registrar un abono al diezmo general",
     *     tags={"Diezmos"},
     *     security={{"sanctum":{}}},
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             required={"abono", "channel"},
     *             @OA\Property(property="abono", type="integer", example=25000),
     *             @OA\Property(property="channel", type="string", enum={"roca", "jorec", "colombia", "colpatria", "efectivo"}),
     *             @OA\Property(property="fecha", type="string", format="date", example="2026-05-17"),
     *             @OA\Property(property="detalle", type="string", example="Abono diezmos pastora Lida")
     *         )
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Abono de diezmo registrado exitosamente"
     *     )
     * )
     */
    public function abono(Request $request)
    {
        $request->validate([
            'abono' => 'required|integer|min:1',
            'channel' => 'required|string|in:roca,jorec,colombia,colpatria,efectivo',
            'fecha' => 'nullable|date_format:Y-m-d',
            'detalle' => 'nullable|string|max:255',
        ]);

        $abono = $request->input('abono');
        $channel = $request->input('channel');
        $fecha = $request->input('fecha') ?? date('Y-m-d');
        $detalle = $request->input('detalle') ?? 'ABONO DIEZMO';

        DB::beginTransaction();
        try {
            // 1. Crear el asiento contable metadata
            $asiento = Asiento::create([
                'fecha' => $fecha,
                'concepto' => 'DIEZMO',
                'detalle' => $detalle,
                'idtipologia' => 2, // Generalmente tipología egresos/pago
            ]);

            // 2. Registrar el egreso en la cuenta elegida
            if ($channel === 'roca') {
                $last = Roca::join('asientos', 'roca.idasientos', '=', 'asientos.idasientos')
                    ->orderBy('asientos.fecha', 'desc')
                    ->orderBy('roca.idroca', 'desc')
                    ->select('roca.*')
                    ->first();
                $lastAcum = $last ? $last->acumulado : 0;

                $rocaRec = Roca::create([
                    'valorentrada' => 0,
                    'valorsalida' => $abono,
                    'acumulado' => $lastAcum - $abono,
                    'idasientos' => $asiento->idasientos,
                ]);

                $this->cascadeRecalculateRoca();
            } elseif ($channel === 'jorec') {
                $last = Jorec::join('asientos', 'jorec.idasientos', '=', 'asientos.idasientos')
                    ->orderBy('asientos.fecha', 'desc')
                    ->orderBy('jorec.idjorec', 'desc')
                    ->select('jorec.*')
                    ->first();
                $lastAcum = $last ? $last->acumulado : 0;

                $jorecRec = Jorec::create([
                    'valorentrada' => 0,
                    'valorsalida' => $abono,
                    'acumulado' => $lastAcum - $abono,
                    'idasientos' => $asiento->idasientos,
                ]);

                $this->cascadeRecalculateJorec();
            } elseif ($channel === 'colombia') {
                $last = Colombia::orderBy('fecha', 'desc')->orderBy('idcolombia', 'desc')->first();
                $lastAcum = $last ? $last->acumulado : 0;

                $colombiaRec = Colombia::create([
                    'fecha' => $fecha,
                    'concepto' => 'DIEZMO - ' . $detalle,
                    'valorentrada' => 0,
                    'valorsalida' => $abono,
                    'acumulado' => $lastAcum - $abono,
                    'idasientos' => $asiento->idasientos,
                ]);

                $this->cascadeRecalculateColombia($fecha, $colombiaRec->idcolombia);
            } elseif ($channel === 'colpatria') {
                $last = Colpatria::orderBy('fecha', 'desc')->orderBy('idcolpatria', 'desc')->first();
                $lastAcum = $last ? $last->acumulado : 0;

                $colpatriaRec = Colpatria::create([
                    'fecha' => $fecha,
                    'concepto' => 'DIEZMO - ' . $detalle,
                    'valorentrada' => 0,
                    'valorsalida' => $abono,
                    'acumulado' => $lastAcum - $abono,
                    'idasientos' => $asiento->idasientos,
                ]);

                $this->cascadeRecalculateColpatria($fecha, $colpatriaRec->idcolpatria);
            } elseif ($channel === 'efectivo') {
                $last = EfectivoRobert::orderBy('fecha', 'desc')->orderBy('idefectivorobert', 'desc')->first();
                $lastAcum = $last ? $last->acumulado : 0;

                $efectivoRec = EfectivoRobert::create([
                    'fecha' => $fecha,
                    'concepto' => 'DIEZMO - ' . $detalle,
                    'valorentrada' => 0,
                    'valorsalida' => $abono,
                    'acumulado' => $lastAcum - $abono,
                    'idasientos' => $asiento->idasientos,
                ]);

                $this->cascadeRecalculateEfectivo($fecha, $efectivoRec->idefectivorobert);
            }

            // 3. Registrar el ingreso en la tabla diezmos (libro diario de diezmos)
            $lastDiezmo = Diezmo::join('asientos', 'diezmos.idasientos', '=', 'asientos.idasientos')
                ->orderBy('asientos.fecha', 'desc')
                ->orderBy('diezmos.iddiezmos', 'desc')
                ->select('diezmos.*')
                ->first();
            $lastDiezmoAcum = $lastDiezmo ? $lastDiezmo->acumulado : 0;

            $diezmoRec = Diezmo::create([
                'valorentrada' => $abono,
                'valorsalida' => 0,
                'acumulado' => $lastDiezmoAcum + $abono,
                'idasientos' => $asiento->idasientos,
            ]);

            $this->cascadeRecalculateDiezmo();

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Abono de diezmo registrado exitosamente',
                'monto' => $abono,
                'channel' => $channel,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Error al registrar el abono: ' . $e->getMessage(),
            ], 500);
        }
    }

    // --- Algoritmos de recálculo cronológico en cascada ---

    private function cascadeRecalculateRoca()
    {
        $rows = Roca::join('asientos', 'roca.idasientos', '=', 'asientos.idasientos')
            ->orderBy('asientos.fecha', 'asc')
            ->orderBy('roca.idroca', 'asc')
            ->select('roca.*')
            ->get();

        $running = 0;
        foreach ($rows as $row) {
            $running = $running + $row->valorentrada - $row->valorsalida;
            $row->update(['acumulado' => $running]);
        }
    }

    private function cascadeRecalculateJorec()
    {
        $rows = Jorec::join('asientos', 'jorec.idasientos', '=', 'asientos.idasientos')
            ->orderBy('asientos.fecha', 'asc')
            ->orderBy('jorec.idjorec', 'asc')
            ->select('jorec.*')
            ->get();

        $running = 0;
        foreach ($rows as $row) {
            $running = $running + $row->valorentrada - $row->valorsalida;
            $row->update(['acumulado' => $running]);
        }
    }

    private function cascadeRecalculateDiezmo()
    {
        $rows = Diezmo::join('asientos', 'diezmos.idasientos', '=', 'asientos.idasientos')
            ->orderBy('asientos.fecha', 'asc')
            ->orderBy('diezmos.iddiezmos', 'asc')
            ->select('diezmos.*')
            ->get();

        $running = 0;
        foreach ($rows as $row) {
            $running = $running + $row->valorentrada - $row->valorsalida;
            $row->update(['acumulado' => $running]);
        }
    }

    private function cascadeRecalculateColombia($fecha, $id)
    {
        $prev = Colombia::where('fecha', '<', $fecha)
            ->orWhere(function ($q) use ($fecha, $id) {
                $q->where('fecha', $fecha)
                  ->where('idcolombia', '<', $id);
            })
            ->orderBy('fecha', 'desc')
            ->orderBy('idcolombia', 'desc')
            ->first();

        $running = $prev ? $prev->acumulado : 0;

        $rows = Colombia::where('fecha', '>', $fecha)
            ->orWhere(function ($q) use ($fecha, $id) {
                $q->where('fecha', $fecha)
                  ->where('idcolombia', '>=', $id);
            })
            ->orderBy('fecha', 'asc')
            ->orderBy('idcolombia', 'asc')
            ->get();

        foreach ($rows as $row) {
            $running = $running + $row->valorentrada - $row->valorsalida;
            $row->update(['acumulado' => $running]);
        }
    }

    private function cascadeRecalculateColpatria($fecha, $id)
    {
        $prev = Colpatria::where('fecha', '<', $fecha)
            ->orWhere(function ($q) use ($fecha, $id) {
                $q->where('fecha', $fecha)
                  ->where('idcolpatria', '<', $id);
            })
            ->orderBy('fecha', 'desc')
            ->orderBy('idcolpatria', 'desc')
            ->first();

        $running = $prev ? $prev->acumulado : 0;

        $rows = Colpatria::where('fecha', '>', $fecha)
            ->orWhere(function ($q) use ($fecha, $id) {
                $q->where('fecha', $fecha)
                  ->where('idcolpatria', '>=', $id);
            })
            ->orderBy('fecha', 'asc')
            ->orderBy('idcolpatria', 'asc')
            ->get();

        foreach ($rows as $row) {
            $running = $running + $row->valorentrada - $row->valorsalida;
            $row->update(['acumulado' => $running]);
        }
    }

    private function cascadeRecalculateEfectivo($fecha, $id)
    {
        $prev = EfectivoRobert::where('fecha', '<', $fecha)
            ->orWhere(function ($q) use ($fecha, $id) {
                $q->where('fecha', $fecha)
                  ->where('idefectivorobert', '<', $id);
            })
            ->orderBy('fecha', 'desc')
            ->orderBy('idefectivorobert', 'desc')
            ->first();

        $running = $prev ? $prev->acumulado : 0;

        $rows = EfectivoRobert::where('fecha', '>', $fecha)
            ->orWhere(function ($q) use ($fecha, $id) {
                $q->where('fecha', $fecha)
                  ->where('idefectivorobert', '>=', $id);
            })
            ->orderBy('fecha', 'asc')
            ->orderBy('idefectivorobert', 'asc')
            ->get();

        foreach ($rows as $row) {
            $running = $running + $row->valorentrada - $row->valorsalida;
            $row->update(['acumulado' => $running]);
        }
    }
}
