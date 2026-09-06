<?php

namespace Tests\Feature;

use App\Models\Residente;
use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * TerapiaController — terapias estructuradas cognitivo-conductual (terapiac)
 * y espiritual/consejería (terapiae).
 */
class TerapiaTest extends TestCase
{
    protected $user;
    protected $residente;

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

        Schema::create('residentes', function ($t) {
            $t->increments('idresidentes');
            $t->string('documentor');
            $t->string('nombresr')->nullable();
            $t->string('apellidosr')->nullable();
            $t->string('nomfund')->nullable();
            $t->char('estado', 1)->default('A');
        });

        Schema::create('terapiac', function ($t) {
            $t->increments('idterapiac');
            $t->date('fecha');
            $t->string('colider');
            $t->string('fallas')->nullable();
            $t->string('observaciones')->nullable();
            $t->string('ayudas')->nullable();
            $t->integer('idresidentes');
        });

        Schema::create('terapiae', function ($t) {
            $t->increments('idterapiae');
            $t->date('fecha');
            $t->time('hora');
            $t->string('resumen')->nullable();
            $t->string('evaluacion')->nullable();
            $t->string('tecnicas')->nullable();
            $t->string('tarea')->nullable();
            $t->integer('idresidentes');
            $t->integer('idusuarios');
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
            'documento' => '13514998', 'nombres' => 'Super', 'apellidos' => 'Admin', 'password' => bcrypt('password'), 'idroles' => 2, 'estado' => 'A',
        ]);
        $this->residente = Residente::create(['documentor' => '1001', 'nombresr' => 'Juan', 'apellidosr' => 'Perez', 'estado' => 'A']);
    }

    protected function tearDown(): void
    {
        foreach (['usuarios', 'residentes', 'terapiac', 'terapiae', 'bitacora', 'audit_logs'] as $t) {
            Schema::dropIfExists($t);
        }
        parent::tearDown();
    }

    public function test_requires_authentication()
    {
        $this->getJson('/api/terapias/cognitiva')->assertStatus(401);
        $this->getJson('/api/terapias/espiritual')->assertStatus(401);
    }

    public function test_store_cognitiva_creates_session()
    {
        $response = $this->actingAs($this->user)->postJson('/api/terapias/cognitiva', [
            'idresidentes' => $this->residente->idresidentes,
            'fecha' => '2026-09-05',
            'colider' => 'Juan Perez',
            'fallas' => 'Falta de respeto',
            'observaciones' => 'Manipula a la familia',
            'ayudas' => 'Orden x 8 días',
        ]);

        $response->assertStatus(201)->assertJsonPath('message', 'Sesión de terapia cognitiva registrada');
        $this->assertDatabaseHas('terapiac', ['idresidentes' => $this->residente->idresidentes, 'colider' => 'Juan Perez']);
        $this->assertDatabaseHas('audit_logs', ['model' => 'TerapiaC']);
    }

    public function test_index_cognitiva_filters_by_resident_and_date_range()
    {
        $otro = Residente::create(['documentor' => '2002', 'nombresr' => 'Otro', 'estado' => 'A']);
        \DB::table('terapiac')->insert(['fecha' => '2026-08-01', 'colider' => 'A', 'idresidentes' => $this->residente->idresidentes]);
        \DB::table('terapiac')->insert(['fecha' => '2026-09-05', 'colider' => 'B', 'idresidentes' => $this->residente->idresidentes]);
        \DB::table('terapiac')->insert(['fecha' => '2026-09-05', 'colider' => 'C', 'idresidentes' => $otro->idresidentes]);

        $response = $this->actingAs($this->user)->getJson("/api/terapias/cognitiva?idresidentes={$this->residente->idresidentes}&desde=2026-09-01");

        $response->assertStatus(200)->assertJsonCount(1)->assertJsonPath('0.colider', 'B');
    }

    public function test_update_cognitiva_only_touches_provided_fields()
    {
        $id = \DB::table('terapiac')->insertGetId(['fecha' => '2026-09-01', 'colider' => 'Original', 'fallas' => 'F1', 'idresidentes' => $this->residente->idresidentes]);

        $response = $this->actingAs($this->user)->putJson("/api/terapias/cognitiva/{$id}", ['fallas' => 'Actualizado']);

        $response->assertStatus(200);
        $this->assertDatabaseHas('terapiac', ['idterapiac' => $id, 'colider' => 'Original', 'fallas' => 'Actualizado']);
    }

    public function test_store_espiritual_creates_session_with_counselor()
    {
        $response = $this->actingAs($this->user)->postJson('/api/terapias/espiritual', [
            'idresidentes' => $this->residente->idresidentes,
            'idusuarios' => $this->user->idusuarios,
            'fecha' => '2026-09-05',
            'hora' => '10:00',
            'resumen' => 'Sesión de consejería',
        ]);

        $response->assertStatus(201)->assertJsonPath('message', 'Sesión de terapia espiritual registrada');
        $this->assertDatabaseHas('terapiae', ['idresidentes' => $this->residente->idresidentes, 'idusuarios' => $this->user->idusuarios]);
    }

    public function test_index_espiritual_includes_counselor_full_name()
    {
        \DB::table('terapiae')->insert(['fecha' => '2026-09-05', 'hora' => '10:00', 'resumen' => 'x', 'idresidentes' => $this->residente->idresidentes, 'idusuarios' => $this->user->idusuarios]);

        $response = $this->actingAs($this->user)->getJson('/api/terapias/espiritual');

        $response->assertStatus(200)->assertJsonPath('0.orientador', 'Super Admin');
    }

    public function test_store_espiritual_validates_hora_format()
    {
        $response = $this->actingAs($this->user)->postJson('/api/terapias/espiritual', [
            'idresidentes' => $this->residente->idresidentes,
            'idusuarios' => $this->user->idusuarios,
            'fecha' => '2026-09-05',
            'hora' => '10 de la mañana', // formato invalido
        ]);

        $response->assertStatus(422);
    }
}
