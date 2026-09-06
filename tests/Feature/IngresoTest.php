<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Residente;
use App\Models\CobroPension;
use App\Models\Uniforme;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Cobertura del proceso más crítico del sistema (ver docs/plan-corte.md): el
 * ingreso multi-tabla atómico de un residente. IngresoController::store crea/
 * actualiza en una sola transacción: residentes, actores (autocompletado),
 * cobrospension + abonopensiones (pensión inicial), uniformes, historiali
 * (intervalo de estancia), historial (motivos de ingreso), historialm (ficha
 * médica), usuarios (acudiente) y asociacion (vínculo residente-acudiente).
 *
 * Antes de este archivo no existía ningún test para este flujo.
 */
class IngresoTest extends TestCase
{
    protected $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('usuarios', function ($table) {
            $table->increments('idusuarios');
            $table->string('documento');
            $table->string('expedicion')->nullable();
            $table->string('nombres')->nullable();
            $table->string('apellidos')->nullable();
            $table->string('telefono')->nullable();
            $table->string('email')->nullable();
            $table->string('autorizacion')->nullable();
            $table->integer('idroles');
            $table->string('password')->nullable();
            $table->char('estado', 1)->default('A');
            $table->timestamps();
        });

        Schema::create('actores', function ($table) {
            $table->increments('idactores');
            $table->string('nombre');
        });

