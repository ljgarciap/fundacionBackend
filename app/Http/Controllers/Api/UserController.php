<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\User;
use App\Models\Practicante;
use App\Models\AuditLog;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use OpenApi\Attributes as OA;

class UserController extends Controller
{
    #[OA\Get(
        path: "/api/usuarios",
        summary: "Listar todos los usuarios administrativos y de planta",
        tags: ["Usuarios"],
        security: [["bearerAuth" => []]],
        responses: [new OA\Response(response: "200", description: "Lista de usuarios")]
    )]
    public function index(Request $request)
    {
        // Get all users, optionally filtering out acudientes (role 5) if they only want staff.
        // But to be robust, we allow viewing all and filtering by role if requested.
        $query = User::orderBy('nombres', 'asc');

        if ($request->has('role_filter')) {
            $query->where('idroles', $request->role_filter);
        }

        $users = $query->get()->map(function ($user) {
            $user->role_name = $user->getRoleName();
            return $user;
        });

        return response()->json($users);
    }

    #[OA\Post(
        path: "/api/usuarios",
        summary: "Crear un nuevo usuario con rol administrativo o practicante",
        tags: ["Usuarios"],
        security: [["bearerAuth" => []]],
        responses: [
            new OA\Response(response: "201", description: "Usuario creado exitosamente"),
            new OA\Response(response: "422", description: "Error de validación")
        ]
    )]
    public function store(Request $request)
    {
        $validated = $request->validate([
            'documento' => 'required|string|max:45|unique:usuarios,documento',
            'nombres' => 'required|string|max:250',
            'apellidos' => 'required|string|max:250',
            'email' => 'nullable|email|max:250',
            'telefono' => 'nullable|string|max:45',
            'idroles' => 'required|integer|in:1,2,3,4,6,7,8,9', // BDA, Sadmin, Admin, Planta, Terapeuta, Practicante, Minutas, Cajero
            'password' => 'nullable|string|min:4',
            
            // Academic details if role is Practicante (role ID 7)
            'eps' => 'nullable|string|max:100',
            'universidad' => 'nullable|string|max:200',
            'carrera' => 'nullable|string|max:100',
            'semestre' => 'nullable|string|max:10',
            'fechanacimiento' => 'nullable|date',
        ]);

        return DB::transaction(function () use ($validated, $request) {
            // Password defaults to their documento if not specified
            $rawPassword = $validated['password'] ?? $validated['documento'];
            
            // 1. Create User
            $user = User::create([
                'documento' => $validated['documento'],
                'nombres' => $validated['nombres'],
                'apellidos' => $validated['apellidos'],
                'email' => $validated['email'] ?? null,
                'telefono' => $validated['telefono'] ?? null,
                'idroles' => $validated['idroles'],
                'password' => Hash::make($rawPassword),
                'estado' => 'A'
            ]);

            // 2. Structural Parity: Insert legacy MD5 hash into validation table (for original PHP systems)
            DB::table('validacion')->insert([
                'idusuarios' => $user->idusuarios,
                'password' => md5($rawPassword)
            ]);

            // 3. If role is Practicante (ID 7), also create in the legacy 'practicantes' table
            if ($validated['idroles'] == 7) {
                Practicante::create([
                    'documentop' => $validated['documento'],
                    'nombresp' => $validated['nombres'],
                    'apellidosp' => $validated['apellidos'],
                    'telefono' => $validated['telefono'] ?? '',
                    'email' => $validated['email'] ?? '',
                    'eps' => $validated['eps'] ?? 'N/A',
                    'estado' => 'A',
                    'universidad' => $validated['universidad'] ?? '',
                    'carrera' => $validated['carrera'] ?? 'Psicología',
                    'semestre' => $validated['semestre'] ?? '',
                    'fechanacimiento' => $validated['fechanacimiento'] ?? date('Y-m-d')
                ]);
            }

            AuditLog::log(
                "Creó usuario: {$user->nombres} {$user->apellidos} (Rol: {$user->getRoleName()})",
                'Usuario',
                $user->idusuarios
            );

            return response()->json([
                'message' => 'Usuario creado correctamente',
                'user' => $user
            ], 201);
        });
    }

    #[OA\Put(
        path: "/api/usuarios/{id}",
        summary: "Actualizar datos de un usuario",
        tags: ["Usuarios"],
        security: [["bearerAuth" => []]],
        responses: [new OA\Response(response: "200", description: "Usuario actualizado")]
    )]
    public function update(Request $request, $id)
    {
        $user = User::findOrFail($id);

        $validated = $request->validate([
            'documento' => 'required|string|max:45|unique:usuarios,documento,' . $id . ',idusuarios',
            'nombres' => 'required|string|max:250',
            'apellidos' => 'required|string|max:250',
            'email' => 'nullable|email|max:250',
            'telefono' => 'nullable|string|max:45',
            'idroles' => 'required|integer|in:1,2,3,4,6,7,8,9',
            'password' => 'nullable|string|min:4',
            
            // Academic details if role is Practicante
            'eps' => 'nullable|string|max:100',
            'universidad' => 'nullable|string|max:200',
            'carrera' => 'nullable|string|max:100',
            'semestre' => 'nullable|string|max:10',
            'fechanacimiento' => 'nullable|date',
        ]);

        return DB::transaction(function () use ($validated, $user) {
            $user->update([
                'documento' => $validated['documento'],
                'nombres' => $validated['nombres'],
                'apellidos' => $validated['apellidos'],
                'email' => $validated['email'] ?? $user->email,
                'telefono' => $validated['telefono'] ?? $user->telefono,
                'idroles' => $validated['idroles']
            ]);

            // Handle password updates if supplied
            if (!empty($validated['password'])) {
                $user->password = Hash::make($validated['password']);
                $user->save();

                // Update legacy validation table
                DB::table('validacion')
                    ->where('idusuarios', $user->idusuarios)
                    ->update(['password' => md5($validated['password'])]);
            }

            // Sync with Practicantes table if they are a Practicante
            if ($validated['idroles'] == 7) {
                $practicante = Practicante::where('documentop', $validated['documento'])->first();
                $practicanteData = [
                    'documentop' => $validated['documento'],
                    'nombresp' => $validated['nombres'],
                    'apellidosp' => $validated['apellidos'],
                    'telefono' => $validated['telefono'] ?? '',
                    'email' => $validated['email'] ?? '',
                    'eps' => $validated['eps'] ?? 'N/A',
                    'universidad' => $validated['universidad'] ?? '',
                    'carrera' => $validated['carrera'] ?? 'Psicología',
                    'semestre' => $validated['semestre'] ?? '',
                    'fechanacimiento' => $validated['fechanacimiento'] ?? date('Y-m-d')
                ];

                if ($practicante) {
                    $practicante->update($practicanteData);
                } else {
                    $practicanteData['estado'] = 'A';
                    Practicante::create($practicanteData);
                }
            }

            AuditLog::log(
                "Actualizó datos de usuario: {$user->nombres} {$user->apellidos}",
                'Usuario',
                $user->idusuarios
            );

            return response()->json([
                'message' => 'Usuario actualizado correctamente',
                'user' => $user
            ]);
        });
    }

    #[OA\Patch(
        path: "/api/usuarios/{id}/estado",
        summary: "Activar o desactivar usuario",
        tags: ["Usuarios"],
        security: [["bearerAuth" => []]],
        responses: [new OA\Response(response: "200", description: "Estado actualizado")]
    )]
    public function updateEstado(Request $request, $id)
    {
        $user = User::findOrFail($id);
        $request->validate(['estado' => 'required|in:A,I']);

        $user->update(['estado' => $request->estado]);

        // Sync state to practicantes if applicable
        if ($user->idroles == 7) {
            Practicante::where('documentop', $user->documento)->update(['estado' => $request->estado]);
        }

        $accion = $request->estado === 'A' ? 'activó' : 'desactivó';
        AuditLog::log(
            "Se {$accion} el usuario: {$user->nombres} {$user->apellidos}",
            'Usuario',
            $user->idusuarios
        );

        return response()->json([
            'message' => "Usuario {$accion} correctamente",
            'user' => $user
        ]);
    }
}
