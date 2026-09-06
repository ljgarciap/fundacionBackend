<?php

namespace Tests\Feature;

use App\Models\Residente;
use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * ReporteController — Centro de Reportes Analíticos.
 *
 * NOTA: `incomeByMonth()` y la porción "por_mes" de
 * `seguimientosPsicologia()` usan DB::raw("DATE_FORMAT(...)") — sintaxis
 * específica de MySQL que SQLite no soporta (mismo motivo que
 * SystemController::getStatus(), ver SystemTest.php). Sin test unitario acá
 * por esa incompatibilidad de motor, pendiente de validar a mano contra
 * MySQL real en staging (ver plan-corte.md § 3).
 */
class ReporteTest extends TestCase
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
            $t->string('apellidos')->nullable();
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
            $t->string('tipodocumento')->nullable();
            $t->char('estado', 1)->default('A');
        });

        Schema::create('abonopensiones', function ($t) {
            $t->increments('idabonopensiones');
            $t->integer('valorinicial')->default(0);
            $t->date('fechaabono');
            $t->integer('abono')->default(0);
            $t->string('comentario')->nullable();
            $t->integer('idcobrospension');
        });

        Schema::create('venta', function ($t) {
            $t->increments('idventa');
            $t->date('fecha');
            $t->float('valor');
            $t->integer('idresidentes');
            $t->integer('idusuarios')->nullable();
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

        Schema::create('proveedores', function ($t) {
            $t->increments('idproveedores');
            $t->string('nombre');
            $t->integer('estado')->default(1);
        });

        Schema::create('productos', function ($t) {
            $t->increments('idproductos');
            $t->string('detalle');
            $t->integer('valorcompra');
            $t->integer('valorventa');
            $t->integer('idproveedores');
            $t->char('estado', 1)->default('1');
        });

        Schema::create('detallepedido', function ($t) {
            $t->increments('iddetallepedido');
            $t->integer('idproductos');
            $t->integer('cantidad');
            $t->float('valor');
            $t->integer('idpedidos')->default(1);
        });

        Schema::create('detalleventa', function ($t) {
            $t->increments('iddetalleventa');
            $t->integer('cantidad');
            $t->float('valor');
            $t->integer('idproductos');
            $t->integer('idventa');
        });

        Schema::create('historiali', function ($t) {
            $t->increments('idhistoriali');
            $t->date('fechaingreso');
            $t->string('fecharetiro')->default('0000-00-00');
            $t->string('motivo')->default('.');
            $t->integer('idresidentes');
        });

        Schema::create('seguimientos', function ($t) {
            $t->increments('idseguimientos');
            $t->date('fecha');
            $t->time('hora');
            $t->string('resumen')->nullable();
            $t->string('evaluacion')->nullable();
            $t->string('tecnicas')->nullable();
            $t->string('tarea')->nullable();
            $t->integer('idresidentes');
            $t->integer('idusuarios');
        });

        Schema::create('permisos', function ($t) {
            $t->increments('idpermisos');
            $t->string('motivo');
            $t->date('fechasalida');
            $t->string('fechaingreso')->default('0000-00-00');
            $t->string('observaciones')->default('.');
            $t->integer('idresidentes');
        });

        Schema::create('practicantes', function ($t) {
            $t->increments('idpracticantes');
            $t->string('nombresp')->nullable();
            $t->char('estado', 1)->default('A');
        });

        Schema::create('conceptos', function ($t) {
            $t->increments('idconceptos');
            $t->string('nombre', 45);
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

        $this->user = User::create([
            'documento' => '13514998', 'nombres' => 'Super', 'password' => bcrypt('password'), 'idroles' => 2, 'estado' => 'A',
        ]);
        $this->residente = Residente::create(['documentor' => '1001', 'nombresr' => 'Juan', 'apellidosr' => 'Perez', 'nomfund' => 'JEMR', 'estado' => 'A']);
    }

    protected function tearDown(): void
    {
        foreach (['usuarios', 'residentes', 'abonopensiones', 'venta', 'agenda', 'proveedores', 'productos', 'detallepedido', 'detalleventa', 'historiali', 'seguimientos', 'permisos', 'practicantes', 'conceptos', 'bitacora'] as $t) {
            Schema::dropIfExists($t);
        }
        parent::tearDown();
    }

    public function test_requires_authentication()
    {
        $this->getJson('/api/reportes/dashboard')->assertStatus(401);
    }

    public function test_dashboard_stats_aggregates_current_month_only()
    {
        \DB::table('abonopensiones')->insert(['abono' => 100000, 'fechaabono' => now()->toDateString(), 'idcobrospension' => 1]);
        \DB::table('abonopensiones')->insert(['abono' => 50000, 'fechaabono' => '2020-01-01', 'idcobrospension' => 1]); // fuera de mes
        \DB::table('venta')->insert(['fecha' => now()->toDateString(), 'valor' => 30000, 'idresidentes' => $this->residente->idresidentes]);
        \DB::table('agenda')->insert(['fecha' => now()->addDay()->toDateString(), 'hora' => '10:00', 'idusuarios' => $this->user->idusuarios, 'estado' => 'E', 'idresidentes' => $this->residente->idresidentes]);

        $response = $this->actingAs($this->user)->getJson('/api/reportes/dashboard');

        $response->assertStatus(200)
            ->assertJsonPath('active_residents', 1)
            ->assertJsonPath('monthly_income', 100000)
            ->assertJsonPath('monthly_sales', 30000)
            ->assertJsonPath('pending_appointments', 1);
    }

    public function test_inventory_reports_correct_columns_and_computed_stock()
    {
        $prov = \DB::table('proveedores')->insertGetId(['nombre' => 'Distrimayorista', 'estado' => 1]);
        $prod = \DB::table('productos')->insertGetId(['detalle' => 'GASEOSA', 'valorcompra' => 1000, 'valorventa' => 2500, 'idproveedores' => $prov, 'estado' => '1']);
        \DB::table('detallepedido')->insert(['idproductos' => $prod, 'cantidad' => 10, 'valor' => 1000, 'idpedidos' => 1]);
        \DB::table('detalleventa')->insert(['idproductos' => $prod, 'cantidad' => 3, 'valor' => 2500, 'idventa' => 1]);

        $response = $this->actingAs($this->user)->getJson('/api/reportes/inventory');

        $response->assertStatus(200);
        $row = $response->json('0');
        $this->assertEquals('GASEOSA', $row['nombre']);
        $this->assertEquals(2500, $row['precio']);
        $this->assertEquals(7, $row['stock']); // 10 - 3
    }

    public function test_reingresos_excludes_open_intervals_and_filters_by_sede()
    {
        \DB::table('historiali')->insert(['fechaingreso' => '2026-01-01', 'fecharetiro' => '0000-00-00', 'motivo' => '.', 'idresidentes' => $this->residente->idresidentes]); // sigue activo, no cuenta
        \DB::table('historiali')->insert(['fechaingreso' => '2026-01-01', 'fecharetiro' => '2026-06-01', 'motivo' => 'Retiro', 'idresidentes' => $this->residente->idresidentes]);

        $response = $this->actingAs($this->user)->getJson('/api/reportes/reingresos?sede=JEMR');

        $response->assertStatus(200);
        $this->assertCount(1, $response->json('data'));
        $this->assertEquals(1, $response->json('stats.total'));
    }

    public function test_reportepermisos_counts_fuera_vs_retornos()
    {
        \DB::table('permisos')->insert(['motivo' => 'A', 'fechasalida' => '2026-09-01', 'fechaingreso' => '2026-09-02', 'idresidentes' => $this->residente->idresidentes]);
        \DB::table('permisos')->insert(['motivo' => 'B', 'fechasalida' => '2026-09-05', 'fechaingreso' => '0000-00-00', 'idresidentes' => $this->residente->idresidentes]);

        $response = $this->actingAs($this->user)->getJson('/api/reportes/permisos');

        $response->assertStatus(200)
            ->assertJsonPath('total', 2)
            ->assertJsonPath('fuera', 1)
            ->assertJsonPath('retornos', 1);
    }

    public function test_resumen_global_aggregates_all_modules()
    {
        \DB::table('practicantes')->insert(['nombresp' => 'Laura', 'estado' => 'A']);
        \DB::table('conceptos')->insert(['nombre' => 'PENSION']);
        \DB::table('seguimientos')->insert(['fecha' => '2026-09-01', 'hora' => '10:00', 'idresidentes' => $this->residente->idresidentes, 'idusuarios' => $this->user->idusuarios]);

        $response = $this->actingAs($this->user)->getJson('/api/reportes/resumen');

        $response->assertStatus(200)
            ->assertJsonPath('residentes_activos', 1)
            ->assertJsonPath('sesiones_psicologia', 1)
            ->assertJsonPath('practicantes_activos', 1)
            ->assertJsonPath('conceptos_total', 1);
    }
}
