<?php

namespace Tests\Feature;

use App\Models\Residente;
use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * SeguimientoController — timeline clínico de psicología.
 */
class SeguimientoTest extends TestCase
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
            $t->string('password')->nullable();
            $t->integer('idroles');
            $t->char('estado', 1)->default('A');
            $t->timestamps();
        });

        Schema::create('residentes', function ($t) {
            $t->increments('idresidentes');
            $t->string('documentor');
            $t->string('nombresr')->nullable();
            $t->char('estado', 1)->default('A');
        });

        Schema::create('seguimientos', function ($t) {
            $t->increments('idseguimientos');
            $t->date('fecha');
            $t->time('hora');
            $t->string('resumen');
            $t->string('evaluacion');
            $t->string('tecnicas');
            $t->string('tarea');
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
            'documento' => '13514998', 'nombres' => 'Super', 'password' => bcrypt('password'), 'idroles' => 2, 'estado' => 'A',
        ]);
        $this->residente = Residente::create(['documentor' => '1001', 'nombresr' => 'Juan', 'estado' => 'A']);
    }

    protected function tearDown(): void
    {
        foreach (['usuarios', 'residentes', 'seguimientos', 'bitacora', 'audit_logs'] as $t) {
            Schema::dropIfExists($t);
        }
        parent::tearDown();
    }

    public function test_requires_authentication()
    {
        $this->getJson("/api/residentes/{$this->residente->idresidentes}/seguimientos")->assertStatus(401);
        $this->postJson('/api/seguimientos', [])->assertStatus(401);
    }

    public function test_store_records_session_with_authenticated_psychologist()
    {
        $response = $this->actingAs($this->user)->postJson('/api/seguimientos', [
            'idresidentes' => $this->residente->idresidentes,
            'resumen' => 'Sesión de seguimiento',
            'evaluacion' => 'Evolución favorable',
            'tecnicas' => 'Terapia cognitivo-conductual',
            'tarea' => 'Diario de emociones',
            'fecha' => '2026-09-05',
            'hora' => '10:00',
        ]);

        $response->assertStatus(200)->assertJsonPath('message', 'Seguimiento registrado correctamente');

        $this->assertDatabaseHas('seguimientos', [
            'idresidentes' => $this->residente->idresidentes,
            'idusuarios' => $this->user->idusuarios,
        ]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'REGISTRO_PSICOLOGIA']);
    }

    public function test_store_requires_all_clinical_fields()
    {
        $response = $this->actingAs($this->user)->postJson('/api/seguimientos', [
            'idresidentes' => $this->residente->idresidentes,
            'fecha' => '2026-09-05',
            'hora' => '10:00',
            // faltan resumen/evaluacion/tecnicas/tarea
        ]);

        $response->assertStatus(422);
    }

    public function test_index_returns_only_this_residents_sessions_most_recent_first()
    {
        $otro = Residente::create(['documentor' => '2002', 'nombresr' => 'Otro', 'estado' => 'A']);
        \DB::table('seguimientos')->insert(['fecha' => '2026-09-01', 'hora' => '09:00', 'resumen' => 'a', 'evaluacion' => 'a', 'tecnicas' => 'a', 'tarea' => 'a', 'idresidentes' => $this->residente->idresidentes, 'idusuarios' => $this->user->idusuarios]);
        \DB::table('seguimientos')->insert(['fecha' => '2026-09-05', 'hora' => '10:00', 'resumen' => 'b', 'evaluacion' => 'b', 'tecnicas' => 'b', 'tarea' => 'b', 'idresidentes' => $this->residente->idresidentes, 'idusuarios' => $this->user->idusuarios]);
        \DB::table('seguimientos')->insert(['fecha' => '2026-09-05', 'hora' => '11:00', 'resumen' => 'c', 'evaluacion' => 'c', 'tecnicas' => 'c', 'tarea' => 'c', 'idresidentes' => $otro->idresidentes, 'idusuarios' => $this->user->idusuarios]);

        $response = $this->actingAs($this->user)->getJson("/api/residentes/{$this->residente->idresidentes}/seguimientos");

        $response->assertStatus(200)->assertJsonCount(2);
        $this->assertEquals('b', $response->json('0.resumen'));
    }
}
