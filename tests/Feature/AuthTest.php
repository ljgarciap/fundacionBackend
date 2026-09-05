<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * AuthController::login — mecanismo de migración transparente MD5 (legado,
 * vía tabla `validacion`) → Bcrypt, ya verificado manualmente el 2026-09-05
 * (ver docs/plan-corte.md § 3). Este archivo cubre el endpoint en sí.
 */
class AuthTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('usuarios', function ($t) {
            $t->increments('idusuarios');
            $t->string('documento');
            $t->string('nombres')->nullable();
            $t->string('apellidos')->nullable();
            $t->string('password')->nullable();
            $t->integer('idroles');
            $t->char('estado', 1)->default('A');
            $t->timestamps();
        });

        Schema::create('validacion', function ($t) {
            $t->increments('idvalidacion');
            $t->string('password')->nullable();
            $t->integer('idusuarios');
        });

        Schema::create('asociacion', function ($t) {
            $t->increments('idasociacion');
            $t->integer('idresidentes');
            $t->integer('idusuarios');
            $t->string('parentesco')->nullable();
        });

        Schema::create('bitacora', function ($t) {
            $t->increments('id');
            $t->integer('user_id')->nullable();
            $t->string('ip_address')->nullable();
            $t->string('method')->nullable();
            $t->string('url')->nullable();
            $t->text('request_body')->nullable();
            $t->integer('response_status')->nullable();
            $t->longText('response_body')->nullable();
            $t->timestamps();
        });

        Schema::create('personal_access_tokens', function ($t) {
            $t->increments('id');
            $t->string('tokenable_type');
            $t->integer('tokenable_id');
            $t->string('name');
            $t->string('token', 64)->unique();
            $t->text('abilities')->nullable();
            $t->timestamp('last_used_at')->nullable();
            $t->timestamp('expires_at')->nullable();
            $t->timestamps();
        });
    }

    protected function tearDown(): void
    {
        foreach (['usuarios', 'validacion', 'asociacion', 'bitacora', 'personal_access_tokens'] as $t) {
            Schema::dropIfExists($t);
        }
        parent::tearDown();
    }

    public function test_login_with_bcrypt_password_succeeds()
    {
        User::create([
            'documento' => '13514998', 'nombres' => 'Super', 'apellidos' => 'Admin',
            'password' => Hash::make('secreto123'), 'idroles' => 2, 'estado' => 'A',
        ]);

        $response = $this->postJson('/api/login', ['documento' => '13514998', 'password' => 'secreto123']);

        $response->assertStatus(200)
            ->assertJsonPath('user.role', 'SADMIN')
            ->assertJsonStructure(['token', 'user']);
    }

    public function test_login_with_legacy_md5_password_succeeds_and_upgrades_to_bcrypt_silently()
    {
        $user = User::create([
            'documento' => '37620619', 'nombres' => 'Yuleidis', 'apellidos' => 'Reyes',
            'password' => '', 'idroles' => 5, 'estado' => 'A',
        ]);
        \DB::table('validacion')->insert(['idusuarios' => $user->idusuarios, 'password' => md5('clavevieja')]);

        $response = $this->postJson('/api/login', ['documento' => '37620619', 'password' => 'clavevieja']);

        $response->assertStatus(200)->assertJsonStructure(['token']);

        $user->refresh();
        $this->assertTrue(Hash::isHashed($user->password));
        $this->assertTrue(Hash::check('clavevieja', $user->password));

        // Segundo login ya usa Bcrypt directo, sin tocar `validacion`
        $response2 = $this->postJson('/api/login', ['documento' => '37620619', 'password' => 'clavevieja']);
        $response2->assertStatus(200);
    }

    public function test_login_rejects_wrong_password()
    {
        User::create([
            'documento' => '13514998', 'nombres' => 'Super', 'password' => Hash::make('correcta'), 'idroles' => 2, 'estado' => 'A',
        ]);

        $response = $this->postJson('/api/login', ['documento' => '13514998', 'password' => 'incorrecta']);

        $response->assertStatus(401)->assertJsonPath('message', 'Credenciales inválidas');
    }

    public function test_login_rejects_nonexistent_documento()
    {
        $response = $this->postJson('/api/login', ['documento' => '00000000', 'password' => 'cualquiera']);
        $response->assertStatus(401);
    }

    public function test_login_marks_guardian_role_when_user_has_an_association()
    {
        $user = User::create([
            'documento' => '2002', 'nombres' => 'Maria', 'password' => Hash::make('clave'), 'idroles' => 4, 'estado' => 'A',
        ]);
        \DB::table('asociacion')->insert(['idresidentes' => 1, 'idusuarios' => $user->idusuarios, 'parentesco' => 'Madre']);

        $response = $this->postJson('/api/login', ['documento' => '2002', 'password' => 'clave']);

        $response->assertStatus(200)
            ->assertJsonPath('user.role', 'PLANTA')
            ->assertJsonPath('user.roles', ['PLANTA', 'ACUDIENTE']);
    }

    public function test_logout_requires_authentication()
    {
        $this->postJson('/api/logout')->assertStatus(401);
    }

    public function test_logout_revokes_current_token()
    {
        User::create([
            'documento' => '13514998', 'nombres' => 'Super', 'password' => Hash::make('secreto123'), 'idroles' => 2, 'estado' => 'A',
        ]);

        // Login real (no actingAs()) — así se genera un token real de
        // personal_access_tokens, no un TransientToken (que no tiene
        // ->delete(), ver AuthController::logout). El frontend siempre
        // autentica por bearer token, nunca por cookie/sesión, así que este
        // es el camino real que corre en producción.
        $login = $this->postJson('/api/login', ['documento' => '13514998', 'password' => 'secreto123']);
        $token = $login->json('token');
        $this->assertDatabaseCount('personal_access_tokens', 1);

        $response = $this->withHeader('Authorization', "Bearer {$token}")->postJson('/api/logout');

        $response->assertStatus(200)->assertJsonPath('message', 'Sesión cerrada correctamente');
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }
}
