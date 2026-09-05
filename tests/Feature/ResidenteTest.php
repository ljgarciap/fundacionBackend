<?php

namespace Tests\Feature;

use App\Models\Residente;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * ResidenteController: listado/filtro, ciclo de vida (Inactivación/
 * Reactivación), historial consolidado, biometría y edición multi-tabla.
 */
class ResidenteTest extends TestCase
{
    protected $user;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('usuarios', function ($t) {
            $t->increments('idusuarios');
            $t->string('documento');
            $t->string('nombres')->nullable();
            $t->string('apellidos')->nullable();
            $t->string('telefono')->nullable();
            $t->string('email')->nullable();
            $t->string('expedicion')->nullable();
            $t->string('autorizacion')->nullable();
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
            $t->string('telefono')->nullable();
            $t->char('estado', 1)->default('A');
            $t->string('firma_path')->nullable();
            $t->string('huella_path')->nullable();
        });

        Schema::create('asociacion', function ($t) {
            $t->increments('idasociacion');
            $t->integer('idresidentes');
            $t->integer('idusuarios');
            $t->string('parentesco')->nullable();
        });

        Schema::create('historial', function ($t) {
            $t->increments('idhistorial');
            $t->date('fechaingreso')->nullable();
            $t->string('motivoi')->nullable();
            $t->integer('idresidentes');
        });

        Schema::create('historialm', function ($t) {
            $t->increments('idhistorialm');
            $t->string('enfermedades')->nullable();
            $t->integer('idresidentes');
        });

        Schema::create('historiali', function ($t) {
            $t->increments('idhistoriali');
            $t->date('fechaingreso');
            $t->string('fecharetiro')->default('0000-00-00');
            $t->string('motivo')->default('.');
            $t->integer('idresidentes');
        });

        Schema::create('cobrospension', function ($t) {
            $t->increments('idcobrospension');
            $t->integer('diacobro');
            $t->integer('valorcobro');
            $t->integer('idresidentes');
        });

        Schema::create('uniformes', function ($t) {
            $t->increments('iduniformes');
            $t->date('fechacobro');
            $t->string('nuevo')->default('Pendiente');
            $t->string('antiguo')->default('Pendiente');
            $t->string('visita')->default('Pendiente');
            $t->string('buzo')->default('Pendiente');
            $t->integer('valorcobro')->default(320000);
            $t->string('comentario');
            $t->integer('idresidentes');
        });

        Schema::create('abonopensiones', function ($t) {
            $t->increments('idabonopensiones');
            $t->integer('valorinicial')->default(0);
            $t->date('fechaabono');
            $t->integer('abono')->default(0);
            $t->string('comentario');
            $t->integer('idcobrospension');
        });

        Schema::create('seguimientos', function ($t) {
            $t->increments('idseguimientos');
            $t->date('fecha');
            $t->integer('idresidentes');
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
        foreach (['usuarios', 'residentes', 'asociacion', 'historial', 'historialm', 'historiali', 'cobrospension', 'uniformes', 'abonopensiones', 'seguimientos', 'audit_logs'] as $t) {
            Schema::dropIfExists($t);
        }
        parent::tearDown();
    }

    public function test_requires_authentication()
    {
        $this->getJson('/api/residentes')->assertStatus(401);
    }

    public function test_index_estado_A_filter_includes_especial()
    {
        Residente::create(['documentor' => '1', 'nombresr' => 'Activo', 'estado' => 'A']);
        Residente::create(['documentor' => '2', 'nombresr' => 'Especial', 'estado' => 'E']);
        Residente::create(['documentor' => '3', 'nombresr' => 'Inactivo', 'estado' => 'I']);

        $response = $this->actingAs($this->user)->getJson('/api/residentes?estado=A');

        $response->assertStatus(200)->assertJsonCount(2);
    }

    public function test_index_estado_I_filter_is_exact()
    {
        Residente::create(['documentor' => '1', 'nombresr' => 'Inactivo', 'estado' => 'I']);
        Residente::create(['documentor' => '2', 'nombresr' => 'Activo', 'estado' => 'A']);

        $response = $this->actingAs($this->user)->getJson('/api/residentes?estado=I');

        $response->assertStatus(200)->assertJsonCount(1);
    }

    public function test_deactivation_closes_the_open_historiali_interval()
    {
        $residente = Residente::create(['documentor' => '1', 'nombresr' => 'Juan', 'estado' => 'A']);
        DB::table('historiali')->insert(['fechaingreso' => '2026-01-01', 'fecharetiro' => '0000-00-00', 'motivo' => '.', 'idresidentes' => $residente->idresidentes]);

        $response = $this->actingAs($this->user)->patchJson("/api/residentes/{$residente->idresidentes}/status", [
            'estado' => 'I', 'motivo' => 'Abandono voluntario', 'fecha' => '2026-09-05',
        ]);

        $response->assertStatus(200);
        $this->assertDatabaseHas('residentes', ['idresidentes' => $residente->idresidentes, 'estado' => 'I']);
        $this->assertDatabaseHas('historiali', ['idresidentes' => $residente->idresidentes, 'fecharetiro' => '2026-09-05', 'motivo' => 'Abandono voluntario']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'CAMBIO_ESTADO']);
    }

