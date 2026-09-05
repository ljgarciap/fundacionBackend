<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Actor;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ActorTest extends TestCase
{
    protected $user;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('usuarios', function ($table) {
            $table->increments('idusuarios');
            $table->string('documento');
            $table->string('nombres');
            $table->string('apellidos');
            $table->string('email')->nullable();
            $table->string('password')->nullable();
            $table->integer('idroles');
            $table->integer('estado')->default(1);
            $table->timestamps();
        });

        Schema::create('actores', function ($table) {
            $table->increments('idactores');
            $table->string('nombre');
        });

        $this->user = User::create([
            'documento' => '12345678',
            'nombres' => 'Test',
            'apellidos' => 'User',
            'password' => bcrypt('password'),
            'idroles' => 2, // SADMIN
            'estado' => 1,
        ]);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('usuarios');
        Schema::dropIfExists('actores');

        parent::tearDown();
    }

    /**
     * GET /api/actores (ContabilidadController::getActores) devuelve el catálogo
     * completo ordenado por nombre. El frontend (Ahorro y Contabilidad) lo
     * precarga una vez y filtra en cliente para el autocompletado de "detalle" —
     * mismo patrón en ambos módulos, sin parámetro de búsqueda en el backend.
     */
    public function test_returns_all_actors_ordered_by_name()
    {
        Actor::create(['nombre' => 'ROBERTO MORALES']);
        Actor::create(['nombre' => 'JOREC']);
        Actor::create(['nombre' => 'JESUS ES MI ROCA']);

        $response = $this->actingAs($this->user)
            ->getJson('/api/actores');

        $response->assertStatus(200)->assertJsonCount(3);

        $nombres = collect($response->json())->pluck('nombre')->all();
        $this->assertEquals(['JESUS ES MI ROCA', 'JOREC', 'ROBERTO MORALES'], $nombres);
    }

    public function test_requires_authentication()
    {
        $response = $this->getJson('/api/actores');
        $response->assertStatus(401);
    }
}
