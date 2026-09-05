<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Residente;
use App\Models\CobroAlmuerzo;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Facturación de Almuerzos Extra (AlmuerzoController) — incluye la
 * integración contable con recálculo cronológico en cascada, mismo patrón
 * ya usado en Diezmos/Uniformes/Compras.
 */
class AlmuerzoTest extends TestCase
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

        Schema::create('cobroalmuerzos', function ($t) {
            $t->increments('idcobroalmuerzos');
            $t->date('fechaventa');
            $t->integer('valorinicial');
            $t->date('fechaabono')->nullable();
            $t->integer('abono')->default(0);
            $t->integer('saldo');
            $t->string('observaciones')->nullable();
            $t->integer('idresidentes');
        });

        Schema::create('asientos', function ($t) {
            $t->increments('idasientos');
            $t->date('fecha');
            $t->string('concepto');
            $t->string('detalle');
            $t->integer('idtipologia');
        });

        Schema::create('colombia', function ($t) {
            $t->increments('idcolombia');
            $t->date('fecha');
            $t->string('concepto');
            $t->integer('valorentrada')->default(0);
            $t->integer('valorsalida')->default(0);
            $t->integer('acumulado')->default(0);
            $t->integer('idasientos')->nullable();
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
        foreach (['usuarios', 'residentes', 'cobroalmuerzos', 'asientos', 'colombia', 'audit_logs'] as $t) {
            Schema::dropIfExists($t);
        }
        parent::tearDown();
    }

    public function test_requires_authentication()
    {
        $this->getJson('/api/almuerzos')->assertStatus(401);
        $this->postJson('/api/almuerzos', [])->assertStatus(401);
    }

    public function test_index_only_lists_active_and_special_residents()
    {
        $inactivo = Residente::create(['documentor' => '2002', 'nombresr' => 'Inactivo', 'estado' => 'I']);
        CobroAlmuerzo::create(['fechaventa' => '2026-09-01', 'valorinicial' => 15000, 'abono' => 0, 'saldo' => 15000, 'idresidentes' => $inactivo->idresidentes]);
        CobroAlmuerzo::create(['fechaventa' => '2026-09-01', 'valorinicial' => 15000, 'abono' => 0, 'saldo' => 15000, 'idresidentes' => $this->residente->idresidentes]);

        $response = $this->actingAs($this->user)->getJson('/api/almuerzos');
        $response->assertStatus(200)->assertJsonCount(1);
    }

    public function test_store_creates_charge_with_full_balance_pending()
    {
        $response = $this->actingAs($this->user)->postJson('/api/almuerzos', [
            'idresidentes' => $this->residente->idresidentes,
            'valorinicial' => 15000,
            'fechaventa' => '2026-09-05',
            'observaciones' => 'Almuerzo visita familiar',
        ]);

        $response->assertStatus(201)->assertJsonPath('message', 'Cobro de almuerzo registrado correctamente');

        $this->assertDatabaseHas('cobroalmuerzos', [
            'idresidentes' => $this->residente->idresidentes,
            'valorinicial' => 15000,
            'abono' => 0,
            'saldo' => 15000,
        ]);
    }

    public function test_pay_rejects_abono_above_saldo()
    {
        $cobro = CobroAlmuerzo::create(['fechaventa' => '2026-09-01', 'valorinicial' => 15000, 'abono' => 0, 'saldo' => 15000, 'idresidentes' => $this->residente->idresidentes]);

        $response = $this->actingAs($this->user)->postJson("/api/almuerzos/{$cobro->idcobroalmuerzos}/pagos", [
            'abono' => 20000, // supera el saldo
            'fechaabono' => '2026-09-05',
            'channel' => 'none',
        ]);

        $response->assertStatus(422);
    }

    public function test_pay_without_channel_updates_balance_but_touches_no_accounting()
    {
        $cobro = CobroAlmuerzo::create(['fechaventa' => '2026-09-01', 'valorinicial' => 15000, 'abono' => 0, 'saldo' => 15000, 'idresidentes' => $this->residente->idresidentes]);

        $response = $this->actingAs($this->user)->postJson("/api/almuerzos/{$cobro->idcobroalmuerzos}/pagos", [
            'abono' => 5000,
            'fechaabono' => '2026-09-05',
            'channel' => 'none',
        ]);

        $response->assertStatus(200);
        $this->assertDatabaseHas('cobroalmuerzos', [
            'idcobroalmuerzos' => $cobro->idcobroalmuerzos,
            'abono' => 5000,
            'saldo' => 10000,
        ]);
        $this->assertDatabaseCount('asientos', 0);
        $this->assertDatabaseCount('colombia', 0);
    }

    public function test_pay_with_channel_creates_accounting_entry_and_cascades_subsequent_balances()
    {
        $cobro = CobroAlmuerzo::create(['fechaventa' => '2026-09-01', 'valorinicial' => 15000, 'abono' => 0, 'saldo' => 15000, 'idresidentes' => $this->residente->idresidentes]);

        // Saldo bancario inicial + un movimiento POSTERIOR a la fecha del abono
        // (para probar que el recálculo en cascada lo actualiza)
        \DB::table('colombia')->insert(['fecha' => '2026-09-01', 'concepto' => 'Apertura', 'valorentrada' => 100000, 'valorsalida' => 0, 'acumulado' => 100000]);
        \DB::table('colombia')->insert(['fecha' => '2026-09-10', 'concepto' => 'Movimiento posterior', 'valorentrada' => 20000, 'valorsalida' => 0, 'acumulado' => 120000]);

        $response = $this->actingAs($this->user)->postJson("/api/almuerzos/{$cobro->idcobroalmuerzos}/pagos", [
            'abono' => 5000,
            'fechaabono' => '2026-09-05',
            'channel' => 'colombia',
        ]);

        $response->assertStatus(200);

        $this->assertDatabaseHas('asientos', ['concepto' => 'Abono Almuerzo', 'idtipologia' => 1]);
        $this->assertDatabaseHas('colombia', [
            'fecha' => '2026-09-05',
            'valorentrada' => 5000,
            'acumulado' => 105000, // 100000 + 5000
        ]);
        // El movimiento del 09-10, posterior al abono, se recalcula en cascada: 105000 + 20000
        $this->assertDatabaseHas('colombia', [
            'fecha' => '2026-09-10',
            'acumulado' => 125000,
        ]);

        $this->assertDatabaseHas('audit_logs', []); // se registró al menos un log
    }
}
