<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Caja general de Ahorro (AhorroController) — acumulado en cascada y 10% de
 * diezmo automático en cada entrada, tal como lo describe consolidado.md.
 */
class AhorroTest extends TestCase
{
    protected $user;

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

        Schema::create('asientosahorro', function ($t) {
            $t->increments('idasientosahorro');
            $t->date('fecha');
            $t->string('concepto');
            $t->string('detalle');
            $t->integer('idtipologia');
        });

        Schema::create('ahorro', function ($t) {
            $t->increments('idahorro');
            $t->integer('valorentrada')->default(0);
            $t->integer('valorsalida')->default(0);
            $t->integer('acumulado')->default(0);
            $t->integer('idasientosahorro');
            $t->integer('diezmo')->default(0);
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
        foreach (['usuarios', 'asientosahorro', 'ahorro', 'audit_logs'] as $t) {
            Schema::dropIfExists($t);
        }
        parent::tearDown();
    }

    public function test_requires_authentication()
    {
        $this->getJson('/api/ahorros')->assertStatus(401);
        $this->postJson('/api/ahorros', [])->assertStatus(401);
    }

    public function test_entrada_calculates_10_percent_tithe_and_updates_acumulado()
    {
        $response = $this->actingAs($this->user)->postJson('/api/ahorros', [
            'fecha' => '2026-09-05',
            'concepto' => 'Donación',
            'detalle' => 'JOREC',
            'idtipologia' => 1, // Entrada
            'valor' => 100000,
        ]);

        $response->assertStatus(200);

        $this->assertDatabaseHas('ahorro', [
            'valorentrada' => 100000,
            'valorsalida' => 0,
            'acumulado' => 100000,
            'diezmo' => 10000,
        ]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'MOVIMIENTO_AHORRO']);
    }

    public function test_salida_does_not_calculate_tithe_and_subtracts_from_acumulado()
    {
        $this->actingAs($this->user)->postJson('/api/ahorros', [
            'fecha' => '2026-09-01', 'concepto' => 'Donación', 'detalle' => 'JOREC', 'idtipologia' => 1, 'valor' => 100000,
        ]);

        $response = $this->actingAs($this->user)->postJson('/api/ahorros', [
            'fecha' => '2026-09-05', 'concepto' => 'Retiro', 'detalle' => 'Compra de insumos', 'idtipologia' => 2, 'valor' => 30000,
        ]);

        $response->assertStatus(200);
        $this->assertDatabaseHas('ahorro', [
            'valorentrada' => 0,
            'valorsalida' => 30000,
            'acumulado' => 70000, // 100000 - 30000
            'diezmo' => 0,
        ]);
    }

    public function test_acumulado_cascades_across_multiple_sequential_movements()
    {
        $this->actingAs($this->user)->postJson('/api/ahorros', ['fecha' => '2026-09-01', 'concepto' => 'A', 'detalle' => 'JOREC', 'idtipologia' => 1, 'valor' => 50000]);
        $this->actingAs($this->user)->postJson('/api/ahorros', ['fecha' => '2026-09-02', 'concepto' => 'B', 'detalle' => 'ROCA', 'idtipologia' => 1, 'valor' => 20000]);
        $this->actingAs($this->user)->postJson('/api/ahorros', ['fecha' => '2026-09-03', 'concepto' => 'C', 'detalle' => 'Gasto', 'idtipologia' => 2, 'valor' => 15000]);

        // 50000 + 20000 - 15000 = 55000
        $response = $this->actingAs($this->user)->getJson('/api/ahorros');
        $response->assertStatus(200)->assertJsonPath('saldo_actual', 55000);
    }

    /**
     * Hallazgo QA 2026-09-06 (comparación en vivo contra el legado
     * ahorrosmovimiento.php, ver docs/memory.md): un movimiento con fecha
     * atrasada respecto al último insertado rompía la cronología del
     * acumulado -- el legado recalcula en cascada TODO el libro, la
     * implementación original solo apilaba sobre el último idahorro.
     */
    public function test_acumulado_stays_chronologically_consistent_with_a_backdated_entry()
    {
        $this->actingAs($this->user)->postJson('/api/ahorros', ['fecha' => '2026-09-01', 'concepto' => 'DIA 1', 'detalle' => 'x', 'idtipologia' => 1, 'valor' => 100000]);
        $this->actingAs($this->user)->postJson('/api/ahorros', ['fecha' => '2026-09-03', 'concepto' => 'DIA 3', 'detalle' => 'x', 'idtipologia' => 1, 'valor' => 50000]);

        // Insertado DESPUES de "dia 3", pero con fecha ANTERIOR (entre dia 1 y dia 3)
        $this->actingAs($this->user)->postJson('/api/ahorros', ['fecha' => '2026-09-02', 'concepto' => 'DIA 2 ATRASADO', 'detalle' => 'x', 'idtipologia' => 1, 'valor' => 20000]);

        // 100000 (dia1) + 20000 (dia2) + 50000 (dia3) = 170000, en orden cronologico
        $this->assertDatabaseHas('ahorro', ['valorentrada' => 100000, 'acumulado' => 100000]);
        $this->assertDatabaseHas('ahorro', ['valorentrada' => 20000, 'acumulado' => 120000]);
        $this->assertDatabaseHas('ahorro', ['valorentrada' => 50000, 'acumulado' => 170000]);

        // El saldo actual reportado tiene que ser el cronologicamente ultimo,
        // no el del ultimo insertado (que fue el dia 2, atrasado)
        $response = $this->actingAs($this->user)->getJson('/api/ahorros');
        $response->assertStatus(200)->assertJsonPath('saldo_actual', 170000);
    }

    public function test_index_search_filters_by_concepto_or_detalle()
    {
        $this->actingAs($this->user)->postJson('/api/ahorros', ['fecha' => '2026-09-01', 'concepto' => 'Donación especial', 'detalle' => 'JOREC', 'idtipologia' => 1, 'valor' => 50000]);
        $this->actingAs($this->user)->postJson('/api/ahorros', ['fecha' => '2026-09-02', 'concepto' => 'Diezmo', 'detalle' => 'ROCA', 'idtipologia' => 1, 'valor' => 20000]);

        $response = $this->actingAs($this->user)->getJson('/api/ahorros?search=JOREC');

        $response->assertStatus(200);
        $this->assertCount(1, $response->json('transacciones.data'));
    }

    public function test_rejects_invalid_idtipologia()
    {
        $response = $this->actingAs($this->user)->postJson('/api/ahorros', [
            'fecha' => '2026-09-05', 'concepto' => 'X', 'detalle' => 'Y', 'idtipologia' => 3, 'valor' => 1000,
        ]);

        $response->assertStatus(422);
    }

    public function test_rejects_negative_valor()
    {
        $response = $this->actingAs($this->user)->postJson('/api/ahorros', [
            'fecha' => '2026-09-05', 'concepto' => 'X', 'detalle' => 'Y', 'idtipologia' => 1, 'valor' => -1000,
        ]);

        $response->assertStatus(422);
    }
}
