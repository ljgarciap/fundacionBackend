<?php

namespace Tests\Feature;

use App\Models\Residente;
use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * SystemController — auto-corrección de datos huérfanos y centro de
 * notificaciones del sistema.
 *
 * NOTA: `getStatus()` (endpoint /api/system/status) usa
 * SUBSTRING_INDEX(GROUP_CONCAT(... ORDER BY ...)) — sintaxis específica de
 * MySQL que SQLite no soporta. No tiene test acá por esa incompatibilidad
 * de motor, no por falta de cobertura deliberada: queda pendiente validarlo
 * a mano contra MySQL real (ver plan-corte.md § 3, ambiente de staging).
 */
class SystemTest extends TestCase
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
            $t->string('email')->nullable();
            $t->string('telefono')->nullable();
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
            $t->char('estado', 1)->default('A');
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
            $t->integer('tiempoadiccion')->nullable();
            $t->string('medidatiempo')->nullable();
            $t->string('drogasusadas')->nullable();
            $t->string('problemas')->nullable();
            $t->string('carcel')->nullable();
            $t->string('fundaciones')->nullable();
            $t->string('motivos')->nullable();
            $t->string('referido')->nullable();
            $t->string('orientador')->nullable();
            $t->string('cedorientador')->nullable();
            $t->integer('idresidentes');
        });

        Schema::create('notificaciones', function ($t) {
            $t->increments('idnotificaciones');
            $t->string('titulo');
            $t->text('descripcion');
            $t->string('tipo')->default('warning');
            $t->integer('idresidentes')->nullable();
            $t->char('estado', 1)->default('A');
            $t->timestamp('fecha_creacion')->useCurrent();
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
    }

    protected function tearDown(): void
    {
        foreach (['usuarios', 'residentes', 'asociacion', 'historial', 'notificaciones', 'bitacora'] as $t) {
            Schema::dropIfExists($t);
        }
        parent::tearDown();
    }

    public function test_requires_authentication()
    {
        $this->postJson('/api/system/autofix')->assertStatus(401);
        $this->getJson('/api/system/notifications')->assertStatus(401);
    }

    public function test_autofix_assigns_generic_guardian_to_orphan_residents()
    {
        $residente = Residente::create(['documentor' => '1001', 'nombresr' => 'Juan', 'apellidosr' => 'Perez', 'estado' => 'A']);

        $response = $this->actingAs($this->user)->postJson('/api/system/autofix');

        $response->assertStatus(200);
        $this->assertEquals(1, $response->json('fixed_acudiente_count'));

        $generico = User::where('documento', '0000000000')->first();
        $this->assertNotNull($generico);
        $this->assertDatabaseHas('asociacion', [
            'idresidentes' => $residente->idresidentes,
            'idusuarios' => $generico->idusuarios,
            'parentesco' => 'Otro',
        ]);
        $this->assertDatabaseHas('notificaciones', ['tipo' => 'warning', 'idresidentes' => $residente->idresidentes]);
    }

    public function test_autofix_creates_default_historial_for_residents_missing_it()
    {
        $residente = Residente::create(['documentor' => '1001', 'nombresr' => 'Juan', 'apellidosr' => 'Perez', 'estado' => 'A']);

        $response = $this->actingAs($this->user)->postJson('/api/system/autofix');

        $response->assertStatus(200);
        $this->assertEquals(1, $response->json('fixed_historial_count'));
        $this->assertDatabaseHas('historial', [
            'idresidentes' => $residente->idresidentes,
            'orientador' => 'SISTEMA',
        ]);
    }

    public function test_autofix_reuses_existing_generic_guardian_instead_of_duplicating()
    {
        $r1 = Residente::create(['documentor' => '1001', 'nombresr' => 'A', 'estado' => 'A']);
        $r2 = Residente::create(['documentor' => '1002', 'nombresr' => 'B', 'estado' => 'A']);

        $this->actingAs($this->user)->postJson('/api/system/autofix'); // arregla a r1 y r2, crea el generico
        // Un residente nuevo, huerfano, en un segundo ciclo
        $r3 = Residente::create(['documentor' => '1003', 'nombresr' => 'C', 'estado' => 'A']);
        \DB::table('historial')->insert(['idresidentes' => $r3->idresidentes, 'fechaingreso' => '2026-09-05']); // ya tiene historial, no debe re-crearse

        $this->actingAs($this->user)->postJson('/api/system/autofix');

        $this->assertEquals(1, User::where('documento', '0000000000')->count());
        $this->assertEquals(1, \DB::table('historial')->where('idresidentes', $r3->idresidentes)->count());
    }

    public function test_autofix_does_not_touch_residents_with_complete_data()
    {
        $residente = Residente::create(['documentor' => '1001', 'nombresr' => 'Juan', 'estado' => 'A']);
        $guardian = User::create(['documento' => '2002', 'nombres' => 'Maria', 'password' => bcrypt('x'), 'idroles' => 5, 'estado' => 'A']);
        \DB::table('asociacion')->insert(['idresidentes' => $residente->idresidentes, 'idusuarios' => $guardian->idusuarios, 'parentesco' => 'Madre']);
        \DB::table('historial')->insert(['idresidentes' => $residente->idresidentes, 'fechaingreso' => '2026-01-01']);

        $response = $this->actingAs($this->user)->postJson('/api/system/autofix');

        $response->assertStatus(200);
        $this->assertEquals(0, $response->json('fixed_acudiente_count'));
        $this->assertEquals(0, $response->json('fixed_historial_count'));
    }

    public function test_notifications_lists_only_active_ordered_most_recent()
    {
        \DB::table('notificaciones')->insert(['titulo' => 'Vieja', 'descripcion' => 'x', 'estado' => 'A', 'fecha_creacion' => now()->subDay()]);
        \DB::table('notificaciones')->insert(['titulo' => 'Nueva', 'descripcion' => 'x', 'estado' => 'A', 'fecha_creacion' => now()]);
        \DB::table('notificaciones')->insert(['titulo' => 'Descartada', 'descripcion' => 'x', 'estado' => 'I', 'fecha_creacion' => now()]);

        $response = $this->actingAs($this->user)->getJson('/api/system/notifications');

        $response->assertStatus(200)->assertJsonCount(2)->assertJsonPath('0.titulo', 'Nueva');
    }

    public function test_dismiss_single_notification()
    {
        $id = \DB::table('notificaciones')->insertGetId(['titulo' => 'X', 'descripcion' => 'x', 'estado' => 'A', 'fecha_creacion' => now()]);

        $response = $this->actingAs($this->user)->postJson("/api/system/notifications/{$id}/dismiss");

        $response->assertStatus(200);
        $this->assertDatabaseHas('notificaciones', ['idnotificaciones' => $id, 'estado' => 'I']);
    }

    public function test_dismiss_all_notifications()
    {
        \DB::table('notificaciones')->insert(['titulo' => 'A', 'descripcion' => 'x', 'estado' => 'A', 'fecha_creacion' => now()]);
        \DB::table('notificaciones')->insert(['titulo' => 'B', 'descripcion' => 'x', 'estado' => 'A', 'fecha_creacion' => now()]);

        $response = $this->actingAs($this->user)->postJson('/api/system/notifications/dismiss-all');

        $response->assertStatus(200);
        $this->assertEquals(0, \DB::table('notificaciones')->where('estado', 'A')->count());
    }
}
