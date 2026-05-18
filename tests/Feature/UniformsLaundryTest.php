<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Residente;
use App\Models\Uniforme;
use App\Models\AbonoUniforme;
use App\Models\CobrosLavada;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class UniformsLaundryTest extends TestCase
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

        Schema::create('residentes', function ($table) {
            $table->increments('idresidentes');
            $table->string('nombresr');
            $table->string('apellidosr');
            $table->string('estado', 1)->default('A');
            $table->string('nomfund', 255)->nullable();
        });

        Schema::create('uniformes', function ($table) {
            $table->increments('iduniformes');
            $table->date('fechacobro');
            $table->string('nuevo', 50)->default('Pendiente');
            $table->string('antiguo', 50)->default('Pendiente');
            $table->string('visita', 50)->default('Pendiente');
            $table->string('buzo', 50)->default('Pendiente');
            $table->integer('valorcobro')->default(320000);
            $table->string('comentario', 1500)->nullable();
            $table->integer('idresidentes');
        });

        Schema::create('abonouniformes', function ($table) {
            $table->increments('idabonouniformes');
            $table->date('fechaabono');
            $table->integer('abono');
            $table->integer('iduniformes');
        });

        Schema::create('cobroslavada', function ($table) {
            $table->increments('idcobroslavada');
            $table->date('diacobro');
            $table->integer('valorinicial');
            $table->date('fechaabono')->nullable();
            $table->integer('abono')->default(0);
            $table->integer('nuevosaldo');
            $table->string('nomfund', 255)->nullable();
            $table->integer('idresidentes');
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

        Schema::create('asientos', function ($table) {
            $table->increments('idasientos');
            $table->date('fecha');
            $table->string('concepto');
            $table->string('detalle');
            $table->integer('idtipologia');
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
            'documento' => '12345678',
            'nombres' => 'Uniform',
            'apellidos' => 'Admin',
            'password' => bcrypt('password'),
            'idroles' => 2,
            'estado' => 1,
        ]);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('usuarios');
        Schema::dropIfExists('residentes');
        Schema::dropIfExists('uniformes');
        Schema::dropIfExists('abonouniformes');
        Schema::dropIfExists('cobroslavada');
        Schema::dropIfExists('colombia');
        Schema::dropIfExists('asientos');
        Schema::dropIfExists('audit_logs');

        parent::tearDown();
    }

    public function test_get_uniforms_list()
    {
        // 1. Create resident
        $residente = Residente::create([
            'nombresr' => 'JUAN',
            'apellidosr' => 'PEREZ',
            'estado' => 'A',
            'nomfund' => 'ROC'
        ]);

        // 2. Create uniform record
        $uniforme = Uniforme::create([
            'fechacobro' => '2026-05-17',
            'nuevo' => 'Pendiente',
            'antiguo' => 'Pendiente',
            'visita' => 'Pendiente',
            'buzo' => 'Pendiente',
            'valorcobro' => 320000,
            'comentario' => 'Initial comment',
            'idresidentes' => $residente->idresidentes
        ]);

        // 3. Request index
        $response = $this->actingAs($this->user)
            ->getJson('/api/uniformes');

        $response->assertStatus(200)
            ->assertJsonFragment([
                'nombresr' => 'JUAN',
                'apellidosr' => 'PEREZ',
                'nuevo' => 'Pendiente'
            ]);
    }

    public function test_update_uniform_delivery_status()
    {
        $residente = Residente::create([
            'nombresr' => 'JUAN',
            'apellidosr' => 'PEREZ',
            'estado' => 'A'
        ]);

        $uniforme = Uniforme::create([
            'fechacobro' => '2026-05-17',
            'nuevo' => 'Pendiente',
            'antiguo' => 'Pendiente',
            'visita' => 'Pendiente',
            'buzo' => 'Pendiente',
            'valorcobro' => 320000,
            'idresidentes' => $residente->idresidentes
        ]);

        $response = $this->actingAs($this->user)
            ->putJson("/api/uniformes/{$uniforme->iduniformes}", [
                'nuevo' => 'Entregado',
                'antiguo' => 'Entregado',
                'visita' => 'Entregado',
                'buzo' => 'Entregado',
                'comentario' => 'Todo entregado ok'
            ]);

        $response->assertStatus(200);
        $this->assertDatabaseHas('uniformes', [
            'iduniformes' => $uniforme->iduniformes,
            'nuevo' => 'Entregado',
            'comentario' => 'Todo entregado ok'
        ]);
    }

    public function test_create_uniform_abono_recalculates_balance()
    {
        $residente = Residente::create([
            'nombresr' => 'JUAN',
            'apellidosr' => 'PEREZ',
            'estado' => 'A'
        ]);

        $uniforme = Uniforme::create([
            'fechacobro' => '2026-05-17',
            'nuevo' => 'Pendiente',
            'antiguo' => 'Pendiente',
            'visita' => 'Pendiente',
            'buzo' => 'Pendiente',
            'valorcobro' => 320000,
            'idresidentes' => $residente->idresidentes
        ]);

        // Insert prior ledger balance
        DB::table('colombia')->insert([
            'fecha' => '2026-05-16',
            'concepto' => 'Saldo Inicial',
            'valorentrada' => 500000,
            'valorsalida' => 0,
            'acumulado' => 500000
        ]);

        // Post Abono to Uniform with Colombia bank integration
        $response = $this->actingAs($this->user)
            ->postJson("/api/uniformes/{$uniforme->iduniformes}/abonos", [
                'abono' => 120000,
                'fechaabono' => '2026-05-17',
                'channel' => 'colombia'
            ]);

        $response->assertStatus(201);
        $this->assertDatabaseHas('abonouniformes', [
            'iduniformes' => $uniforme->iduniformes,
            'abono' => 120000
        ]);

        // Verify ledger balance updated correctly
        $this->assertDatabaseHas('colombia', [
            'fecha' => '2026-05-17',
            'valorentrada' => 120000,
            'acumulado' => 620000
        ]);
    }

    public function test_create_laundry_charge()
    {
        $residente = Residente::create([
            'nombresr' => 'CARLOS',
            'apellidosr' => 'GOMEZ',
            'estado' => 'A',
            'nomfund' => 'JOREC'
        ]);

        $response = $this->actingAs($this->user)
            ->postJson('/api/lavadas', [
                'idresidentes' => $residente->idresidentes,
                'valorinicial' => 15000,
                'diacobro' => '2026-05-17'
            ]);

        $response->assertStatus(201);
        $this->assertDatabaseHas('cobroslavada', [
            'idresidentes' => $residente->idresidentes,
            'valorinicial' => 15000,
            'nuevosaldo' => 15000,
            'nomfund' => 'JOREC'
        ]);
    }

    public function test_pay_laundry_charge()
    {
        $residente = Residente::create([
            'nombresr' => 'CARLOS',
            'apellidosr' => 'GOMEZ',
            'estado' => 'A'
        ]);

        $lavada = CobrosLavada::create([
            'diacobro' => '2026-05-17',
            'valorinicial' => 15000,
            'fechaabono' => '2026-05-17',
            'abono' => 0,
            'nuevosaldo' => 15000,
            'nomfund' => 'JOREC',
            'idresidentes' => $residente->idresidentes
        ]);

        DB::table('colombia')->insert([
            'fecha' => '2026-05-16',
            'concepto' => 'Saldo Inicial',
            'valorentrada' => 100000,
            'valorsalida' => 0,
            'acumulado' => 100000
        ]);

        $response = $this->actingAs($this->user)
            ->postJson("/api/lavadas/{$lavada->idcobroslavada}/pagos", [
                'abono' => 10000,
                'fechaabono' => '2026-05-17',
                'channel' => 'colombia'
            ]);

        $response->assertStatus(200);
        $this->assertDatabaseHas('cobroslavada', [
            'idcobroslavada' => $lavada->idcobroslavada,
            'abono' => 10000,
            'nuevosaldo' => 5000
        ]);

        $this->assertDatabaseHas('colombia', [
            'fecha' => '2026-05-17',
            'valorentrada' => 10000,
            'acumulado' => 110000
        ]);
    }
}
