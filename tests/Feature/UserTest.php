<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * UserController — administración de usuarios (staff/practicantes),
 * incluye la paridad legacy (tabla `validacion`, MD5) y la sincronización
 * con `practicantes` para el rol Practicante (7).
 */
class UserTest extends TestCase
{
    protected $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('usuarios', function ($t) {
            $t->increments('idusuarios');
            $t->string('documento');
            $t->string('nombres')->nullable();
            $t->string('apellidos')->nullable();
            $t->string('email')->nullable();
            $t->string('telefono')->nullable();
            $t->string('expedicion')->nullable();
            $t->string('autorizacion')->nullable();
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

        Schema::create('practicantes', function ($t) {
            $t->increments('idpracticantes');
            $t->string('documentop')->nullable();
            $t->date('fechanacimiento')->nullable();
            $t->string('nombresp')->nullable();
            $t->string('apellidosp')->nullable();
            $t->string('telefono')->nullable();
            $t->string('email')->nullable();
            $t->char('estado', 1)->default('A');
            $t->string('eps')->nullable();
            $t->string('universidad')->nullable();
            $t->string('carrera')->nullable();
            $t->string('semestre')->nullable();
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

        Schema::create('audit_logs', function ($t) {
            $t->increments('id');
            $t->integer('user_id')->nullable();
            $t->string('action');
            $t->string('model')->nullable();
            $t->integer('model_id')->nullable();
            $t->text('details')->nullable();
            $t->string('ip_address')->nullable();
            $t->timestamps();
        });

        $this->admin = User::create([
            'documento' => '13514998', 'nombres' => 'Super', 'apellidos' => 'Admin', 'password' => bcrypt('password'), 'idroles' => 2, 'estado' => 'A',
        ]);
    }

    protected function tearDown(): void
    {
        foreach (['usuarios', 'validacion', 'practicantes', 'bitacora', 'audit_logs'] as $t) {
            Schema::dropIfExists($t);
        }
        parent::tearDown();
    }

    public function test_requires_authentication()
    {
        $this->getJson('/api/usuarios')->assertStatus(401);
    }

    public function test_store_defaults_password_to_documento_and_writes_legacy_md5()
    {
        $response = $this->actingAs($this->admin)->postJson('/api/usuarios', [
            'documento' => '37620619',
            'nombres' => 'Yuleidis',
            'apellidos' => 'Reyes',
            'idroles' => 4, // PLANTA
        ]);

        $response->assertStatus(201);

        $user = User::where('documento', '37620619')->first();
        $this->assertNotNull($user);
        $this->assertTrue(\Hash::check('37620619', $user->password));

        // Paridad legacy: el MD5 en `validacion` tiene que coincidir con el
        // mismo password (el documento), para que el legado siga pudiendo
        // validar esta cuenta si hiciera falta.
        $this->assertDatabaseHas('validacion', [
            'idusuarios' => $user->idusuarios,
            'password' => md5('37620619'),
        ]);
    }

    public function test_store_creates_matching_practicante_record_for_role_7()
    {
        $response = $this->actingAs($this->admin)->postJson('/api/usuarios', [
            'documento' => '1098765432',
            'nombres' => 'Laura',
            'apellidos' => 'Martinez',
            'idroles' => 7, // PRACTICANTE
            'universidad' => 'UNAB',
        ]);

        $response->assertStatus(201);
        $this->assertDatabaseHas('practicantes', [
            'documentop' => '1098765432',
            'nombresp' => 'Laura',
            'universidad' => 'UNAB',
            'estado' => 'A',
        ]);
    }

    public function test_store_rejects_duplicate_documento()
    {
        User::create(['documento' => '111', 'nombres' => 'X', 'password' => bcrypt('x'), 'idroles' => 4, 'estado' => 'A']);

        $response = $this->actingAs($this->admin)->postJson('/api/usuarios', [
            'documento' => '111', 'nombres' => 'Y', 'apellidos' => 'Z', 'idroles' => 4,
        ]);

        $response->assertStatus(422);
    }

    public function test_store_rejects_role_5_acudiente_directly()
    {
        // El rol ACUDIENTE (5) se asigna solo via el flujo de Ingreso/
        // asociacion, no como alta directa de usuario administrativo.
        $response = $this->actingAs($this->admin)->postJson('/api/usuarios', [
            'documento' => '222', 'nombres' => 'X', 'apellidos' => 'Y', 'idroles' => 5,
        ]);

        $response->assertStatus(422);
    }

    public function test_update_changes_password_and_syncs_legacy_md5()
    {
        $user = User::create(['documento' => '111', 'nombres' => 'X', 'apellidos' => 'Y', 'password' => bcrypt('viejo'), 'idroles' => 4, 'estado' => 'A']);
        \DB::table('validacion')->insert(['idusuarios' => $user->idusuarios, 'password' => md5('viejo')]);

        $response = $this->actingAs($this->admin)->putJson("/api/usuarios/{$user->idusuarios}", [
            'documento' => '111', 'nombres' => 'X', 'apellidos' => 'Y', 'idroles' => 4, 'password' => 'nuevoclave',
        ]);

        $response->assertStatus(200);
        $user->refresh();
        $this->assertTrue(\Hash::check('nuevoclave', $user->password));
        $this->assertDatabaseHas('validacion', ['idusuarios' => $user->idusuarios, 'password' => md5('nuevoclave')]);
    }

    public function test_update_status_toggles_and_syncs_practicante()
    {
        $user = User::create(['documento' => '111', 'nombres' => 'Laura', 'apellidos' => 'M', 'password' => bcrypt('x'), 'idroles' => 7, 'estado' => 'A']);
        \DB::table('practicantes')->insert(['documentop' => '111', 'nombresp' => 'Laura', 'apellidosp' => 'M', 'estado' => 'A']);

        $response = $this->actingAs($this->admin)->patchJson("/api/usuarios/{$user->idusuarios}/estado", ['estado' => 'I']);

        $response->assertStatus(200);
        $this->assertDatabaseHas('usuarios', ['idusuarios' => $user->idusuarios, 'estado' => 'I']);
        $this->assertDatabaseHas('practicantes', ['documentop' => '111', 'estado' => 'I']);
    }

    public function test_index_filters_by_role()
    {
        User::create(['documento' => '111', 'nombres' => 'A', 'password' => bcrypt('x'), 'idroles' => 4, 'estado' => 'A']);
        User::create(['documento' => '222', 'nombres' => 'B', 'password' => bcrypt('x'), 'idroles' => 9, 'estado' => 'A']);

        $response = $this->actingAs($this->admin)->getJson('/api/usuarios?role_filter=9');

        $response->assertStatus(200)->assertJsonCount(1);
        $this->assertEquals('CAJERO', $response->json('0.role_name'));
    }
}