    public function test_reactivation_from_inactive_opens_a_new_historiali_interval_and_updates_pension()
    {
        $residente = Residente::create(['documentor' => '1', 'nombresr' => 'Juan', 'estado' => 'I']);
        DB::table('historial')->insert(['fechaingreso' => '2026-01-01', 'idresidentes' => $residente->idresidentes]);
        DB::table('historiali')->insert(['fechaingreso' => '2026-01-01', 'fecharetiro' => '2026-06-01', 'motivo' => 'Retiro previo', 'idresidentes' => $residente->idresidentes]);
        DB::table('cobrospension')->insert(['diacobro' => 5, 'valorcobro' => 200000, 'idresidentes' => $residente->idresidentes]);

        $response = $this->actingAs($this->user)->patchJson("/api/residentes/{$residente->idresidentes}/status", [
            'estado' => 'A', 'motivo' => 'Reingreso voluntario', 'fecha' => '2026-09-05',
            'valor_pension' => 350000, 'dia_cobro' => 10,
        ]);

        $response->assertStatus(200);
        $this->assertDatabaseHas('residentes', ['idresidentes' => $residente->idresidentes, 'estado' => 'A']);
        // Se abre un NUEVO intervalo (reingreso), el viejo con fecharetiro cerrada sigue existiendo
        $this->assertDatabaseCount('historiali', 2);
        $this->assertDatabaseHas('historiali', ['idresidentes' => $residente->idresidentes, 'fechaingreso' => '2026-09-05', 'fecharetiro' => '0000-00-00']);
        $this->assertDatabaseHas('cobrospension', ['idresidentes' => $residente->idresidentes, 'valorcobro' => 350000, 'diacobro' => 10]);
    }

    public function test_transition_between_active_and_especial_does_not_touch_historiali()
    {
        $residente = Residente::create(['documentor' => '1', 'nombresr' => 'Juan', 'estado' => 'A']);
        DB::table('historiali')->insert(['fechaingreso' => '2026-01-01', 'fecharetiro' => '0000-00-00', 'motivo' => '.', 'idresidentes' => $residente->idresidentes]);

        $response = $this->actingAs($this->user)->patchJson("/api/residentes/{$residente->idresidentes}/status", [
            'estado' => 'E', 'motivo' => 'Pase a especial', 'fecha' => '2026-09-05',
        ]);

        $response->assertStatus(200);
        $this->assertDatabaseCount('historiali', 1); // no abre ni cierra intervalo, A/E no es I
        $this->assertDatabaseHas('historiali', ['fecharetiro' => '0000-00-00']);
    }

