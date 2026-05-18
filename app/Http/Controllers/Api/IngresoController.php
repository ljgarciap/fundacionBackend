<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Residente;
use App\Models\Actor;
use App\Models\CobroPension;
use App\Models\AbonoPension;
use App\Models\Uniforme;
use App\Models\HistorialIngreso;
use App\Models\Historial;
use App\Models\User;
use App\Models\Asociacion;
use App\Models\HistorialMedico;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class IngresoController extends Controller
{
    public function store(Request $request)
    {
        return DB::transaction(function () use ($request) {
            // 1. Create or Update Residente
            $residentData = $request->resident_data;
            if (isset($residentData['fechan']) && !isset($residentData['fechanacimiento'])) {
                $residentData['fechanacimiento'] = $residentData['fechan'];
            }
            $residente = Residente::where('documentor', $residentData['documentor'])->first();
            
            if ($residente) {
                $residente->update($residentData);
            } else {
                $residente = Residente::create($residentData);
                // Create Actor (for autocomplete)
                Actor::create(['nombre' => $residente->nombresr . ' ' . $residente->apellidosr]);
            }

            // 2. Create or Retrieve CobroPension
            $cobro = CobroPension::where('idresidentes', $residente->idresidentes)->first();
            if (!$cobro) {
                $cobro = CobroPension::create([
                    'diacobro' => date('d', strtotime($residentData['fechai'])),
                    'valorcobro' => $residentData['pension'],
                    'idresidentes' => $residente->idresidentes
                ]);

                // Create AbonoPension (Initial)
                AbonoPension::create([
                    'valorinicial' => $residentData['pension'],
                    'fechaabono' => $residentData['fechai'],
                    'abono' => 0,
                    'comentario' => 'Pension Inicial',
                    'idcobrospension' => $cobro->idcobrospension
                ]);
            }

            // 3. Create or Retrieve Uniforme
            $uniforme = Uniforme::where('idresidentes', $residente->idresidentes)->first();
            if (!$uniforme) {
                Uniforme::create([
                    'fechacobro' => $residentData['fechai'],
                    'valorcobro' => $residentData['uniforme'] ?? 0,
                    'comentario' => 'Uniforme Inicial',
                    'idresidentes' => $residente->idresidentes
                ]);
            }

            // 4. Create Historiales
            $histIngresoExists = HistorialIngreso::where('idresidentes', $residente->idresidentes)->exists();
            if (!$histIngresoExists) {
                HistorialIngreso::create([
                    'fechaingreso' => $residentData['fechai'],
                    'idresidentes' => $residente->idresidentes
                ]);
            }

            $historialExists = Historial::where('idresidentes', $residente->idresidentes)->exists();
            if (!$historialExists) {
                Historial::create(array_merge($request->history_data ?? [], [
                    'fechaingreso' => $residentData['fechai'],
                    'idresidentes' => $residente->idresidentes,
                    'orientador' => auth()->user()->nombres,
                    'cedorientador' => auth()->user()->documento
                ]));
            }
            
            $medicoExists = HistorialMedico::where('idresidentes', $residente->idresidentes)->exists();
            if (!$medicoExists) {
                HistorialMedico::create(array_merge($request->medical_data ?? [], [
                    'idresidentes' => $residente->idresidentes
                ]));
            }

            // 5. Create or Retrieve Guardian/Acudiente (User)
            $guardianData = $request->guardian_data;
            $guardian = User::where('documento', $guardianData['documento'])->first();

            if (!$guardian) {
                // Guardian doesn't exist, create them as a new user with password equal to their documento
                $guardianData['password'] = Hash::make($guardianData['documento']);
                $guardianData['idroles'] = 5; // Acudiente role
                $guardianData['estado'] = 'A';
                $guardian = User::create($guardianData);
            } else {
                // Guardian already exists (could be a staff member with other roles, or an existing acudiente).
                // We keep their current role to support multi-role, but update their contact details if provided.
                $guardian->update(array_filter([
                    'nombres' => $guardianData['nombres'] ?? null,
                    'apellidos' => $guardianData['apellidos'] ?? null,
                    'telefono' => $guardianData['telefono'] ?? null,
                    'email' => $guardianData['email'] ?? null,
                    'expedicion' => $guardianData['expedicion'] ?? null,
                    'autorizacion' => $guardianData['autorizacion'] ?? null,
                ]));
            }

            // 6. Associate Guardian with Residente (supports multiple associations)
            $asocExists = Asociacion::where('idresidentes', $residente->idresidentes)
                ->where('idusuarios', $guardian->idusuarios)
                ->exists();

            if (!$asocExists) {
                Asociacion::create([
                    'idresidentes' => $residente->idresidentes,
                    'idusuarios' => $guardian->idusuarios,
                    'parentesco' => $guardianData['parentesco'] ?? 'Familiar'
                ]);
            }

            return response()->json([
                'message' => 'Ingreso registrado correctamente',
                'residente' => $residente
            ]);
        });
    }

    public function downloadPdf($id)
    {
        $residente = Residente::findOrFail($id);
        $asoc = Asociacion::where('idresidentes', $id)->firstOrFail();
        $guardian = User::findOrFail($asoc->idusuarios);

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('pdf.consentimiento', [
            'residente' => $residente,
            'guardian' => $guardian
        ]);

        return $pdf->download("consentimiento_{$residente->documentor}.pdf");
    }
}
