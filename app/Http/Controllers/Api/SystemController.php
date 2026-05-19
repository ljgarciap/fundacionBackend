<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Residente;
use App\Models\User;
use App\Models\Historial;
use App\Models\Notificacion;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

class SystemController extends Controller
{
    #[OA\Get(
        path: "/api/system/status",
        summary: "Obtener estado de salud del sistema, datos incompletos y cobranzas",
        tags: ["Sistema"],
        security: [["bearerAuth" => []]],
        responses: [new OA\Response(response: "200", description: "Métricas del sistema")]
    )]
    public function getStatus()
    {
        ini_set('memory_limit', '256M');

        // Residents without acudiente
        $incompleteAcudiente = Residente::doesntHave('acudientes')
            ->select('idresidentes', 'nombresr', 'apellidosr', 'documentor', 'estado')
            ->get();

        // Residents without historial
        $incompleteHistorial = Residente::doesntHave('historial')
            ->select('idresidentes', 'nombresr', 'apellidosr', 'documentor', 'estado')
            ->get();

        // Outstanding laundry balances
        $laundryDebtsSum = \DB::table('cobroslavada')
            ->select('idresidentes', \DB::raw('SUBSTRING_INDEX(GROUP_CONCAT(nuevosaldo ORDER BY idcobroslavada DESC), ",", 1) as current_balance'))
            ->groupBy('idresidentes')
            ->get()
            ->sum(function($item) {
                return (int)$item->current_balance;
            });

        // Residents with pension setups
        $activeWithPension = Residente::where('estado', 'A')
            ->has('cobrospension')
            ->count();

        $activeWithoutPension = Residente::where('estado', 'A')
            ->doesntHave('cobrospension')
            ->count();

        return response()->json([
            'incomplete_acudiente_count' => $incompleteAcudiente->count(),
            'incomplete_acudiente_list' => $incompleteAcudiente,
            'incomplete_historial_count' => $incompleteHistorial->count(),
            'incomplete_historial_list' => $incompleteHistorial,
            'laundry_outstanding_balance' => $laundryDebtsSum,
            'active_with_pension' => $activeWithPension,
            'active_without_pension' => $activeWithoutPension,
            'total_active_residents' => Residente::where('estado', 'A')->count(),
            'total_inactive_residents' => Residente::where('estado', 'I')->count()
        ]);
    }

    #[OA\Post(
        path: "/api/system/autofix",
        summary: "Auto-corregir relaciones faltantes de acudientes e historiales de ingreso",
        tags: ["Sistema"],
        security: [["bearerAuth" => []]],
        responses: [new OA\Response(response: "200", description: "Reporte de auto-corrección")]
    )]
    public function autoFix()
    {
        ini_set('memory_limit', '256M');
        set_time_limit(180);

        // Find or create generic acudiente user
        $genericAcudiente = User::where('documento', '0000000000')
            ->where('idroles', 5)
            ->first();

        if (!$genericAcudiente) {
            $genericAcudiente = User::create([
                'documento' => '0000000000',
                'nombres' => 'ACUDIENTE',
                'apellidos' => 'GENERICO',
                'email' => 'acudiente.generico@jorec-jemr.org',
                'password' => bcrypt('password123'),
                'idroles' => 5, // ACUDIENTE
                'estado' => 'A',
                'telefono' => '0000000000',
                'expedicion' => '0000-00-00',
                'autorizacion' => 1
            ]);
        }

        $residentsFixedAcudiente = [];
        $residentsFixedHistorial = [];

        // 1. Fix missing acudientes
        $noAcudiente = Residente::doesntHave('acudientes')->get();
        foreach ($noAcudiente as $res) {
            $res->acudientes()->attach($genericAcudiente->idusuarios, ['parentesco' => 'Otro']);
            
            // Create system notification/annotation
            Notificacion::create([
                'titulo' => 'Acudiente Genérico Asignado',
                'descripcion' => "Al residente {$res->nombresr} {$res->apellidosr} (C.C. {$res->documentor}) se le asignó el Acudiente Genérico de forma automática por ausencia de acudiente.",
                'tipo' => 'warning',
                'idresidentes' => $res->idresidentes
            ]);

            $residentsFixedAcudiente[] = "{$res->nombresr} {$res->apellidosr}";
        }

        // 2. Fix missing historial
        $noHistorial = Residente::doesntHave('historial')->get();
        foreach ($noHistorial as $res) {
            Historial::create([
                'idresidentes' => $res->idresidentes,
                'fechaingreso' => now()->format('Y-m-d'),
                'motivoi' => 'Ingreso re-establecido automáticamente por el sistema.',
                'tiempoadiccion' => '0',
                'medidatiempo' => 'Años',
                'drogasusadas' => 'N/A',
                'problemas' => 'N/A',
                'carcel' => 'No',
                'fundaciones' => 'No',
                'motivos' => 'N/A',
                'referido' => 'N/A',
                'orientador' => 'SISTEMA',
                'cedorientador' => '00000000'
            ]);

            // Create system notification/annotation
            Notificacion::create([
                'titulo' => 'Historial de Ingreso Auto-Creado',
                'descripcion' => "Al residente {$res->nombresr} {$res->apellidosr} (C.C. {$res->documentor}) se le generó una ficha de ingreso por defecto automáticamente por ausencia de historial.",
                'tipo' => 'warning',
                'idresidentes' => $res->idresidentes
            ]);

            $residentsFixedHistorial[] = "{$res->nombresr} {$res->apellidosr}";
        }

        return response()->json([
            'message' => 'Auto-corrección completada exitosamente.',
            'fixed_acudiente_count' => count($residentsFixedAcudiente),
            'fixed_acudiente_list' => $residentsFixedAcudiente,
            'fixed_historial_count' => count($residentsFixedHistorial),
            'fixed_historial_list' => $residentsFixedHistorial
        ]);
    }

    #[OA\Get(
        path: "/api/system/notifications",
        summary: "Obtener las notificaciones activas del sistema",
        tags: ["Sistema"],
        security: [["bearerAuth" => []]],
        responses: [new OA\Response(response: "200", description: "Listado de notificaciones")]
    )]
    public function getNotifications()
    {
        $notifications = Notificacion::where('estado', 'A')
            ->with(['residente:idresidentes,nombresr,apellidosr,documentor'])
            ->orderBy('fecha_creacion', 'desc')
            ->get();

        return response()->json($notifications);
    }

    #[OA\Post(
        path: "/api/system/notifications/dismiss-all",
        summary: "Descartar todas las notificaciones activas del sistema",
        tags: ["Sistema"],
        security: [["bearerAuth" => []]],
        responses: [new OA\Response(response: "200", description: "Todas las notificaciones descartadas")]
    )]
    public function dismissAllNotifications()
    {
        Notificacion::where('estado', 'A')->update(['estado' => 'I']);

        return response()->json([
            'message' => 'Todas las notificaciones han sido descartadas.'
        ]);
    }

    #[OA\Post(
        path: "/api/system/notifications/{id}/dismiss",
        summary: "Descartar una notificación del sistema",
        tags: ["Sistema"],
        security: [["bearerAuth" => []]],
        parameters: [new OA\Parameter(name: "id", in: "path", required: true, schema: new OA\Schema(type: "integer"))],
        responses: [new OA\Response(response: "200", description: "Notificación descartada")]
    )]
    public function dismissNotification($id)
    {
        $notif = Notificacion::findOrFail($id);
        $notif->estado = 'I';
        $notif->save();

        return response()->json([
            'message' => 'Notificación descartada.'
        ]);
    }
}
