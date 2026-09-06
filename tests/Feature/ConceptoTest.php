<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * ConceptoController — catálogo de conceptos contables (CRUD con protección
 * histórica) y tipologías de solo lectura (Entrada/Salida).
 */
class ConceptoTest extends TestCase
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

        Schema::create('conceptos', function ($t) {
            $t->increments('idconceptos');
            $t->string('nombre', 45);
        });

        Schema::create('asientos', function ($t) {
            $t->increments('idasientos');
            $t->date('fecha');
            $t->string('concepto');
            $t->string('detalle');
            $t->integer('idtipologia');
        });

        Schema::create('tipologia', function ($t) {
            $t->increments('idtipologia');
            $t->string('nombre');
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
        foreach (['usuarios', 'conceptos', 'asientos', 'tipologia', 'bitacora', 'audit_logs'] as $t) {
            Schema::dropIfExists($t);
        }
        parent::tearDown();
    }

    public function test_requires_authentication()
    {
        $this->getJson('/api/conceptos')->assertStatus(401);
    }

    public function test_store_uppercases_and_trims_name()
    {
        $response = $this->actingAs($this->user)->postJson('/api/conceptos', ['nombre' => '  pension mensual  ']);

        $response->assertStatus(201);
        $this->assertDatabaseHas('conceptos', ['nombre' => 'PENSION MENSUAL']);
    }

    public function test_store_rejects_duplicate_name()
    {
        \DB::table('conceptos')->insert(['nombre' => 'PENSION MENSUAL']);

        $response = $this->actingAs($this->user)->postJson('/api/conceptos', ['nombre' => 'PENSION MENSUAL']);

        $response->assertStatus(422);
    }

    public function test_update_allows_keeping_the_same_name()
    {
        $id = \DB::table('conceptos')->insertGetId(['nombre' => 'PENSION MENSUAL']);

        // No debe fallar por "unique" al no cambiar el nombre
        $response = $this->actingAs($this->user)->putJson("/api/conceptos/{$id}", ['nombre' => 'pension mensual']);

        $response->assertStatus(200);
        $this->assertDatabaseHas('conceptos', ['idconceptos' => $id, 'nombre' => 'PENSION MENSUAL']);
    }

    public function test_update_rejects_renaming_to_an_existing_concept()
    {
        \DB::table('conceptos')->insert(['nombre' => 'PENSION MENSUAL']);
        $id2 = \DB::table('conceptos')->insertGetId(['nombre' => 'UNIFORMES']);

        $response = $this->actingAs($this->user)->putJson("/api/conceptos/{$id2}", ['nombre' => 'PENSION MENSUAL']);

        $response->assertStatus(422);
    }

    public function test_destroy_deletes_unused_concept()
    {
        $id = \DB::table('conceptos')->insertGetId(['nombre' => 'SIN USO']);

        $response = $this->actingAs($this->user)->deleteJson("/api/conceptos/{$id}");

        $response->assertStatus(200);
        $this->assertDatabaseMissing('conceptos', ['idconceptos' => $id]);
    }

    public function test_destroy_protects_concept_in_use()
    {
        $id = \DB::table('conceptos')->insertGetId(['nombre' => 'PENSION MENSUAL']);
        \DB::table('asientos')->insert(['fecha' => '2026-09-01', 'concepto' => 'PENSION MENSUAL', 'detalle' => 'x', 'idtipologia' => 1]);

        $response = $this->actingAs($this->user)->deleteJson("/api/conceptos/{$id}");

        $response->assertStatus(409);
        $this->assertDatabaseHas('conceptos', ['idconceptos' => $id]);
    }

    public function test_tipologias_lists_entrada_salida()
    {
        \DB::table('tipologia')->insert(['idtipologia' => 1, 'nombre' => 'Entrada']);
        \DB::table('tipologia')->insert(['idtipologia' => 2, 'nombre' => 'Salida']);

        $response = $this->actingAs($this->user)->getJson('/api/tipologias');

        $response->assertStatus(200)->assertJsonCount(2);
    }
}
