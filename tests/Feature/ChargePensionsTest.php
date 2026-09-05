<?php

namespace Tests\Feature;

use App\Models\AbonoPension;
use App\Models\CobroPension;
use App\Models\Residente;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Carbon\Carbon;
use Tests\TestCase;

/**
 * Regresión + reglas de negocio del comando programado `pensions:charge`
 * (`routes/console.php`: Schedule::command('pensions:charge')->dailyAt('01:00')).
 *
 * Antes de este archivo el comando crasheaba SIEMPRE con
 * BadMethodCallException ("Call to undefined method
 * App\Models\CobroPension::residente()") — CobroPension no tenía esa
 * relación pese a que ChargePensions::handle() la usa vía whereHas(). Con
 * Big Bang decidido (plan-corte.md § 2) esto habría fallado en silencio
 * todas las noches en producción, sin coexistencia con el legado que lo
 * cubriera. Fix: se agregó la relación `residente()` al modelo (mismo
 * patrón que ya usa `Uniforme::residente()`).
 */
class ChargePensionsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('residentes', function ($table) {
            $table->increments('idresidentes');
            $table->string('documentor');
            $table->string('nombresr')->nullable();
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

        Carbon::setTestNow('2026-09-05');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Schema::dropIfExists('residentes');
        Schema::dropIfExists('cobrospension');
        Schema::dropIfExists('abonopensiones');

        parent::tearDown();
    }

    public function test_charges_active_and_special_residents_whose_diacobro_is_today()
    {
        $activo = Residente::create(['documentor' => '1', 'estado' => 'A']);
        $especial = Residente::create(['documentor' => '2', 'estado' => 'E']);

        $cobroActivo = CobroPension::create(['diacobro' => 5, 'valorcobro' => 300000, 'idresidentes' => $activo->idresidentes]);
        $cobroEspecial = CobroPension::create(['diacobro' => 5, 'valorcobro' => 250000, 'idresidentes' => $especial->idresidentes]);

        Artisan::call('pensions:charge');

        $this->assertDatabaseHas('abonopensiones', [
            'idcobrospension' => $cobroActivo->idcobrospension,
            'valorinicial' => 300000,
            'fechaabono' => '2026-09-05',
            'comentario' => 'Cobro Automático Mensual',
        ]);
        $this->assertDatabaseHas('abonopensiones', [
            'idcobrospension' => $cobroEspecial->idcobrospension,
            'valorinicial' => 250000,
        ]);
        $this->assertStringContainsString('Successfully charged 2 pensions', Artisan::output());
    }

    public function test_does_not_charge_when_diacobro_does_not_match_today()
    {
        $residente = Residente::create(['documentor' => '1', 'estado' => 'A']);
        $cobro = CobroPension::create(['diacobro' => 15, 'valorcobro' => 300000, 'idresidentes' => $residente->idresidentes]);

        Artisan::call('pensions:charge');

        $this->assertDatabaseMissing('abonopensiones', ['idcobrospension' => $cobro->idcobrospension]);
    }

    public function test_does_not_charge_inactive_residents()
    {
        $inactivo = Residente::create(['documentor' => '1', 'estado' => 'I']);
        $cobro = CobroPension::create(['diacobro' => 5, 'valorcobro' => 300000, 'idresidentes' => $inactivo->idresidentes]);

        Artisan::call('pensions:charge');

        $this->assertDatabaseMissing('abonopensiones', ['idcobrospension' => $cobro->idcobrospension]);
    }

    public function test_does_not_double_charge_the_same_day()
    {
        $residente = Residente::create(['documentor' => '1', 'estado' => 'A']);
        $cobro = CobroPension::create(['diacobro' => 5, 'valorcobro' => 300000, 'idresidentes' => $residente->idresidentes]);

        Artisan::call('pensions:charge');
        Artisan::call('pensions:charge'); // ej. el scheduler reintenta o corre dos veces

        $this->assertEquals(1, AbonoPension::where('idcobrospension', $cobro->idcobrospension)->count());
    }

    public function test_charges_again_on_a_new_day_even_if_already_charged_before()
    {
        $residente = Residente::create(['documentor' => '1', 'estado' => 'A']);
        $cobro = CobroPension::create(['diacobro' => 5, 'valorcobro' => 300000, 'idresidentes' => $residente->idresidentes]);

        Artisan::call('pensions:charge'); // 2026-09-05

        Carbon::setTestNow('2026-10-05');
        Artisan::call('pensions:charge'); // mismo día del mes, un mes después

        $this->assertEquals(2, AbonoPension::where('idcobrospension', $cobro->idcobrospension)->count());
    }
}
