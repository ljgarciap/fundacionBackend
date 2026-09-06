<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * PracticanteController — registro y gestión de practicantes de psicología.
 */
class PracticanteTest extends TestCase
{
    protected $user;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('usuarios', function ($t) {
            $t->increments('idusuarios');
            $t->string('documento');
            $t->string('nombres')->nullable();
            $t->string('password')->nullable();
            $t->integer('idroles');
            $t->char('estado', 1)->default('A');
            $t->timestamps();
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

        $this->user = User::create([
            'documento' => '13514998', 'nombres' => 'Super', 'password' => bcrypt('password'), 'idroles' => 2, 'estado' => 'A',
        ]);
    }

    protected function tearDown(): void
    {
        foreach (['usuarios', 'practicantes', 'bitacora', 'audit_logs'] as $t) {
            Schema::dropIfExists($t);
        }
        parent::tearDown();
    }

    public function test_requires_authentication()
    {
        $this->getJson('/api/practicantes')->assertStatus(401);
        $this->postJson('/api/practicantes', [])->assertStatus(401);
    }

    public function test_store_creates_practicante_active_by_default()
    {
        $response = $this->actingAs($this->user)->postJson('/api/practicantes', [
            'documentop' => '1098765432',
            'nombresp' => 'Laura',
            'apellidosp' => 'Martinez',
            'universidad' => 'UNAB',
            'carrera' => 'Psicología',
            'semestre' => '9',
        ]);

        $response->assertStatus(201)->assertJsonPath('message', 'Practicante registrado correctamente');
        $this->assertDatabaseHas('practicantes', ['documentop' => '1098765432', 'estado' => 'A']);
        $this->assertDatabaseHas('audit_logs', ['model' => 'Practicante']);
    }

    public function test_store_rejects_duplicate_documento()
    {
        \DB::table('practicantes')->insert(['documentop' => '1098765432', 'nombresp' => 'Laura', 'apellidosp' => 'Martinez', 'estado' => 'A']);

        $response = $this->actingAs($this->user)->postJson('/api/practicantes', [
            'documentop' => '1098765432',
            'nombresp' => 'Otro',
            'apellidosp' => 'Practicante',
        ]);

        $response->assertStatus(422);
    }

    public function test_index_orders_alphabetically()
    {
        \DB::table('practicantes')->insert(['documentop' => '1', 'nombresp' => 'Zoraida', 'apellidosp' => 'Z', 'estado' => 'A']);
        \DB::table('practicantes')->insert(['documentop' => '2', 'nombresp' => 'Ana', 'apellidosp' => 'A', 'estado' => 'A']);

        $response = $this->actingAs($this->user)->getJson('/api/practicantes');

        $response->assertStatus(200)->assertJsonPath('0.nombresp', 'Ana');
    }

    public function test_update_estado_toggles_active_inactive()
    {
        $id = \DB::table('practicantes')->insertGetId(['documentop' => '1', 'nombresp' => 'Laura', 'apellidosp' => 'Martinez', 'estado' => 'A']);

        $response = $this->actingAs($this->user)->patchJson("/api/practicantes/{$id}/estado", ['estado' => 'I']);

        $response->assertStatus(200)->assertJsonPath('message', 'Practicante desactivó correctamente');
        $this->assertDatabaseHas('practicantes', ['idpracticantes' => $id, 'estado' => 'I']);
    }

    public function test_update_estado_rejects_invalid_value()
    {
        $id = \DB::table('practicantes')->insertGetId(['documentop' => '1', 'nombresp' => 'Laura', 'apellidosp' => 'Martinez', 'estado' => 'A']);

        $response = $this->actingAs($this->user)->patchJson("/api/practicantes/{$id}/estado", ['estado' => 'X']);

        $response->assertStatus(422);
    }
}
