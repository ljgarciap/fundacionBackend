<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Asiento;
use App\Models\Roca;
use App\Models\Jorec;
use App\Models\Diezmo;
use App\Models\Colombia;
use App\Models\Colpatria;
use App\Models\EfectivoRobert;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DiezmosTest extends TestCase
{
    protected $user;

    protected function setUp(): void
    {
        parent::setUp();

        // 1. Create SQLite tables programmatically
        Schema::create('usuarios', function ($table) {
            $table->increments('idusuarios');
            $table->string('documento');
            $table->string('nombres');
            $table->string('apellidos');
            $table->string('email')->nullable();
            $table->string('password')->nullable();
            $table->integer('idroles');
            $table->integer('estado')->default(1);
            $table->timestamps();
        });

        Schema::create('asientos', function ($table) {
            $table->increments('idasientos');
            $table->date('fecha');
            $table->string('concepto');
            $table->string('detalle');
            $table->integer('idtipologia');
        });

        Schema::create('roca', function ($table) {
            $table->increments('idroca');
            $table->integer('valorentrada')->default(0);
            $table->integer('valorsalida')->default(0);
            $table->integer('acumulado')->default(0);
            $table->integer('idasientos');
        });

        Schema::create('jorec', function ($table) {
            $table->increments('idjorec');
            $table->integer('valorentrada')->default(0);
            $table->integer('valorsalida')->default(0);
            $table->integer('acumulado')->default(0);
            $table->integer('idasientos');
        });

        Schema::create('diezmos', function ($table) {
            $table->increments('iddiezmos');
            $table->integer('valorentrada')->default(0);
            $table->integer('valorsalida')->default(0);
            $table->integer('acumulado')->default(0);
            $table->integer('idasientos');
        });

        Schema::create('colombia', function ($table) {
            $table->increments('idcolombia');
            $table->date('fecha');
            $table->string('concepto');
            $table->integer('valorentrada')->default(0);
            $table->integer('valorsalida')->default(0);
            $table->integer('acumulado')->default(0);
            $table->integer('idasientos')->nullable();
        });

        Schema::create('colpatria', function ($table) {
            $table->increments('idcolpatria');
            $table->date('fecha');
            $table->string('concepto');
            $table->integer('valorentrada')->default(0);
            $table->integer('valorsalida')->default(0);
            $table->integer('acumulado')->default(0);
            $table->integer('idasientos')->nullable();
        });

        Schema::create('efectivorobert', function ($table) {
            $table->increments('idefectivorobert');
            $table->date('fecha');
            $table->string('concepto');
            $table->integer('valorentrada')->default(0);
            $table->integer('valorsalida')->default(0);
            $table->integer('acumulado')->default(0);
            $table->integer('idasientos')->nullable();
        });

        Schema::create('audit_logs', function ($table) {
            $table->increments('id');
            $table->integer('user_id')->nullable();
            $table->string('action');
            $table->string('model')->nullable();
            $table->integer('model_id')->nullable();
            $table->text('details')->nullable();
            $table->string('ip_address')->nullable();
            $table->timestamps();
        });

        // 2. Create user for authentication
        $this->user = User::create([
            'documento' => '87654321',
            'nombres' => 'Diezmo',
            'apellidos' => 'Admin',
            'password' => bcrypt('password'),
            'idroles' => 2,
            'estado' => 1,
        ]);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('usuarios');
        Schema::dropIfExists('asientos');
        Schema::dropIfExists('roca');
        Schema::dropIfExists('jorec');
        Schema::dropIfExists('diezmos');
        Schema::dropIfExists('colombia');
        Schema::dropIfExists('colpatria');
        Schema::dropIfExists('efectivorobert');
        Schema::dropIfExists('audit_logs');

        parent::tearDown();
    }

    public function test_calculate_diezmos_suggestion()
    {
        // 1. Create seats and physical revenue entries
        $asiento1 = Asiento::create([
            'fecha' => '2026-05-10',
            'concepto' => 'INGRESO ROCA',
            'detalle' => 'Pensión Juan',
            'idtipologia' => 1
        ]);

        Roca::create([
            'valorentrada' => 1500000,
            'valorsalida' => 0,
            'acumulado' => 1500000,
            'idasientos' => $asiento1->idasientos
        ]);

        $asiento2 = Asiento::create([
            'fecha' => '2026-05-12',
            'concepto' => 'INGRESO JOREC',
            'detalle' => 'Pensión Carlos',
            'idtipologia' => 1
        ]);

        Jorec::create([
            'valorentrada' => 500000,
            'valorsalida' => 0,
            'acumulado' => 500000,
            'idasientos' => $asiento2->idasientos
        ]);

        // Prior payout
        $asiento3 = Asiento::create([
            'fecha' => '2026-05-14',
            'concepto' => 'DIEZMO',
            'detalle' => 'Pago a pastor',
            'idtipologia' => 2
        ]);

        Diezmo::create([
            'valorentrada' => 50000,
            'valorsalida' => 0,
            'acumulado' => 50000,
            'idasientos' => $asiento3->idasientos
        ]);

        // Request calculation
        $response = $this->actingAs($this->user)
            ->getJson('/api/diezmos/calculate?fechaini=2026-05-01&fechafin=2026-05-20');

        $response->assertStatus(200)
            ->assertJson([
                'roca_ingresos' => 1500000,
                'jorec_ingresos' => 500000,
                'total_ingresos' => 2000000,
                'diezmo_sugerido' => 200000,
                'diezmo_pagado' => 50000,
                'saldo_pendiente' => 150000
            ]);
    }

    public function test_abono_diezmo_via_colombia()
    {
        // Setup initial balance for Bancolombia
        Colombia::create([
            'fecha' => '2026-05-15',
            'concepto' => 'Saldo Inicial',
            'valorentrada' => 800000,
            'valorsalida' => 0,
            'acumulado' => 800000,
            'idasientos' => null
        ]);

        // Initial tithing balance
        $asientoInit = Asiento::create([
            'fecha' => '2026-05-14',
            'concepto' => 'INITIAL',
            'detalle' => 'Initial',
            'idtipologia' => 1
        ]);
        Diezmo::create([
            'valorentrada' => 10000,
            'valorsalida' => 0,
            'acumulado' => 10000,
            'idasientos' => $asientoInit->idasientos
        ]);

        // Post Abono
        $response = $this->actingAs($this->user)
            ->postJson('/api/diezmos/abono', [
                'abono' => 100000,
                'channel' => 'colombia',
                'fecha' => '2026-05-17',
                'detalle' => 'Pago diezmo del mes'
            ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'monto' => 100000,
                'channel' => 'colombia'
            ]);

        // Assert bank account decremented
        $this->assertDatabaseHas('colombia', [
            'fecha' => '2026-05-17',
            'valorsalida' => 100000,
            'acumulado' => 700000
        ]);

        // Assert tithing fund ledger incremented
        $this->assertDatabaseHas('diezmos', [
            'valorentrada' => 100000,
            'acumulado' => 110000
        ]);
    }

    public function test_abono_diezmo_via_roca()
    {
        // Setup initial balance for Roca daily journal
        $asientoInitRoca = Asiento::create([
            'fecha' => '2026-05-15',
            'concepto' => 'INIT',
            'detalle' => 'INIT',
            'idtipologia' => 1
        ]);
        Roca::create([
            'valorentrada' => 500000,
            'valorsalida' => 0,
            'acumulado' => 500000,
            'idasientos' => $asientoInitRoca->idasientos
        ]);

        // Post Abono
        $response = $this->actingAs($this->user)
            ->postJson('/api/diezmos/abono', [
                'abono' => 80000,
                'channel' => 'roca',
                'fecha' => '2026-05-17',
                'detalle' => 'Pago diezmo Roca'
            ]);

        $response->assertStatus(200);

        // Assert Roca cash register decremented
        $this->assertDatabaseHas('roca', [
            'valorsalida' => 80000,
            'acumulado' => 420000
        ]);

        // Assert tithing ledger incremented
        $this->assertDatabaseHas('diezmos', [
            'valorentrada' => 80000,
            'acumulado' => 80000
        ]);
    }
}
