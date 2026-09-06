<?php

namespace Tests\Feature;

use App\Models\Residente;
use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * PermisoController — control de salidas de residentes (permisos), con
 * estadísticas de quién está actualmente fuera.
 */
class PermisoTest extends TestCase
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
            $t->string('nomfund')->nullable();
            $t->char('estado', 1)->default('A');
        });

        Schema::create('permisos', function ($t) {
            $t->increments('idpermisos');
            $t->string('motivo');
            $t->date('fechasalida');
            $t->string('fechaingreso')->default('0000-00-00');
            $t->string('observaciones')->default('.');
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
        foreach (['usuarios', 'residentes', 'permisos', 'bitacora', 'audit_logs'] as $t) {
            Schema::dropIfExists($t);
        }
        parent::tearDown();
    }

    public function test_requires_authentication()
    {
        $this->getJson('/api/permisos')->assertStatus(401);
        $this->postJson('/api/permisos', [])->assertStatus(401);
    }

    public function test_store_defaults_fechaingreso_and_observaciones()
    {
        $response = $this->actingAs($this->user)->postJson('/api/permisos', [
            'idresidentes' => $this->residente->idresidentes,
            'motivo' => 'Cita médica',
            'fechasalida' => '2026-09-05',
        ]);

        $response->assertStatus(201)->assertJsonPath('message', 'Salida registrada correctamente');

        $this->assertDatabaseHas('permisos', [
            'idresidentes' => $this->residente->idresidentes,
            'fechaingreso' => '0000-00-00',
            'observaciones' => '.',
        ]);
    }

    public function test_store_rejects_fechaingreso_before_fechasalida()
    {
        $response = $this->actingAs($this->user)->postJson('/api/permisos', [
            'idresidentes' => $this->residente->idresidentes,
            'motivo' => 'Cita médica',
            'fechasalida' => '2026-09-05',
            'fechaingreso' => '2026-09-01', // antes de la salida
        ]);

        $response->assertStatus(422);
    }

    public function test_index_filters_by_resident_and_date_range()
    {
        $otro = Residente::create(['documentor' => '2002', 'nombresr' => 'Otro', 'estado' => 'A']);
        \DB::table('permisos')->insert(['motivo' => 'A', 'fechasalida' => '2026-08-01', 'idresidentes' => $this->residente->idresidentes]);
        \DB::table('permisos')->insert(['motivo' => 'B', 'fechasalida' => '2026-09-05', 'idresidentes' => $this->residente->idresidentes]);
        \DB::table('permisos')->insert(['motivo' => 'C', 'fechasalida' => '2026-09-05', 'idresidentes' => $otro->idresidentes]);

        $response = $this->actingAs($this->user)->getJson("/api/permisos?idresidentes={$this->residente->idresidentes}&desde=2026-09-01");

        $response->assertStatus(200)->assertJsonCount(1)->assertJsonPath('0.motivo', 'B');
    }

    public function test_update_registers_return_date()
    {
        $idpermiso = \DB::table('permisos')->insertGetId(['motivo' => 'Cita médica', 'fechasalida' => '2026-09-05', 'idresidentes' => $this->residente->idresidentes]);

        $response = $this->actingAs($this->user)->putJson("/api/permisos/{$idpermiso}", [
            'fechaingreso' => '2026-09-06',
        ]);

        $response->assertStatus(200);
        $this->assertDatabaseHas('permisos', ['idpermisos' => $idpermiso, 'fechaingreso' => '2026-09-06']);
    }

    public function test_stats_counts_currently_out_vs_returned()
    {
        \DB::table('permisos')->insert(['motivo' => 'A', 'fechasalida' => '2026-09-01', 'fechaingreso' => '2026-09-02', 'idresidentes' => $this->residente->idresidentes]); // ya retornó
        \DB::table('permisos')->insert(['motivo' => 'B', 'fechasalida' => '2026-09-05', 'fechaingreso' => '0000-00-00', 'idresidentes' => $this->residente->idresidentes]); // fuera

        $response = $this->actingAs($this->user)->getJson('/api/permisos/stats');

        $response->assertStatus(200)
            ->assertJsonPath('total', 2)
            ->assertJsonPath('fuera', 1)
            ->assertJsonPath('retorno', 1);
        $this->assertCount(1, $response->json('residentes_fuera'));
    }
}
