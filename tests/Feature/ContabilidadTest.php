<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Colombia;
use App\Models\Colpatria;
use App\Models\EfectivoRobert;
use App\Models\Externa;
use App\Models\AsientoEx;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ContabilidadTest extends TestCase
{
    protected $user;

    protected function setUp(): void
    {
        parent::setUp();

        // 1. Create SQLite tables programmatically after parent::setUp() booted the application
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

        Schema::create('colombia', function ($table) {
            $table->increments('idcolombia');
            $table->date('fecha');
            $table->string('concepto');
            $table->integer('valorentrada');
            $table->integer('valorsalida');
            $table->integer('acumulado');
        });

        Schema::create('colpatria', function ($table) {
            $table->increments('idcolpatria');
            $table->date('fecha');
            $table->string('concepto');
            $table->integer('valorentrada');
            $table->integer('valorsalida');
            $table->integer('acumulado');
        });

        Schema::create('efectivorobert', function ($table) {
            $table->increments('idefectivorobert');
            $table->date('fecha');
            $table->string('concepto');
            $table->integer('valorentrada');
            $table->integer('valorsalida');
            $table->integer('acumulado');
        });

        Schema::create('asientosex', function ($table) {
            $table->increments('idasientosex');
            $table->date('fecha');
            $table->string('concepto');
            $table->string('detalle');
            $table->integer('idtipologia');
        });

        Schema::create('externa', function ($table) {
            $table->increments('idexterna');
            $table->integer('valorentrada');
            $table->integer('valorsalida');
            $table->integer('acumulado');
            $table->integer('idasientosex');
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

        // 2. Create user for Sanctum authentication
        $this->user = User::create([
            'documento' => '12345678',
            'nombres' => 'Test',
            'apellidos' => 'User',
            'password' => bcrypt('password'),
            'idroles' => 2, // SADMIN
            'estado' => 1,
        ]);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('usuarios');
        Schema::dropIfExists('colombia');
        Schema::dropIfExists('colpatria');
        Schema::dropIfExists('efectivorobert');
        Schema::dropIfExists('asientosex');
        Schema::dropIfExists('externa');
        Schema::dropIfExists('audit_logs');
        
        parent::tearDown();
    }

    public function test_get_balances()
    {
        // Seed some entries
        Colombia::create(['fecha' => '2026-05-10', 'concepto' => 'DEPOSIT', 'valorentrada' => 1000, 'valorsalida' => 0, 'acumulado' => 1000]);
        Colpatria::create(['fecha' => '2026-05-11', 'concepto' => 'DEPOSIT', 'valorentrada' => 500, 'valorsalida' => 0, 'acumulado' => 500]);
        EfectivoRobert::create(['fecha' => '2026-05-12', 'concepto' => 'DEPOSIT', 'valorentrada' => 200, 'valorsalida' => 0, 'acumulado' => 200]);

        $asiento = AsientoEx::create(['fecha' => '2026-05-13', 'concepto' => 'DEPOSIT', 'detalle' => 'DANIEL', 'idtipologia' => 1]);
        Externa::create(['valorentrada' => 300, 'valorsalida' => 0, 'acumulado' => 300, 'idasientosex' => $asiento->idasientosex]);

        $response = $this->actingAs($this->user)
            ->getJson('/api/contabilidad/balances');

        $response->assertStatus(200)
            ->assertJson([
                'colombia' => 1000,
                'colpatria' => 500,
                'efectivo' => 200,
                'externa' => 300,
            ]);
    }

    public function test_store_movement_calculates_balance()
    {
        // 1. Initial Deposit
        Colombia::create(['fecha' => '2026-05-10', 'concepto' => 'DEPOSIT 1', 'valorentrada' => 1000, 'valorsalida' => 0, 'acumulado' => 1000]);

        // 2. New Exit Transaction via API
        $response = $this->actingAs($this->user)
            ->postJson('/api/contabilidad/movimientos', [
                'channel' => 'colombia',
                'fecha' => '2026-05-11',
                'tipologia' => 2, // Salida
                'valor' => 400,
                'concepto' => 'COMPRA SUMINISTROS',
            ]);

        $response->assertStatus(200);

        // Assert record exists and has correct running balance (1000 - 400 = 600)
        $this->assertDatabaseHas('colombia', [
            'concepto' => 'COMPRA SUMINISTROS',
            'valorentrada' => 0,
            'valorsalida' => 400,
            'acumulado' => 600,
        ]);
    }

    public function test_update_historical_movement_recalculates_cascade()
    {
        // Seed 3 sequential entries chronologically
        $row1 = Colombia::create(['fecha' => '2026-05-10', 'concepto' => 'DEPOSIT 1', 'valorentrada' => 1000, 'valorsalida' => 0, 'acumulado' => 1000]);
        $row2 = Colombia::create(['fecha' => '2026-05-11', 'concepto' => 'DEPOSIT 2', 'valorentrada' => 500, 'valorsalida' => 0, 'acumulado' => 1500]);
        $row3 = Colombia::create(['fecha' => '2026-05-12', 'concepto' => 'WITHDRAWAL', 'valorentrada' => 0, 'valorsalida' => 200, 'acumulado' => 1300]);

        // Update the middle entry (row2) to be value = 200 instead of 500
        $response = $this->actingAs($this->user)
            ->putJson('/api/contabilidad/movimientos/' . $row2->idcolombia, [
                'channel' => 'colombia',
                'fecha' => '2026-05-11',
                'tipologia' => 1,
                'valor' => 200,
                'concepto' => 'DEPOSIT 2 MODIFIED',
            ]);

        $response->assertStatus(200);

        // Row 2 balance should now be: 1000 + 200 = 1200
        $this->assertDatabaseHas('colombia', [
            'idcolombia' => $row2->idcolombia,
            'concepto' => 'DEPOSIT 2 MODIFIED',
            'acumulado' => 1200,
        ]);

        // Row 3 balance (subsequent entry) should be updated in cascade: 1200 - 200 = 1000
        $this->assertDatabaseHas('colombia', [
            'idcolombia' => $row3->idcolombia,
            'valorsalida' => 200,
            'acumulado' => 1000,
        ]);
    }
}
