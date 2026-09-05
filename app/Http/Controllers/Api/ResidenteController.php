<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Residente;

use App\Models\AuditLog;
use OpenApi\Attributes as OA;

class ResidenteController extends Controller
{
    #[OA\Get(
        path: "/api/residentes",
        summary: "Listar residentes",
        tags: ["Residentes"],
        security: [["bearerAuth" => []]],
        parameters: [
            new OA\Parameter(
                name: "estado",
                in: "query",
                description: "Filtrar por estado (A, I, E)",
                required: false,
                schema: new OA\Schema(type: "string")
            )
        ],
        responses: [
            new OA\Response(response: "200", description: "Lista de residentes")
        ]
    )]
    public function index(Request $request)
    {
        $relations = [];
        if ($request->has('with_relations') && $request->with_relations === 'true') {
            $relations = ['acudientes', 'historialMedico', 'historial', 'cobrospension', 'uniforme'];
        }

        $query = Residente::with($relations);
        if ($request->has('estado')) {
            $estado = $request->estado;
            if ($estado === 'A') {
                $query->whereIn('estado', ['A', 'E']);
            } else {
                $query->where('estado', $estado);
            }
        }
        return response()->json($query->get());
    }

    #[OA\Patch(
        path: "/api/residentes/{id}/status",
        summary: "Actualizar estado de residente (Inactivar/Reactivar)",
        tags: ["Residentes"],
        security: [["bearerAuth" => []]],
        parameters: [new OA\Parameter(name: "id", in: "path", required: true, schema: new OA\Schema(type: "integer"))],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: "estado", type: "string", enum: ["A", "I", "E"]),
                    new OA\Property(property: "motivo", type: "string"),
                    new OA\Property(property: "fecha", type: "string", format: "date"),
                    new OA\Property(property: "valor_pension", type: "number"),
                    new OA\Property(property: "dia_cobro", type: "integer")
                ]
            )
        ),
        responses: [new OA\Response(response: "200", description: "Estado actualizado")]
    )]
    public function updateStatus(Request $request, $id)
    {
        $residente = Residente::findOrFail($id);
        $oldStatus = $residente->estado;
        $newStatus = $request->estado; // A, I, E
        $motivo = $request->motivo;
        $fecha = $request->fecha ?? now()->toDateString();

        return \DB::transaction(function() use ($residente, $oldStatus, $newStatus, $motivo, $fecha, $request, $id) {
            // 1. Update Resident Status
            $residente->update(['estado' => $newStatus]);

            if ($newStatus === 'I') {
                // DEACTIVATION
                \DB::table('historiali')
                    ->where('idresidentes', $residente->idresidentes)
                    ->where('fecharetiro', '0000-00-00')
                    ->update([
                        'fecharetiro' => $fecha,
                        'motivo' => $motivo
                    ]);
            } else if ($oldStatus === 'I' && ($newStatus === 'A' || $newStatus === 'E')) {
                // REACTIVATION
                // Update general history
                \DB::table('historial')
                    ->where('idresidentes', $residente->idresidentes)
                    ->update(['fechaingreso' => $fecha]);

                // Insert new interval history
                \DB::table('historiali')->insert([
                    'fechaingreso' => $fecha,
                    'motivo' => $motivo,
                    'idresidentes' => $residente->idresidentes,
                    'fecharetiro' => '0000-00-00'
                ]);

                // Update pension values if provided
                if ($request->has('valor_pension') || $request->has('dia_cobro')) {
                    \DB::table('cobrospension')
                        ->where('idresidentes', $residente->idresidentes)
                        ->update([
                            'valorcobro' => $request->valor_pension,
                            'diacobro' => $request->dia_cobro
                        ]);
                }
            }

            AuditLog::log('CAMBIO_ESTADO', 'Residente', $id, [
                'anterior' => $oldStatus,
                'nuevo' => $newStatus,
                'motivo' => $motivo
            ]);

            return response()->json([
                'message' => 'Estado actualizado correctamente',
                'residente' => $residente
            ]);
        });
    }

    #[OA\Get(
        path: "/api/residentes/{id}/history",
        summary: "Obtener trazabilidad completa del residente",
        tags: ["Residentes"],
        security: [["bearerAuth" => []]],
        parameters: [new OA\Parameter(name: "id", in: "path", required: true, schema: new OA\Schema(type: "integer"))],
        responses: [new OA\Response(response: "200", description: "Historial consolidado")]
    )]
    public function history($id)
    {
        $historiali = \DB::table('historiali')
            ->where('idresidentes', $id)
            ->orderBy('fechaingreso', 'desc')
            ->get();

        // abonopensiones no tiene idresidentes propio (solo idcobrospension)
        // -- hallazgo QA 2026-09-05: esta consulta filtraba directo por
        // "idresidentes" sobre una columna inexistente, lo que en MySQL real
        // crashea con "Unknown column" en cada llamada (SQLite, usado en
        // tests, no lo detecta porque no valida la columna en el WHERE).
        $abonos = \DB::table('abonopensiones')
            ->join('cobrospension', 'abonopensiones.idcobrospension', '=', 'cobrospension.idcobrospension')
            ->where('cobrospension.idresidentes', $id)
            ->orderBy('abonopensiones.fechaabono', 'desc')
            ->select('abonopensiones.*')
            ->get();

        $seguimientos = \DB::table('seguimientos')
            ->where('idresidentes', $id)
            ->orderBy('fecha', 'desc')
            ->get();

        return response()->json([
            'intervalos' => $historiali,
            'pagos' => $abonos,
            'seguimientos' => $seguimientos
        ]);
    }
    #[OA\Post(
        path: "/api/residentes/{id}/biometrics",
        summary: "Cargar firma o huella biométrica",
        tags: ["Residentes"],
        security: [["bearerAuth" => []]],
        parameters: [new OA\Parameter(name: "id", in: "path", required: true, schema: new OA\Schema(type: "integer"))],
        responses: [new OA\Response(response: "200", description: "Biométricos actualizados")]
    )]
    public function uploadBiometrics(Request $request, $id)
    {
        $residente = Residente::findOrFail($id);
        
        $request->validate([
            'type' => 'required|in:firma,huella',
            'image' => 'required' 
        ]);

        $type = $request->input('type');
        $image = $request->input('image');

        if (is_string($image) && str_starts_with($image, 'data:image')) {
            $data = explode(',', $image);
            $filename = "{$type}_{$id}_" . time() . ".png";
            \Storage::disk('public')->put("biometrics/{$filename}", base64_decode($data[1]));
        } else {
            $file = $request->file('image');
            $filename = "{$type}_{$id}_" . time() . "." . $file->getClientOriginalExtension();
            $file->storeAs('biometrics', $filename, 'public');
        }

        if ($type === 'firma') {
            $residente->firma_path = "biometrics/{$filename}";
        } else {
            $residente->huella_path = "biometrics/{$filename}";
        }

        $residente->save();

        AuditLog::log('CARGA_BIOMETRICO', 'Residente', $id, ['tipo' => $type]);

        return response()->json(['message' => 'Biométrico guardado correctamente', 'path' => "biometrics/{$filename}"]);
    }

    public function update(Request $request, $id)
    {
        $residente = Residente::findOrFail($id);

        return \Illuminate\Support\Facades\DB::transaction(function () use ($request, $residente, $id) {
            // 1. Update Resident basic columns
            $residentData = $request->input('resident_data', []);
            if (!empty($residentData)) {
                $residente->update($residentData);
            }

            // 2. Update or Create HistorialMedico
            $medicalData = $request->input('medical_data', []);
            if (!empty($medicalData)) {
                $medical = $residente->historialMedico()->first();
                if ($medical) {
                    $medical->update($medicalData);
                } else {
                    $residente->historialMedico()->create(array_merge($medicalData, [
                        'idresidentes' => $residente->idresidentes
                    ]));
                }
            }

            // 3. Update or Create Historial (admissions details)
            $historyData = $request->input('history_data', []);
            if (!empty($historyData)) {
                $history = $residente->historial()->first();
                if ($history) {
                    $history->update($historyData);
                } else {
                    $residente->historial()->create(array_merge($historyData, [
                        'idresidentes' => $residente->idresidentes
                    ]));
                }

                // Sync fechaingreso to the active or first record in historiali (HistorialIngreso) table
                if (isset($historyData['fechaingreso'])) {
                    $historialIngreso = \App\Models\HistorialIngreso::where('idresidentes', $residente->idresidentes)
                        ->orderBy('idhistoriali', 'asc')
                        ->first();
                    if ($historialIngreso) {
                        $historialIngreso->update([
                            'fechaingreso' => $historyData['fechaingreso']
                        ]);
                    }
                }
            }

            // 4. Update or Create Guardian/Acudiente
            $guardianData = $request->input('guardian_data', []);
            if (!empty($guardianData)) {
                $guardian = $residente->acudientes()->first();
                if ($guardian) {
                    $guardian->update(array_filter([
                        'nombres' => $guardianData['nombres'] ?? null,
                        'apellidos' => $guardianData['apellidos'] ?? null,
                        'telefono' => $guardianData['telefono'] ?? null,
                        'email' => $guardianData['email'] ?? null,
                        'documento' => $guardianData['documento'] ?? null,
                        'expedicion' => $guardianData['expedicion'] ?? null,
                        'autorizacion' => $guardianData['autorizacion'] ?? null,
                    ]));
                    if (isset($guardianData['parentesco'])) {
                        $residente->acudientes()->updateExistingPivot($guardian->idusuarios, [
                            'parentesco' => $guardianData['parentesco']
                        ]);
                    }
                } else {
                    // Create guardian
                    $guardian = \App\Models\User::where('documento', $guardianData['documento'])->first();
                    if (!$guardian) {
                        $guardian = \App\Models\User::create([
                            'nombres' => $guardianData['nombres'],
                            'apellidos' => $guardianData['apellidos'],
                            'documento' => $guardianData['documento'],
                            'telefono' => $guardianData['telefono'] ?? null,
                            'email' => $guardianData['email'] ?? null,
                            'expedicion' => $guardianData['expedicion'] ?? null,
                            'autorizacion' => $guardianData['autorizacion'] ?? null,
                            'password' => \Illuminate\Support\Facades\Hash::make($guardianData['documento']),
                            'idroles' => 5,
                            'estado' => 'A'
                        ]);
                    }
                    $residente->acudientes()->attach($guardian->idusuarios, [
                        'parentesco' => $guardianData['parentesco'] ?? 'Acudiente'
                    ]);
                }
            }

            // 5. Update or Create CobroPension
            $financialData = $request->input('financial_data', []);
            if (!empty($financialData) && isset($financialData['pension'])) {
                $cobro = $residente->cobrospension()->first();
                if ($cobro) {
                    $cobro->update([
                        'valorcobro' => $financialData['pension']
                    ]);
                } else {
                    $residente->cobrospension()->create([
                        'diacobro' => date('d', strtotime($residente->historial?->fechaingreso ?? now()->toDateString())),
                        'valorcobro' => $financialData['pension'],
                        'idresidentes' => $residente->idresidentes
                    ]);
                }
            }

            // 6. Update or Create Uniforme
            if (!empty($financialData) && isset($financialData['uniforme'])) {
                $uniforme = $residente->uniforme()->first();
                if ($uniforme) {
                    $uniforme->update([
                        'valorcobro' => $financialData['uniforme']
                    ]);
                } else {
                    $residente->uniforme()->create([
                        'fechacobro' => $residente->historial?->fechaingreso ?? now()->toDateString(),
                        'valorcobro' => $financialData['uniforme'],
                        'comentario' => 'Uniforme Inicial',
                        'idresidentes' => $residente->idresidentes
                    ]);
                }
            }

            AuditLog::log('ACTUALIZACION_RESIDENTE', 'Residente', $id, ['datos' => $request->all()]);

            return response()->json([
                'message' => 'Residente actualizado correctamente',
                'residente' => Residente::with(['acudientes', 'historialMedico', 'historial', 'cobrospension', 'uniforme'])->find($id)
            ]);
        });
    }
}
