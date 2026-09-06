<?php

namespace Tests\Feature;

use App\Models\Residente;
use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * MinutaController — control de visitantes en portería, con autocompletado
 * predictivo basado en el histórico de visitantes recurrentes.
 */
class MinutaTest extends TestCase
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

        Schema::create('minutas', function ($t) {
            $t->increments('idminutas');
            $t->date('fecha');
            $t->string('visitante');
            $t->string('cedula');
            $t->string('asunto');
            $t->integer('idresidentes');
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
        foreach (['usuarios', 'residentes', 'minutas', 'bitacora', 'audit_logs'] as $t) {
            Schema::dropIfExists($t);
        }
        parent::tearDown();
    }

    public function test_requires_authentication()
    {
        $this->getJson('/api/minutas')->assertStatus(401);
        $this->postJson('/api/minutas', [])->assertStatus(401);
    }

    public function test_store_defaults_fecha_to_today_when_omitted()
    {
        $response = $this->actingAs($this->user)->postJson('/api/minutas', [
            'visitante' => 'Roberto Morales',
            'cedula' => '13476623',
            'asunto' => 'Visita familiar',
            'idresidentes' => $this->residente->idresidentes,
        ]);

        $response->assertStatus(200)->assertJsonPath('message', 'Visita registrada en portería correctamente');

        $this->assertDatabaseHas('minutas', [
            'visitante' => 'Roberto Morales',
            'fecha' => now()->toDateString(),
        ]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'REGISTRO_PORTERIA']);
    }

    public function test_index_search_filters_by_visitante_cedula_or_asunto()
    {
        \DB::table('minutas')->insert(['fecha' => '2026-09-01', 'visitante' => 'Roberto Morales', 'cedula' => '111', 'asunto' => 'Visita', 'idresidentes' => $this->residente->idresidentes]);
        \DB::table('minutas')->insert(['fecha' => '2026-09-02', 'visitante' => 'Maria Gomez', 'cedula' => '222', 'asunto' => 'Entrega de correspondencia', 'idresidentes' => $this->residente->idresidentes]);

        $response = $this->actingAs($this->user)->getJson('/api/minutas?search=correspondencia');

        $response->assertStatus(200);
        $this->assertCount(1, $response->json('data'));
    }

    public function test_index_orders_most_recent_first()
    {
        \DB::table('minutas')->insert(['fecha' => '2026-09-01', 'visitante' => 'A', 'cedula' => '1', 'asunto' => 'x', 'idresidentes' => $this->residente->idresidentes]);
        \DB::table('minutas')->insert(['fecha' => '2026-09-05', 'visitante' => 'B', 'cedula' => '2', 'asunto' => 'y', 'idresidentes' => $this->residente->idresidentes]);

        $response = $this->actingAs($this->user)->getJson('/api/minutas');

        $response->assertStatus(200)->assertJsonPath('data.0.visitante', 'B');
    }

    public function test_visitantes_list_returns_unique_names_ordered()
    {
        \DB::table('minutas')->insert(['fecha' => '2026-09-01', 'visitante' => 'Roberto Morales', 'cedula' => '111', 'asunto' => 'a', 'idresidentes' => $this->residente->idresidentes]);
        \DB::table('minutas')->insert(['fecha' => '2026-09-02', 'visitante' => 'Roberto Morales', 'cedula' => '111', 'asunto' => 'b', 'idresidentes' => $this->residente->idresidentes]);
        \DB::table('minutas')->insert(['fecha' => '2026-09-03', 'visitante' => 'Ana Diaz', 'cedula' => '222', 'asunto' => 'c', 'idresidentes' => $this->residente->idresidentes]);

        $response = $this->actingAs($this->user)->getJson('/api/minutas/visitantes');

        $response->assertStatus(200)->assertJsonCount(2);
        $this->assertEquals('Ana Diaz', $response->json('0.visitante'));
    }
}
