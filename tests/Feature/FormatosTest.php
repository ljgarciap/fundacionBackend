<?php

namespace Tests\Feature;

use App\Models\Residente;
use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * FormatosController — generación de PDFs (formulario de ingreso, carnets
 * con código de barras, listados, seguimiento psicológico). Smoke test
 * real: renderiza cada vista Blade contra datos reales y confirma que el
 * pipeline completo (query + vista + DomPDF) no crashea — justamente el
 * tipo de falla que no se detecta con "compila", solo ejecutándolo.
 */
class FormatosTest extends TestCase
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
            $t->string('telefono')->nullable();
            $t->string('password')->nullable();
            $t->integer('idroles');
            $t->char('estado', 1)->default('A');
            $t->timestamps();
        });

        Schema::create('residentes', function ($t) {
            $t->increments('idresidentes');
            $t->string('documentor');
            $t->string('expedicionr')->nullable();
            $t->date('fechanacimiento')->nullable();
            $t->string('nombresr')->nullable();
            $t->string('apellidosr')->nullable();
            $t->string('telefono')->nullable();
            $t->string('celular')->nullable();
            $t->string('email')->nullable();
            $t->char('estado', 1)->default('A');
            $t->string('direccionf')->nullable();
            $t->string('ciudad')->nullable();
            $t->string('eps')->nullable();
            $t->string('nomfund')->nullable();
            $t->integer('codigo')->default(0);
            $t->date('fechacodigo')->nullable();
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
            $t->integer('idresidentes');
        });

        Schema::create('historialm', function ($t) {
            $t->increments('idhistorialm');
            $t->string('enfermedades')->nullable();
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
            'documento' => '13514998', 'nombres' => 'Super', 'apellidos' => 'Admin', 'password' => bcrypt('password'), 'idroles' => 2, 'estado' => 'A',
        ]);

        $this->residente = Residente::create([
            'documentor' => '1001', 'expedicionr' => 'BUCARAMANGA', 'nombresr' => 'Juan', 'apellidosr' => 'Perez',
            'estado' => 'A', 'nomfund' => 'JEMR', 'codigo' => 5,
        ]);

        $guardian = User::create(['documento' => '2002', 'nombres' => 'Maria', 'apellidos' => 'Gomez', 'telefono' => '3000000', 'password' => bcrypt('x'), 'idroles' => 5, 'estado' => 'A']);
        \DB::table('asociacion')->insert(['idresidentes' => $this->residente->idresidentes, 'idusuarios' => $guardian->idusuarios, 'parentesco' => 'Madre']);
        \DB::table('historial')->insert(['idresidentes' => $this->residente->idresidentes, 'fechaingreso' => '2026-01-01', 'motivoi' => 'Adiccion']);
        \DB::table('historialm')->insert(['idresidentes' => $this->residente->idresidentes, 'enfermedades' => 'Ninguna']);
    }

    protected function tearDown(): void
    {
        foreach (['usuarios', 'residentes', 'asociacion', 'historial', 'historialm', 'seguimientos', 'proveedores', 'productos', 'bitacora'] as $t) {
            Schema::dropIfExists($t);
        }
        parent::tearDown();
    }

    private function assertPdf($response)
    {
        $response->assertStatus(200);
        $this->assertStringContainsString('application/pdf', $response->headers->get('Content-Type'));
    }

    public function test_requires_authentication()
    {
        // Estas rutas se abren por navegación directa del navegador (nueva
        // pestaña), no por fetch/XHR -- sin "Accept: application/json",
        // Laravel redirige a la ruta "login" en vez de devolver 401 JSON.
        // Es el comportamiento real y correcto para este tipo de endpoint.
        $this->get("/api/formatos/carnet/{$this->residente->idresidentes}")->assertStatus(302);
    }

    public function test_formulario_ingreso_renders_with_full_relations()
    {
        $response = $this->actingAs($this->user)->get("/api/formatos/ingreso/{$this->residente->idresidentes}");
        $this->assertPdf($response);
    }

    public function test_carnet_renders_with_barcode()
    {
        $response = $this->actingAs($this->user)->get("/api/formatos/carnet/{$this->residente->idresidentes}");
        $this->assertPdf($response);
    }

    public function test_carnet_renders_even_without_guardian()
    {
        $solo = Residente::create(['documentor' => '3003', 'nombresr' => 'Sin', 'apellidosr' => 'Acudiente', 'estado' => 'A']);

        $response = $this->actingAs($this->user)->get("/api/formatos/carnet/{$solo->idresidentes}");
        $this->assertPdf($response);
    }

    public function test_lista_residentes_reporte_activos()
    {
        $response = $this->actingAs($this->user)->get('/api/formatos/residentes/reporte?estado=A');
        $this->assertPdf($response);
    }

    public function test_lista_residentes_reporte_inactivos_sin_ningun_registro()
    {
        // Caso borde: ningun residente inactivo -- $firstResident es null,
        // el controller usa $firstResident?->fechacodigo ?? now(), no debe crashear.
        $response = $this->actingAs($this->user)->get('/api/formatos/residentes/reporte?estado=I');
        $this->assertPdf($response);
    }

    public function test_carnets_multiple_renders_for_valid_ids()
    {
        $response = $this->actingAs($this->user)->get("/api/formatos/carnet/multiple?ids={$this->residente->idresidentes}");
        $this->assertPdf($response);
    }

    public function test_carnets_multiple_rejects_empty_ids()
    {
        $response = $this->actingAs($this->user)->get('/api/formatos/carnet/multiple?ids=');
        $response->assertStatus(400);
    }

    public function test_carnets_multiple_404_when_no_match()
    {
        $response = $this->actingAs($this->user)->get('/api/formatos/carnet/multiple?ids=999999');
        $response->assertStatus(404);
    }

    public function test_barcodes_productos_renders()
    {
        $prov = \DB::table('proveedores')->insertGetId(['nombre' => 'Distrimayorista', 'estado' => 1]);
        \DB::table('productos')->insert(['detalle' => 'GASEOSA', 'valorcompra' => 1000, 'valorventa' => 2000, 'idproveedores' => $prov, 'estado' => '1']);

        $response = $this->actingAs($this->user)->get('/api/formatos/barcodes/productos');
        $this->assertPdf($response);
    }

    public function test_barcodes_residentes_renders()
    {
        $response = $this->actingAs($this->user)->get('/api/formatos/barcodes/residentes');
        $this->assertPdf($response);
    }

    public function test_seguimiento_psicologico_renders()
    {
        $id = \DB::table('seguimientos')->insertGetId([
            'fecha' => '2026-09-05', 'hora' => '10:00', 'resumen' => 'x', 'evaluacion' => 'y', 'tecnicas' => 'z', 'tarea' => 'w',
            'idresidentes' => $this->residente->idresidentes, 'idusuarios' => $this->user->idusuarios,
        ]);

        $response = $this->actingAs($this->user)->get("/api/formatos/psicologia/{$id}");
        $this->assertPdf($response);
    }

    public function test_seguimiento_psicologico_404_when_missing()
    {
        $response = $this->actingAs($this->user)->get('/api/formatos/psicologia/999999');
        $response->assertStatus(404);
    }
}
