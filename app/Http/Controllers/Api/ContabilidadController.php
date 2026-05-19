<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Colombia;
use App\Models\Colpatria;
use App\Models\EfectivoRobert;
use App\Models\Externa;
use App\Models\AsientoEx;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class ContabilidadController extends Controller
{
    /**
     * Get balances for all accounting channels.
     */
    public function getBalances()
    {
        $colombia = Colombia::orderBy('fecha', 'desc')->orderBy('idcolombia', 'desc')->first()?->acumulado ?? 0;
        $colpatria = Colpatria::orderBy('fecha', 'desc')->orderBy('idcolpatria', 'desc')->first()?->acumulado ?? 0;
        $efectivo = EfectivoRobert::orderBy('fecha', 'desc')->orderBy('idefectivorobert', 'desc')->first()?->acumulado ?? 0;
        $externa = Externa::join('asientosex', 'externa.idasientosex', '=', 'asientosex.idasientosex')
            ->orderBy('asientosex.fecha', 'desc')
            ->orderBy('externa.idexterna', 'desc')
            ->first()?->acumulado ?? 0;

        return response()->json([
            'colombia' => (int) $colombia,
            'colpatria' => (int) $colpatria,
            'efectivo' => (int) $efectivo,
            'externa' => (int) $externa,
        ]);
    }

    /**
     * Get movements for a specific cashier channel with filters.
     */
    public function getMovimientos(Request $request)
    {
        $request->validate([
            'channel' => 'required|in:colombia,colpatria,efectivo,externa',
            'search' => 'nullable|string',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date',
            'limit' => 'nullable|integer|in:10,20,50,100',
        ]);

        $channel = $request->input('channel');
        $search = $request->input('search');
        $startDate = $request->input('start_date');
        $endDate = $request->input('end_date');
        $limit = $request->integer('limit', 10);

        $query = null;

        if ($channel === 'colombia') {
            $query = Colombia::query()->orderBy('fecha', 'desc')->orderBy('idcolombia', 'desc');
            if ($search) {
                $query->where('concepto', 'like', "%{$search}%");
            }
            if ($startDate) {
                $query->where('fecha', '>=', $startDate);
            }
            if ($endDate) {
                $query->where('fecha', '<=', $endDate);
            }
            $data = $query->paginate($limit);
            $mappedItems = collect($data->items())->map(function ($item) {
                return [
                    'id' => $item->idcolombia,
                    'fecha' => $item->fecha,
                    'concepto' => $item->concepto,
                    'detalle' => 'N/A',
                    'entrada' => (int) $item->valorentrada,
                    'salida' => (int) $item->valorsalida,
                    'acumulado' => (int) $item->acumulado,
                ];
            });
        } elseif ($channel === 'colpatria') {
            $query = Colpatria::query()->orderBy('fecha', 'desc')->orderBy('idcolpatria', 'desc');
            if ($search) {
                $query->where('concepto', 'like', "%{$search}%");
            }
            if ($startDate) {
                $query->where('fecha', '>=', $startDate);
            }
            if ($endDate) {
                $query->where('fecha', '<=', $endDate);
            }
            $data = $query->paginate($limit);
            $mappedItems = collect($data->items())->map(function ($item) {
                return [
                    'id' => $item->idcolpatria,
                    'fecha' => $item->fecha,
                    'concepto' => $item->concepto,
                    'detalle' => 'N/A',
                    'entrada' => (int) $item->valorentrada,
                    'salida' => (int) $item->valorsalida,
                    'acumulado' => (int) $item->acumulado,
                ];
            });
        } elseif ($channel === 'efectivo') {
            $query = EfectivoRobert::query()->orderBy('fecha', 'desc')->orderBy('idefectivorobert', 'desc');
            if ($search) {
                $query->where('concepto', 'like', "%{$search}%");
            }
            if ($startDate) {
                $query->where('fecha', '>=', $startDate);
            }
            if ($endDate) {
                $query->where('fecha', '<=', $endDate);
            }
            $data = $query->paginate($limit);
            $mappedItems = collect($data->items())->map(function ($item) {
                return [
                    'id' => $item->idefectivorobert,
                    'fecha' => $item->fecha,
                    'concepto' => $item->concepto,
                    'detalle' => 'N/A',
                    'entrada' => (int) $item->valorentrada,
                    'salida' => (int) $item->valorsalida,
                    'acumulado' => (int) $item->acumulado,
                ];
            });
        } elseif ($channel === 'externa') {
            $query = Externa::join('asientosex', 'externa.idasientosex', '=', 'asientosex.idasientosex')
                ->select('externa.*', 'asientosex.fecha', 'asientosex.concepto', 'asientosex.detalle', 'asientosex.idtipologia')
                ->orderBy('asientosex.fecha', 'desc')
                ->orderBy('externa.idexterna', 'desc');

            if ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('asientosex.concepto', 'like', "%{$search}%")
                      ->orWhere('asientosex.detalle', 'like', "%{$search}%");
                });
            }
            if ($startDate) {
                $query->where('asientosex.fecha', '>=', $startDate);
            }
            if ($endDate) {
                $query->where('asientosex.fecha', '<=', $endDate);
            }
            $data = $query->paginate($limit);
            $mappedItems = collect($data->items())->map(function ($item) {
                return [
                    'id' => $item->idexterna,
                    'fecha' => $item->fecha,
                    'concepto' => $item->concepto,
                    'detalle' => $item->detalle,
                    'entrada' => (int) $item->valorentrada,
                    'salida' => (int) $item->valorsalida,
                    'acumulado' => (int) $item->acumulado,
                ];
            });
        }

        return response()->json([
            'data' => $mappedItems,
            'current_page' => $data->currentPage(),
            'last_page' => $data->lastPage(),
            'total' => $data->total(),
            'per_page' => $data->perPage(),
        ]);
    }

    /**
     * Register a new transaction.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'channel' => 'required|in:colombia,colpatria,efectivo,externa',
            'fecha' => 'required|date',
            'tipologia' => 'required|in:1,2',
            'valor' => 'required|integer|min:1',
            'concepto' => 'required|string|max:255',
            'detalle' => 'nullable|string|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $channel = $request->input('channel');
        $fecha = $request->input('fecha');
        $tipologia = (int) $request->input('tipologia');
        $valor = (int) $request->input('valor');
        $concepto = strtoupper($request->input('concepto'));
        $detalle = $request->input('detalle') ? strtoupper($request->input('detalle')) : '';

        $entrada = $tipologia === 1 ? $valor : 0;
        $salida = $tipologia === 2 ? $valor : 0;

        $newRecordId = null;

        DB::transaction(function () use ($channel, $fecha, $tipologia, $entrada, $salida, $concepto, $detalle, $valor, &$newRecordId) {
            if ($channel === 'colombia') {
                $record = Colombia::create([
                    'fecha' => $fecha,
                    'concepto' => $concepto,
                    'valorentrada' => $entrada,
                    'valorsalida' => $salida,
                    'acumulado' => 0, // Will be computed in cascade
                ]);
                $newRecordId = $record->idcolombia;
                $this->cascadeRecalculateColombia($fecha, $newRecordId);
            } elseif ($channel === 'colpatria') {
                $record = Colpatria::create([
                    'fecha' => $fecha,
                    'concepto' => $concepto,
                    'valorentrada' => $entrada,
                    'valorsalida' => $salida,
                    'acumulado' => 0,
                ]);
                $newRecordId = $record->idcolpatria;
                $this->cascadeRecalculateColpatria($fecha, $newRecordId);
            } elseif ($channel === 'efectivo') {
                $record = EfectivoRobert::create([
                    'fecha' => $fecha,
                    'concepto' => $concepto,
                    'valorentrada' => $entrada,
                    'valorsalida' => $salida,
                    'acumulado' => 0,
                ]);
                $newRecordId = $record->idefectivorobert;
                $this->cascadeRecalculateEfectivo($fecha, $newRecordId);
            } elseif ($channel === 'externa') {
                $asiento = AsientoEx::create([
                    'fecha' => $fecha,
                    'concepto' => $concepto,
                    'detalle' => $detalle,
                    'idtipologia' => $tipologia,
                ]);

                $record = Externa::create([
                    'valorentrada' => $entrada,
                    'valorsalida' => $salida,
                    'acumulado' => 0,
                    'idasientosex' => $asiento->idasientosex,
                ]);
                $newRecordId = $record->idexterna;
                $this->cascadeRecalculateExterna($fecha, $newRecordId);
            }

            AuditLog::log('REGISTRO_CONTABLE', ucfirst($channel), $newRecordId, [
                'concepto' => $concepto,
                'valor' => $valor,
                'fecha' => $fecha,
                'tipo' => $tipologia === 1 ? 'Entrada' : 'Salida',
            ]);
        });

        return response()->json(['success' => true, 'id' => $newRecordId]);
    }

    /**
     * Update an existing transaction.
     */
    public function update(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'channel' => 'required|in:colombia,colpatria,efectivo,externa',
            'fecha' => 'required|date',
            'tipologia' => 'required|in:1,2',
            'valor' => 'required|integer|min:1',
            'concepto' => 'required|string|max:255',
            'detalle' => 'nullable|string|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $channel = $request->input('channel');
        $fecha = $request->input('fecha');
        $tipologia = (int) $request->input('tipologia');
        $valor = (int) $request->input('valor');
        $concepto = strtoupper($request->input('concepto'));
        $detalle = $request->input('detalle') ? strtoupper($request->input('detalle')) : '';

        $entrada = $tipologia === 1 ? $valor : 0;
        $salida = $tipologia === 2 ? $valor : 0;

        DB::transaction(function () use ($channel, $id, $fecha, $tipologia, $entrada, $salida, $concepto, $detalle, $valor) {
            if ($channel === 'colombia') {
                $record = Colombia::findOrFail($id);
                $oldFecha = $record->fecha;
                $record->update([
                    'fecha' => $fecha,
                    'concepto' => $concepto,
                    'valorentrada' => $entrada,
                    'valorsalida' => $salida,
                ]);
                // Recalculate from the earlier of the two dates
                $startFecha = $oldFecha < $fecha ? $oldFecha : $fecha;
                $this->cascadeRecalculateColombia($startFecha, $id);
            } elseif ($channel === 'colpatria') {
                $record = Colpatria::findOrFail($id);
                $oldFecha = $record->fecha;
                $record->update([
                    'fecha' => $fecha,
                    'concepto' => $concepto,
                    'valorentrada' => $entrada,
                    'valorsalida' => $salida,
                ]);
                $startFecha = $oldFecha < $fecha ? $oldFecha : $fecha;
                $this->cascadeRecalculateColpatria($startFecha, $id);
            } elseif ($channel === 'efectivo') {
                $record = EfectivoRobert::findOrFail($id);
                $oldFecha = $record->fecha;
                $record->update([
                    'fecha' => $fecha,
                    'concepto' => $concepto,
                    'valorentrada' => $entrada,
                    'valorsalida' => $salida,
                ]);
                $startFecha = $oldFecha < $fecha ? $oldFecha : $fecha;
                $this->cascadeRecalculateEfectivo($startFecha, $id);
            } elseif ($channel === 'externa') {
                $record = Externa::findOrFail($id);
                $asiento = AsientoEx::findOrFail($record->idasientosex);
                $oldFecha = $asiento->fecha;

                $asiento->update([
                    'fecha' => $fecha,
                    'concepto' => $concepto,
                    'detalle' => $detalle,
                    'idtipologia' => $tipologia,
                ]);

                $record->update([
                    'valorentrada' => $entrada,
                    'valorsalida' => $salida,
                ]);

                $startFecha = $oldFecha < $fecha ? $oldFecha : $fecha;
                $this->cascadeRecalculateExterna($startFecha, $id);
            }

            AuditLog::log('EDICION_CONTABLE', ucfirst($channel), $id, [
                'concepto' => $concepto,
                'valor' => $valor,
                'fecha' => $fecha,
                'tipo' => $tipologia === 1 ? 'Entrada' : 'Salida',
            ]);
        });

        return response()->json(['success' => true]);
    }

    /**
     * Cascade recalculation for Colombia (Bancolombia)
     */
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

    /**
     * Cascade recalculation for Colpatria
     */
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

    /**
     * Cascade recalculation for Efectivo Robert
     */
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

    /**
     * Cascade recalculation for Externa (Daniel)
     */
    private function cascadeRecalculateExterna($fecha, $id)
    {
        $prev = Externa::join('asientosex', 'externa.idasientosex', '=', 'asientosex.idasientosex')
            ->where('asientosex.fecha', '<', $fecha)
            ->orWhere(function ($q) use ($fecha, $id) {
                $q->where('asientosex.fecha', $fecha)
                  ->where('externa.idexterna', '<', $id);
            })
            ->orderBy('asientosex.fecha', 'desc')
            ->orderBy('externa.idexterna', 'desc')
            ->select('externa.*')
            ->first();

        $running = $prev ? $prev->acumulado : 0;

        $rows = Externa::join('asientosex', 'externa.idasientosex', '=', 'asientosex.idasientosex')
            ->where('asientosex.fecha', '>', $fecha)
            ->orWhere(function ($q) use ($fecha, $id) {
                $q->where('asientosex.fecha', $fecha)
                  ->where('externa.idexterna', '>=', $id);
            })
            ->orderBy('asientosex.fecha', 'asc')
            ->orderBy('externa.idexterna', 'asc')
            ->select('externa.*')
            ->get();

        foreach ($rows as $row) {
            $running = $running + $row->valorentrada - $row->valorsalida;
            $row->update(['acumulado' => $running]);
        }
    }

    /**
     * Get list of financial actors.
     */
    public function getActores()
    {
        return response()->json(\App\Models\Actor::orderBy('nombre', 'asc')->get());
    }
}
