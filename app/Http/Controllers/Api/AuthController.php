<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

use OpenApi\Attributes as OA;

class AuthController extends Controller
{
    #[OA\Post(
        path: "/api/login",
        summary: "Iniciar sesión",
        tags: ["Autenticación"]
    )]
    #[OA\RequestBody(
        required: true,
        content: new OA\JsonContent(
            properties: [
                new OA\Property(property: "documento", type: "string"),
                new OA\Property(property: "password", type: "string")
            ]
        )
    )]
    #[OA\Response(response: "200", description: "Token de acceso")]
    public function login(Request $request)
    {
        $request->validate([
            'documento' => 'required',
            'password' => 'required',
        ]);

        $user = User::where('documento', $request->documento)->first();

        if (! $user) {
            return response()->json([
                'message' => 'Credenciales inválidas'
            ], 401);
        }

        $isValid = false;

        // 1. Try modern Bcrypt check (if they have transitioned to modern passwords)
        if ($user->password && Hash::check($request->password, $user->password)) {
            $isValid = true;
        }
        // 2. Fallback to legacy MD5 validation table check
        else {
            $legacyPass = md5($request->password);
            $legacyValid = DB::table('validacion')
                ->where('idusuarios', $user->idusuarios)
                ->where('password', $legacyPass)
                ->exists();

            if ($legacyValid) {
                $isValid = true;
                
                // Auto-upgrade password to modern Bcrypt hash silently
                // to secure the account for all subsequent modern API calls
                $user->password = Hash::make($request->password);
                $user->save();
            }
        }

        if (! $isValid) {
            return response()->json([
                'message' => 'Credenciales inválidas'
            ], 401);
        }

        $primaryRole = $user->getRoleName();
        $isGuardian = DB::table('asociacion')->where('idusuarios', $user->idusuarios)->exists();

        $roles = [$primaryRole];
        if ($isGuardian && !in_array('ACUDIENTE', $roles)) {
            $roles[] = 'ACUDIENTE';
        }

        return response()->json([
            'token' => $user->createToken('auth_token')->plainTextToken,
            'user' => [
                'id' => $user->idusuarios,
                'nombres' => $user->nombres,
                'apellidos' => $user->apellidos,
                'documento' => $user->documento,
                'role' => $primaryRole,
                'roles' => $roles
            ],
        ]);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Sesión cerrada correctamente']);
    }
}
