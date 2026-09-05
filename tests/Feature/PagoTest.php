<?php

namespace Tests\Feature;

use App\Models\AbonoPension;
use App\Models\CobroPension;
use App\Models\Residente;
use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Endpoints manuales de PagoController (abonos/cargos de pensiones,
 * complementarios al cobro automático cubierto en ChargePensionsTest).
 */
class PagoTest extends TestCase
{
    protected $admin;
    protected $residente;
    protected $cobro;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('usuarios', function ($table) {
            $table->increments('idusuarios');
            $table->string('documento');
            $table->string('nombres')->nullable();
            $table->string('apellidos')->nullable();
            $table->string('password')->nullable();
            $table->integer('idroles');
            $table->char('estado', 1)->default('A');
            $table->timestamps();
        });

        Schema::create('residentes', function ($table) {
            $table->increments('idresidentes');
            $table->string('documentor');
            $table->string('nombresr')->nullable();
            $table->string('apellidosr')->nullable();
            $table->string('nomfund')->nullable();
            $table->char('estado', 1)->default('A');
        });

        Schema::create('cobrospension', function ($table) {
            $table->increments('idcobrospension');
            $table->integer('diacobro');
            $table->integer('valorcobro');
            $table->integer('idresidentes');
        });

        Schema::create('abonopensiones', function ($table) {
            $table->increments('idabonopensiones');
            $table->integer('valorinicial')->default(0);
            $table->date('fechaabono');
            $table->integer('abono')->default(0);
            $table->string('comentario');
            $table->integer('idcobrospension');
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

        $this->admin = User::create([
            'documento' => '13514998',
            'nombres' => 'Super',
            'apellidos' => 'Administrador',
            'password' => bcrypt('password'),
            'idroles' => 2,
            'estado' => 'A',
        ]);

        $this->residente = Residente::create(['documentor' => '1001', 'nombresr' => 'Juan', 'apellidosr' => 'Perez', 'estado' => 'A']);
        $this->cobro = CobroPension::create(['diacobro' => 5, 'valorcobro' => 300000, 'idresidentes' => $this->residente->idresidentes]);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('usuarios');
        Schema::dropIfExists('residentes');
        Schema::dropIfExists('cobrospension');
        Schema::dropIfExists('abonopensiones');
        Schema::dropIfExists('audit_logs');

        parent::tearDown();
    }

    public function test_requires_authentication()
    {
        $this->getJson('/api/pagos')->assertStatus(401);
        $this->postJson('/api/pagos/abono', [])->assertStatus(401);
    }

    public function test_index_only_lists_active_and_special_residents_with_running_balance()
    {
        $inactivo = Residente::create(['documentor' => '2002', 'nombresr' => 'Inactivo', 'estado' => 'I']);
        CobroPension::create(['diacobro' => 5, 'valorcobro' => 200000, 'idresidentes' => $inactivo->idresidentes]);

        AbonoPension::create(['valorinicial' => 300000, 'fechaabono' => '2026-09-01', 'abono' => 0, 'comentario' => 'Cobro Automático Mensual', 'idcobrospension' => $this->cobro->idcobrospension]);
        AbonoPension::create(['valorinicial' => 0, 'fechaabono' => '2026-09-03', 'abono' => 100000, 'comentario' => 'Abono parcial', 'idcobrospension' => $this->cobro->idcobrospension]);

        $response = $this->actingAs($this->admin)->getJson('/api/pagos');

        $response->assertStatus(200)->assertJsonCount(1); // el residente inactivo no aparece

        $row = collect($response->json())->firstWhere('idcobrospension', $this->cobro->idcobrospension);
        $this->assertEquals(300000, $row['total_cobrado']);
        $this->assertEquals(100000, $row['total_abonado']);
    }

    public function test_store_abono_registers_a_payment_without_creating_a_new_charge()
    {
        $response = $this->actingAs($this->admin)->postJson('/api/pagos/abono', [
            'idcobrospension' => $this->cobro->idcobrospension,
            'abono' => 150000,
            'fechaabono' => '2026-09-05',
            'comentario' => 'Pago parcial en efectivo',
        ]);

        $response->assertStatus(200)->assertJsonPath('message', 'Abono registrado correctamente');

        $this->assertDatabaseHas('abonopensiones', [
            'idcobrospension' => $this->cobro->idcobrospension,
            'valorinicial' => 0, // es un abono, no un cargo nuevo
            'abono' => 150000,
            'comentario' => 'Pago parcial en efectivo',
        ]);

        $this->assertDatabaseHas('audit_logs', ['action' => 'PAGO_PENSION']);
    }

    public function test_store_cargo_registers_a_new_charge_with_default_comment()
    {
        $response = $this->actingAs($this->admin)->postJson('/api/pagos/cargo', [
            'idcobrospension' => $this->cobro->idcobrospension,
            'valorinicial' => 300000,
            'fechaabono' => '2026-09-05',
        ]);

        $response->assertStatus(200)->assertJsonPath('message', 'Cargo registrado correctamente');

        $this->assertDatabaseHas('abonopensiones', [
            'idcobrospension' => $this->cobro->idcobrospension,
            'valorinicial' => 300000,
            'abono' => 0,
            'comentario' => 'Cobro mensual', // default cuando no se manda comentario
        ]);

        $this->assertDatabaseHas('audit_logs', ['action' => 'CARGO_PENSION']);
    }

    public function test_rejects_abono_for_a_charge_that_does_not_exist()
    {
        $response = $this->actingAs($this->admin)->postJson('/api/pagos/abono', [
            'idcobrospension' => 99999,
            'abono' => 100000,
            'fechaabono' => '2026-09-05',
        ]);

        $response->assertStatus(422);
    }

    public function test_rejects_negative_abono()
    {
        $response = $this->actingAs($this->admin)->postJson('/api/pagos/abono', [
            'idcobrospension' => $this->cobro->idcobrospension,
            'abono' => -50000,
            'fechaabono' => '2026-09-05',
        ]);

        $response->assertStatus(422);
    }

    public function test_get_abonos_orders_most_recent_first()
    {
        AbonoPension::create(['valorinicial' => 300000, 'fechaabono' => '2026-09-01', 'abono' => 0, 'comentario' => 'Cobro Automático Mensual', 'idcobrospension' => $this->cobro->idcobrospension]);
        AbonoPension::create(['valorinicial' => 0, 'fechaabono' => '2026-09-03', 'abono' => 100000, 'comentario' => 'Abono 1', 'idcobrospension' => $this->cobro->idcobrospension]);

        $response = $this->actingAs($this->admin)->getJson("/api/pagos/{$this->cobro->idcobrospension}/abonos");

        $response->assertStatus(200)->assertJsonCount(2);
        $this->assertEquals('2026-09-03', substr($response->json('0.fechaabono'), 0, 10));
    }
}
