<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * BitacoraController — lectura de la bitácora de peticiones/respuestas HTTP
 * (llenada automáticamente por ApiBitacoraMiddleware en cada request).
 */
class BitacoraTest extends TestCase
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
        foreach (['usuarios', 'bitacora'] as $t) {
            Schema::dropIfExists($t);
        }
        parent::tearDown();
    }

    public function test_requires_authentication()
    {
        $this->getJson('/api/bitacora')->assertStatus(401);
    }

    public function test_index_filters_by_status()
    {
        // Nota: cada request a /api/bitacora se audita a sí misma vía
        // ApiBitacoraMiddleware (siempre con response_status 200, ya
        // resuelto antes de que el middleware la registre) — por eso este
        // test filtra por un status que esa auto-auditoría nunca produce
        // (401), en vez de contar filas totales.
        \DB::table('bitacora')->insert(['method' => 'GET', 'url' => '/api/residentes', 'response_status' => 200, 'created_at' => now(), 'updated_at' => now()]);
        \DB::table('bitacora')->insert(['method' => 'POST', 'url' => '/api/login', 'response_status' => 401, 'created_at' => now(), 'updated_at' => now()]);

        $response = $this->actingAs($this->user)->getJson('/api/bitacora?status=401');

        $response->assertStatus(200);
        $this->assertCount(1, $response->json('data'));
        $this->assertEquals('/api/login', $response->json('data.0.url'));
    }

    public function test_index_filters_by_method()
    {
        \DB::table('bitacora')->insert(['method' => 'POST', 'url' => '/api/login', 'response_status' => 401, 'created_at' => now(), 'updated_at' => now()]);

        $response = $this->actingAs($this->user)->getJson('/api/bitacora?method=post');

        $response->assertStatus(200);
        $this->assertCount(1, $response->json('data')); // la auto-auditoría de este GET es method=GET, no matchea
    }

    public function test_index_search_filters_by_url_or_body()
    {
        \DB::table('bitacora')->insert(['method' => 'GET', 'url' => '/api/pagos', 'request_body' => null, 'response_body' => 'ok', 'created_at' => now(), 'updated_at' => now()]);
        \DB::table('bitacora')->insert(['method' => 'GET', 'url' => '/api/residentes', 'request_body' => null, 'response_body' => 'ok', 'created_at' => now(), 'updated_at' => now()]);

        $response = $this->actingAs($this->user)->getJson('/api/bitacora?search=pagos');

        $response->assertStatus(200);
        $this->assertCount(1, $response->json('data'));
    }

    public function test_index_orders_most_recent_first()
    {
        \DB::table('bitacora')->insert(['method' => 'GET', 'url' => '/a', 'created_at' => now()->subMinutes(10), 'updated_at' => now()]);
        \DB::table('bitacora')->insert(['method' => 'GET', 'url' => '/b', 'created_at' => now(), 'updated_at' => now()]);

        $response = $this->actingAs($this->user)->getJson('/api/bitacora');

        $response->assertStatus(200)->assertJsonPath('data.0.url', '/b');
    }
}
