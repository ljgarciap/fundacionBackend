<?php

namespace Tests\Feature;

use App\Models\Residente;
use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * AgendaController — control de citas de consultorio (psicología/medicina).
 * Incluye regresión del hallazgo QA 2026-09-05: `agenda.encargado` no
 * existía en el esquema (ver migración
 * 2026_09_05_230000_add_encargado_to_agenda_table.php).
 */
class AgendaTest extends TestCase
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
            $t->string('apellidosr')->nullable();
            $t->char('estado', 1)->default('A');
        });

        Schema::create('agenda', function ($t) {
            $t->increments('idagenda');
            $t->date('fecha');
            $t->time('hora');
            $t->integer('idusuarios');
            $t->char('estado', 1)->default('E');
            $t->integer('idresidentes');
            $t->string('encargado')->nullable();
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
        $this->residente = Residente::create(['documentor' => '1001', 'nombresr' => 'Juan', 'apellidosr' => 'Perez', 'estado' => 'A']);
    }

    protected function tearDown(): void
    {
        foreach (['usuarios', 'residentes', 'agenda', 'bitacora', 'audit_logs'] as $t) {
            Schema::dropIfExists($t);
        }
        parent::tearDown();
    }

    public function test_requires_authentication()
    {
        $this->getJson('/api/agenda')->assertStatus(401);
        $this->postJson('/api/agenda', [])->assertStatus(401);
    }

    public function test_store_creates_appointment_with_encargado()
    {
        $response = $this->actingAs($this->user)->postJson('/api/agenda', [
            'fecha' => '2026-09-10',
            'hora' => '10:00',
            'idresidentes' => $this->residente->idresidentes,
            'encargado' => 'Psicología',
            'idusuarios' => $this->user->idusuarios,
        ]);

        $response->assertStatus(200)->assertJsonPath('message', 'Cita programada correctamente');

        $this->assertDatabaseHas('agenda', [
            'idresidentes' => $this->residente->idresidentes,
            'encargado' => 'Psicología',
        ]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'AGENDA_PROGRAMADA']);
    }

    public function test_store_requires_encargado()
    {
        $response = $this->actingAs($this->user)->postJson('/api/agenda', [
            'fecha' => '2026-09-10', 'hora' => '10:00',
            'idresidentes' => $this->residente->idresidentes, 'idusuarios' => $this->user->idusuarios,
        ]);

        $response->assertStatus(422);
    }

    public function test_index_filters_by_estado_and_encargado()
    {
        \DB::table('agenda')->insert(['fecha' => '2026-09-10', 'hora' => '10:00', 'idusuarios' => $this->user->idusuarios, 'estado' => 'E', 'idresidentes' => $this->residente->idresidentes, 'encargado' => 'Psicología']);
        \DB::table('agenda')->insert(['fecha' => '2026-09-11', 'hora' => '11:00', 'idusuarios' => $this->user->idusuarios, 'estado' => 'A', 'idresidentes' => $this->residente->idresidentes, 'encargado' => 'Medicina']);

        $response = $this->actingAs($this->user)->getJson('/api/agenda?estado=E');
        $response->assertStatus(200)->assertJsonCount(1);

        $response2 = $this->actingAs($this->user)->getJson('/api/agenda?encargado=Medicina');
        $response2->assertStatus(200)->assertJsonCount(1)->assertJsonPath('0.encargado', 'Medicina');
    }

    public function test_update_status_transitions_and_logs_previous_value()
    {
        $idagenda = \DB::table('agenda')->insertGetId(['fecha' => '2026-09-10', 'hora' => '10:00', 'idusuarios' => $this->user->idusuarios, 'estado' => 'E', 'idresidentes' => $this->residente->idresidentes, 'encargado' => 'Psicología']);

        $response = $this->actingAs($this->user)->patchJson("/api/agenda/{$idagenda}/status", ['estado' => 'A']);

        $response->assertStatus(200);
        $this->assertDatabaseHas('agenda', ['idagenda' => $idagenda, 'estado' => 'A']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'AGENDA_ESTADO_CAMBIO']);
    }

    public function test_update_status_rejects_invalid_estado()
    {
        $idagenda = \DB::table('agenda')->insertGetId(['fecha' => '2026-09-10', 'hora' => '10:00', 'idusuarios' => $this->user->idusuarios, 'estado' => 'E', 'idresidentes' => $this->residente->idresidentes, 'encargado' => 'Psicología']);

        $response = $this->actingAs($this->user)->patchJson("/api/agenda/{$idagenda}/status", ['estado' => 'X']);

        $response->assertStatus(422);
    }
}