        Schema::create('residentes', function ($table) {
            $table->increments('idresidentes');
            $table->string('documentor');
            $table->string('expedicionr')->nullable();
            $table->date('fechanacimiento')->nullable();
            $table->string('nombresr')->nullable();
            $table->string('apellidosr')->nullable();
            $table->string('telefono')->nullable();
            $table->string('celular')->nullable();
            $table->string('profesion')->nullable();
            $table->string('email')->nullable();
            $table->char('estado', 1)->default('A');
            $table->string('direccionf')->nullable();
            $table->string('ciudad')->nullable();
            $table->string('estudios')->nullable();
            $table->string('estadocivil')->nullable();
            $table->string('conyuge')->nullable();
            $table->string('tipodocumento')->nullable();
            $table->string('eps')->nullable();
            $table->string('tipo_sanguineo', 5)->nullable();
            $table->string('padre')->nullable();
            $table->string('madre')->nullable();
            $table->string('nomfund')->nullable();
            $table->integer('codigo')->default(0);
            $table->date('fechacodigo')->nullable();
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

        Schema::create('uniformes', function ($table) {
            $table->increments('iduniformes');
            $table->date('fechacobro');
            $table->string('nuevo')->default('Pendiente');
            $table->string('antiguo')->default('Pendiente');
            $table->string('visita')->default('Pendiente');
            $table->string('buzo')->default('Pendiente');
            $table->integer('valorcobro')->default(320000);
            $table->string('comentario');
            $table->integer('idresidentes');
        });

        Schema::create('historiali', function ($table) {
            $table->increments('idhistoriali');
            $table->date('fechaingreso');
            $table->string('fecharetiro')->default('0000-00-00');
            $table->string('motivo')->default('.');
            $table->integer('idresidentes');
        });

        Schema::create('historial', function ($table) {
            $table->increments('idhistorial');
            $table->date('fechaingreso')->nullable();
            $table->string('motivoi')->nullable();
            $table->integer('tiempoadiccion')->nullable();
            $table->string('medidatiempo')->nullable();
            $table->string('drogasusadas')->nullable();
            $table->string('problemas')->nullable();
            $table->string('carcel')->nullable();
            $table->string('fundaciones')->nullable();
            $table->string('motivos')->nullable();
            $table->string('referido')->nullable();
            $table->string('orientador')->nullable();
            $table->string('cedorientador')->nullable();
            $table->integer('idresidentes');
        });

        Schema::create('historialm', function ($table) {
            $table->increments('idhistorialm');
            $table->string('enfermedades')->nullable();
            $table->date('fechaexamen')->nullable();
            $table->string('estadosalud')->nullable();
            $table->string('vacunas')->nullable();
            $table->string('diagnosis')->nullable();
            $table->string('medicamentos')->nullable();
            $table->string('alergias')->nullable();
            $table->string('hospitalizado')->nullable();
            $table->string('descripcion')->nullable();
            $table->integer('idresidentes');
        });

        Schema::create('asociacion', function ($table) {
            $table->increments('idasociacion');
            $table->integer('idresidentes');
            $table->integer('idusuarios');
            $table->string('parentesco')->nullable();
        });

        $this->admin = User::create([
            'documento' => '13514998',
            'nombres' => 'Super',
            'apellidos' => 'Administrador',
            'password' => bcrypt('password'),
            'idroles' => 2, // SADMIN
            'estado' => 'A',
        ]);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('usuarios');
        Schema::dropIfExists('actores');
        Schema::dropIfExists('residentes');
        Schema::dropIfExists('cobrospension');
        Schema::dropIfExists('abonopensiones');
        Schema::dropIfExists('uniformes');
        Schema::dropIfExists('historiali');
        Schema::dropIfExists('historial');
        Schema::dropIfExists('historialm');
        Schema::dropIfExists('asociacion');

        parent::tearDown();
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'resident_data' => [
                'documentor' => '1001',
                'expedicionr' => 'BUCARAMANGA',
                'fechan' => '2000-01-15',
                'nombresr' => 'Juan',
                'apellidosr' => 'Perez',
                'tipo_sanguineo' => 'O+',
                'pension' => 300000,
                'uniforme' => 50000,
                'fechai' => '2026-09-05',
            ],
            'history_data' => [
                'motivoi' => 'Adiccion',
                'drogasusadas' => 'Alcohol',
            ],
            'medical_data' => [
                'enfermedades' => 'Ninguna',
            ],
            'guardian_data' => [
                'documento' => '2002',
                'nombres' => 'Maria',
                'apellidos' => 'Gomez',
                'telefono' => '3000000000',
                'email' => 'maria@test.com',
                'parentesco' => 'Madre',
            ],
        ], $overrides);
    }

    public function test_requires_authentication()
    {
        $response = $this->postJson('/api/ingresos', $this->payload());
        $response->assertStatus(401);
    }

    public function test_creates_new_resident_atomically_across_all_tables()
    {
        $response = $this->actingAs($this->admin)
            ->postJson('/api/ingresos', $this->payload());

        $response->assertStatus(200)
            ->assertJsonPath('message', 'Ingreso registrado correctamente');

        $residente = Residente::where('documentor', '1001')->first();
        $this->assertNotNull($residente);
        $this->assertEquals('Juan', $residente->nombresr);
        // fallback: fechan -> fechanacimiento cuando el frontend no manda fechanacimiento
        $this->assertEquals('2000-01-15', $residente->fechanacimiento);
        // Regresion 2026-09-06: tipo_sanguineo esta en $fillable pero no tenia
        // migracion -- cada Ingreso real por la UI crasheaba con "Unknown
        // column" (ver migracion add_tipo_sanguineo_to_residentes_table).
        $this->assertEquals('O+', $residente->tipo_sanguineo);

        // Autocompletado (Actor) creado para el residente nuevo
        $this->assertDatabaseHas('actores', ['nombre' => 'Juan Perez']);

        // Pensión inicial
        $cobro = CobroPension::where('idresidentes', $residente->idresidentes)->first();
        $this->assertNotNull($cobro);
        $this->assertEquals(300000, $cobro->valorcobro);
        $this->assertEquals(5, $cobro->diacobro); // día del fechai (2026-09-05)
        $this->assertDatabaseHas('abonopensiones', [
            'idcobrospension' => $cobro->idcobrospension,
            'valorinicial' => 300000,
            'comentario' => 'Pension Inicial',
        ]);

        // Uniforme inicial
        $this->assertDatabaseHas('uniformes', [
            'idresidentes' => $residente->idresidentes,
            'valorcobro' => 50000,
        ]);

        // Intervalo de estancia e historial de ingreso
        $this->assertDatabaseHas('historiali', [
            'idresidentes' => $residente->idresidentes,
            'fechaingreso' => '2026-09-05',
        ]);
        $this->assertDatabaseHas('historial', [
            'idresidentes' => $residente->idresidentes,
            'motivoi' => 'Adiccion',
            'orientador' => 'Super',
            'cedorientador' => '13514998',
        ]);
        $this->assertDatabaseHas('historialm', [
            'idresidentes' => $residente->idresidentes,
            'enfermedades' => 'Ninguna',
        ]);

        // Acudiente creado como usuario nuevo con rol ACUDIENTE (5) y password = documento (hasheado)
        $guardian = User::where('documento', '2002')->first();
        $this->assertNotNull($guardian);
        $this->assertEquals(5, $guardian->idroles);
        $this->assertTrue(Hash::check('2002', $guardian->password));

        $this->assertDatabaseHas('asociacion', [
            'idresidentes' => $residente->idresidentes,
            'idusuarios' => $guardian->idusuarios,
            'parentesco' => 'Madre',
        ]);
    }

    public function test_resubmitting_existing_resident_updates_data_without_duplicating_charges()
    {
        // Primer ingreso
        $this->actingAs($this->admin)->postJson('/api/ingresos', $this->payload());
        $residente = Residente::where('documentor', '1001')->first();

        // Reenvío del mismo documento (ej. formulario reenviado por error, o
        // actualización de datos de contacto durante la misma admisión)
        $response = $this->actingAs($this->admin)->postJson('/api/ingresos', $this->payload([
            'resident_data' => array_merge($this->payload()['resident_data'], [
                'telefono' => '3111111111',
            ]),
        ]));

        $response->assertStatus(200);

        $this->assertEquals(1, Residente::where('documentor', '1001')->count());
        $this->assertDatabaseHas('residentes', [
            'idresidentes' => $residente->idresidentes,
            'telefono' => '3111111111',
        ]);

        // No se duplican los registros financieros/clínicos de la admisión inicial
        $this->assertEquals(1, CobroPension::where('idresidentes', $residente->idresidentes)->count());
        $this->assertEquals(1, Uniforme::where('idresidentes', $residente->idresidentes)->count());
        $this->assertDatabaseCount('historiali', 1);
        $this->assertDatabaseCount('historial', 1);
        $this->assertDatabaseCount('historialm', 1);

        // El acudiente ya existía: se reutiliza (no se crea un segundo usuario)
        $this->assertEquals(1, User::where('documento', '2002')->count());
    }

    public function test_reuses_existing_guardian_and_keeps_their_current_role()
    {
        // El "acudiente" ya es staff de la fundación (ej. PLANTA, rol 4)
        User::create([
            'documento' => '2002',
            'nombres' => 'Maria',
            'apellidos' => 'Gomez',
            'password' => bcrypt('password'),
            'idroles' => 4,
            'estado' => 'A',
        ]);

        $this->actingAs($this->admin)->postJson('/api/ingresos', $this->payload());

        $guardian = User::where('documento', '2002')->first();
        // El rol de staff no se pisa con ACUDIENTE (soporte multi-rol)
        $this->assertEquals(4, $guardian->idroles);
        $this->assertEquals(1, User::where('documento', '2002')->count());

        $residente = Residente::where('documentor', '1001')->first();
        $this->assertDatabaseHas('asociacion', [
            'idresidentes' => $residente->idresidentes,
            'idusuarios' => $guardian->idusuarios,
        ]);
    }

    public function test_transaction_rolls_back_completely_when_guardian_data_is_missing()
    {
        $payload = $this->payload();
        unset($payload['guardian_data']);

        $response = $this->actingAs($this->admin)->postJson('/api/ingresos', $payload);

        $response->assertStatus(500);

        // Nada de lo creado antes de fallar (residente, pensión, uniforme,
        // historiales) debe sobrevivir: la transacción es todo-o-nada.
        $this->assertDatabaseMissing('residentes', ['documentor' => '1001']);
        $this->assertDatabaseCount('residentes', 0);
        $this->assertDatabaseCount('cobrospension', 0);
        $this->assertDatabaseCount('uniformes', 0);
        $this->assertDatabaseCount('historiali', 0);
        $this->assertDatabaseCount('historial', 0);
        $this->assertDatabaseCount('historialm', 0);
    }
}
