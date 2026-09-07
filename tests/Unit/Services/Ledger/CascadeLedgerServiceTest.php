<?php

namespace Tests\Unit\Services\Ledger;

use App\Services\Ledger\CascadeLedgerService;
use App\Services\Ledger\LedgerChannel;
use App\Services\Ledger\LedgerChannelConfig;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * Tests aislados del servicio de cascada — sin HTTP, sin controllers, sin
 * depender de ningún canal real todavía migrado. Ver
 * docs/specs/consolidacion-cascada-contable.md.
 */
class CascadeLedgerServiceTest extends TestCase
{
    protected CascadeLedgerService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new CascadeLedgerService();

        // Tabla simple, sin join (equivalente a colombia/colpatria/efectivorobert).
        Schema::create('cascade_test_simple', function ($t) {
            $t->increments('idsimple');
            $t->date('fecha');
            $t->integer('valorentrada')->default(0);
            $t->integer('valorsalida')->default(0);
            $t->integer('acumulado')->default(0);
        });

        // Tabla con join a un asiento (equivalente a externa/ahorro/roca/jorec/diezmo).
        Schema::create('cascade_test_asientos', function ($t) {
            $t->increments('idasiento');
            $t->date('fecha');
        });

        Schema::create('cascade_test_joined', function ($t) {
            $t->increments('idjoined');
            $t->integer('valorentrada')->default(0);
            $t->integer('valorsalida')->default(0);
            $t->integer('acumulado')->default(0);
            $t->integer('idasiento');
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('cascade_test_joined');
        Schema::dropIfExists('cascade_test_asientos');
        Schema::dropIfExists('cascade_test_simple');
        parent::tearDown();
    }

    private function simpleConfig(): LedgerChannelConfig
    {
        return new LedgerChannelConfig(
            table: 'cascade_test_simple',
            idColumn: 'idsimple',
            dateColumn: 'fecha',
        );
    }

    private function joinedConfig(): LedgerChannelConfig
    {
        return new LedgerChannelConfig(
            table: 'cascade_test_joined',
            idColumn: 'idjoined',
            dateColumn: 'fecha',
            joinTable: 'cascade_test_asientos',
            joinLocalKey: 'idasiento',
            joinForeignKey: 'idasiento',
        );
    }

    public function test_first_row_of_empty_table_gets_zero_base(): void
    {
        $config = $this->simpleConfig();
        $id = DB::table('cascade_test_simple')->insertGetId([
            'fecha' => '2026-01-10', 'valorentrada' => 500, 'valorsalida' => 0, 'acumulado' => 0,
        ]);

        $this->service->recalculateFrom($config, '2026-01-10', $id);

        $this->assertEquals(500, DB::table('cascade_test_simple')->where('idsimple', $id)->value('acumulado'));
    }

    public function test_backdated_entry_recalculates_only_subsequent_rows(): void
    {
        $config = $this->simpleConfig();

        // Día 1: entrada 1000 -> acumulado 1000.
        $id1 = DB::table('cascade_test_simple')->insertGetId([
            'fecha' => '2026-01-01', 'valorentrada' => 1000, 'valorsalida' => 0, 'acumulado' => 1000,
        ]);
        // Día 3: entrada 200 -> acumulado 1200 (valor que va a quedar obsoleto).
        $id3 = DB::table('cascade_test_simple')->insertGetId([
            'fecha' => '2026-01-03', 'valorentrada' => 200, 'valorsalida' => 0, 'acumulado' => 1200,
        ]);

        // Se inserta retroactivamente una fila del día 2 (salida de 300),
        // con acumulado placeholder en 0 -- así la deja el controller real
        // antes de llamar al servicio.
        $id2 = DB::table('cascade_test_simple')->insertGetId([
            'fecha' => '2026-01-02', 'valorentrada' => 0, 'valorsalida' => 300, 'acumulado' => 0,
        ]);

        $this->service->recalculateFrom($config, '2026-01-02', $id2);

        // Día 1 no se toca: sigue en 1000.
        $this->assertEquals(1000, DB::table('cascade_test_simple')->where('idsimple', $id1)->value('acumulado'));
        // Día 2: 1000 - 300 = 700.
        $this->assertEquals(700, DB::table('cascade_test_simple')->where('idsimple', $id2)->value('acumulado'));
        // Día 3 recalculado en cascada: 700 + 200 = 900 (no 1200, el valor viejo/incorrecto).
        $this->assertEquals(900, DB::table('cascade_test_simple')->where('idsimple', $id3)->value('acumulado'));
    }

    public function test_same_day_tie_break_uses_insertion_order(): void
    {
        $config = $this->simpleConfig();

        $idA = DB::table('cascade_test_simple')->insertGetId([
            'fecha' => '2026-02-01', 'valorentrada' => 100, 'valorsalida' => 0, 'acumulado' => 100,
        ]);
        $this->service->recalculateFrom($config, '2026-02-01', $idA);

        $idB = DB::table('cascade_test_simple')->insertGetId([
            'fecha' => '2026-02-01', 'valorentrada' => 50, 'valorsalida' => 0, 'acumulado' => 0,
        ]);
        $this->service->recalculateFrom($config, '2026-02-01', $idB);

        $this->assertEquals(100, DB::table('cascade_test_simple')->where('idsimple', $idA)->value('acumulado'));
        $this->assertEquals(150, DB::table('cascade_test_simple')->where('idsimple', $idB)->value('acumulado'));
    }

    public function test_joined_channel_reads_fecha_from_asiento_table(): void
    {
        $config = $this->joinedConfig();

        $asiento1 = DB::table('cascade_test_asientos')->insertGetId(['fecha' => '2026-03-01']);
        $id1 = DB::table('cascade_test_joined')->insertGetId([
            'valorentrada' => 1000, 'valorsalida' => 0, 'acumulado' => 1000, 'idasiento' => $asiento1,
        ]);

        // Entrada retroactiva: su fecha real vive en cascade_test_asientos,
        // no en la tabla principal -- el servicio debe resolverla vía join.
        $asiento2 = DB::table('cascade_test_asientos')->insertGetId(['fecha' => '2026-02-15']);
        $id2 = DB::table('cascade_test_joined')->insertGetId([
            'valorentrada' => 0, 'valorsalida' => 400, 'acumulado' => 0, 'idasiento' => $asiento2,
        ]);

        $this->service->recalculateFrom($config, '2026-02-15', $id2);

        $this->assertEquals(-400, DB::table('cascade_test_joined')->where('idjoined', $id2)->value('acumulado'));
        // La fila del asiento1 (fecha posterior) se recalcula en cascada: -400 + 1000 = 600.
        $this->assertEquals(600, DB::table('cascade_test_joined')->where('idjoined', $id1)->value('acumulado'));
    }

    public function test_ledger_channel_resolves_all_eight_known_channels(): void
    {
        $names = ['colombia', 'colpatria', 'efectivo', 'externa', 'ahorro', 'roca', 'jorec', 'diezmo'];

        foreach ($names as $name) {
            $config = LedgerChannel::config($name);
            $this->assertInstanceOf(LedgerChannelConfig::class, $config);
        }
    }

    public function test_ledger_channel_rejects_unknown_name(): void
    {
        $this->expectException(InvalidArgumentException::class);
        LedgerChannel::config('bitcoin');
    }
}