    public function test_history_returns_intervalos_pagos_y_seguimientos()
    {
        $residente = Residente::create(['documentor' => '1', 'nombresr' => 'Juan', 'estado' => 'A']);
        DB::table('historiali')->insert(['fechaingreso' => '2026-01-01', 'fecharetiro' => '0000-00-00', 'motivo' => '.', 'idresidentes' => $residente->idresidentes]);
        DB::table('seguimientos')->insert(['fecha' => '2026-02-01', 'idresidentes' => $residente->idresidentes]);
        $cobro = DB::table('cobrospension')->insertGetId(['diacobro' => 5, 'valorcobro' => 300000, 'idresidentes' => $residente->idresidentes]);
        DB::table('abonopensiones')->insert(['valorinicial' => 300000, 'fechaabono' => '2026-01-05', 'abono' => 0, 'comentario' => 'x', 'idcobrospension' => $cobro]);

        $response = $this->actingAs($this->user)->getJson("/api/residentes/{$residente->idresidentes}/history");

        $response->assertStatus(200);
        $this->assertCount(1, $response->json('intervalos'));
        $this->assertCount(1, $response->json('pagos'));
        $this->assertCount(1, $response->json('seguimientos'));
    }

    public function test_upload_biometrics_saves_base64_image_and_updates_path()
    {
        Storage::fake('public');
        $residente = Residente::create(['documentor' => '1', 'nombresr' => 'Juan', 'estado' => 'A']);

        $base64 = 'data:image/png;base64,' . base64_encode('contenido-fake-png');

        $response = $this->actingAs($this->user)->postJson("/api/residentes/{$residente->idresidentes}/biometrics", [
            'type' => 'firma',
            'image' => $base64,
        ]);

        $response->assertStatus(200);
        $residente->refresh();
        $this->assertNotNull($residente->firma_path);
        Storage::disk('public')->assertExists($residente->firma_path);
        $this->assertDatabaseHas('audit_logs', ['action' => 'CARGA_BIOMETRICO']);
    }

    public function test_upload_biometrics_rejects_invalid_type()
    {
        $residente = Residente::create(['documentor' => '1', 'nombresr' => 'Juan', 'estado' => 'A']);

        $response = $this->actingAs($this->user)->postJson("/api/residentes/{$residente->idresidentes}/biometrics", [
            'type' => 'foto', // no es firma ni huella
            'image' => 'data:image/png;base64,abc',
        ]);

        $response->assertStatus(422);
    }

    public function test_update_creates_medical_and_history_records_when_missing()
    {
        $residente = Residente::create(['documentor' => '1', 'nombresr' => 'Juan', 'estado' => 'A']);

        $response = $this->actingAs($this->user)->putJson("/api/residentes/{$residente->idresidentes}", [
            'resident_data' => ['telefono' => '3009998888'],
            'medical_data' => ['enfermedades' => 'Ninguna'],
            'history_data' => ['motivoi' => 'Adiccion'],
        ]);

        $response->assertStatus(200);
        $this->assertDatabaseHas('residentes', ['idresidentes' => $residente->idresidentes, 'telefono' => '3009998888']);
        $this->assertDatabaseHas('historialm', ['idresidentes' => $residente->idresidentes, 'enfermedades' => 'Ninguna']);
        $this->assertDatabaseHas('historial', ['idresidentes' => $residente->idresidentes, 'motivoi' => 'Adiccion']);
    }

    public function test_update_creates_new_guardian_and_attaches_association()
    {
        $residente = Residente::create(['documentor' => '1', 'nombresr' => 'Juan', 'estado' => 'A']);

        $response = $this->actingAs($this->user)->putJson("/api/residentes/{$residente->idresidentes}", [
            'guardian_data' => [
                'documento' => '2002', 'nombres' => 'Maria', 'apellidos' => 'Gomez', 'parentesco' => 'Madre',
            ],
        ]);

        $response->assertStatus(200);
        $guardian = User::where('documento', '2002')->first();
        $this->assertNotNull($guardian);
        $this->assertDatabaseHas('asociacion', ['idresidentes' => $residente->idresidentes, 'idusuarios' => $guardian->idusuarios, 'parentesco' => 'Madre']);
    }
}
