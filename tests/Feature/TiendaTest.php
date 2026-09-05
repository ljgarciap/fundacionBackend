<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Residente;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * POS de Tienda (TiendaController). Incluye regresión del hallazgo QA
 * 2026-09-05: storeSale no validaba stock disponible en el servidor pese a
 * que consolidado.md documenta esa validación como parte del proceso ya
 * implementado — se agregó el chequeo (ver TiendaController::storeSale).
 */
class TiendaTest extends TestCase
{
    protected $user;
    protected $residente;
    protected $proveedor;
    protected $producto;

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

        Schema::create('residentes', function ($t) {
            $t->increments('idresidentes');
            $t->string('documentor');
            $t->string('nombresr')->nullable();
            $t->string('apellidosr')->nullable();
            $t->char('estado', 1)->default('A');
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

        Schema::create('venta', function ($t) {
            $t->increments('idventa');
            $t->date('fecha');
            $t->float('valor');
            $t->integer('idresidentes');
            $t->integer('idusuarios')->nullable();
        });

        Schema::create('tienda', function ($t) {
            $t->increments('idtienda');
            $t->date('fecha');
            $t->integer('valorentrada')->default(0);
            $t->integer('valorsalida')->default(0);
            $t->integer('idresidentes');
            $t->integer('idusuarios')->nullable();
            $t->string('comentario')->nullable();
        });

        $this->user = User::create([
            'documento' => '13514998', 'nombres' => 'Super', 'password' => bcrypt('password'), 'idroles' => 2, 'estado' => 'A',
        ]);
        $this->residente = Residente::create(['documentor' => '1001', 'nombresr' => 'Juan', 'apellidosr' => 'Perez', 'estado' => 'A']);
        $this->proveedor = DB::table('proveedores')->insertGetId(['nombre' => 'Distrimayorista', 'estado' => 1]);
        $this->producto = DB::table('productos')->insertGetId([
            'detalle' => 'GASEOSA 350ML', 'valorcompra' => 1500, 'valorventa' => 2500, 'idproveedores' => $this->proveedor, 'estado' => '1',
        ]);

        // Stock inicial: 10 unidades compradas, 0 vendidas
        DB::table('detallepedido')->insert(['idproductos' => $this->producto, 'cantidad' => 10, 'valor' => 1500, 'idpedidos' => 1]);
    }

    protected function tearDown(): void
    {
        foreach (['usuarios', 'residentes', 'proveedores', 'productos', 'detallepedido', 'detalleventa', 'venta', 'tienda'] as $t) {
            Schema::dropIfExists($t);
        }
        parent::tearDown();
    }

    public function test_requires_authentication()
    {
        $this->getJson('/api/tienda/inventario')->assertStatus(401);
        $this->postJson('/api/tienda/venta', [])->assertStatus(401);
    }

    public function test_inventory_reports_computed_stock_as_purchased_minus_sold()
    {
        $response = $this->actingAs($this->user)->getJson('/api/tienda/inventario');

        $response->assertStatus(200);
        $row = collect($response->json())->firstWhere('idproductos', $this->producto);
        $this->assertEquals(10, $row['stock']);
    }

    public function test_sale_within_stock_succeeds_and_discounts_resident_balance()
    {
        $response = $this->actingAs($this->user)->postJson('/api/tienda/venta', [
            'idresidentes' => $this->residente->idresidentes,
            'items' => [
                ['idproductos' => $this->producto, 'cantidad' => 3, 'precio' => 2500],
            ],
        ]);

        $response->assertStatus(200)->assertJsonPath('message', 'Venta procesada con éxito');

        $this->assertDatabaseHas('detalleventa', ['idproductos' => $this->producto, 'cantidad' => 3]);
        $this->assertDatabaseHas('tienda', [
            'idresidentes' => $this->residente->idresidentes,
            'valorsalida' => 7500, // 3 * 2500
        ]);

        // El inventario refleja el stock descontado: 10 - 3 = 7
        $inv = $this->actingAs($this->user)->getJson('/api/tienda/inventario');
        $row = collect($inv->json())->firstWhere('idproductos', $this->producto);
        $this->assertEquals(7, $row['stock']);
    }

    public function test_sale_exceeding_stock_is_rejected_and_nothing_is_persisted()
    {
        $response = $this->actingAs($this->user)->postJson('/api/tienda/venta', [
            'idresidentes' => $this->residente->idresidentes,
            'items' => [
                ['idproductos' => $this->producto, 'cantidad' => 11, 'precio' => 2500], // solo hay 10
            ],
        ]);

        $response->assertStatus(422);
        $this->assertDatabaseCount('venta', 0);
        $this->assertDatabaseCount('detalleventa', 0);
        $this->assertDatabaseCount('tienda', 0);
    }

    public function test_multi_item_sale_rejects_the_whole_cart_if_one_item_lacks_stock()
    {
        $producto2 = DB::table('productos')->insertGetId([
            'detalle' => 'GALLETAS', 'valorcompra' => 800, 'valorventa' => 1200, 'idproveedores' => $this->proveedor, 'estado' => '1',
        ]);
        DB::table('detallepedido')->insert(['idproductos' => $producto2, 'cantidad' => 2, 'valor' => 800, 'idpedidos' => 1]);

        $response = $this->actingAs($this->user)->postJson('/api/tienda/venta', [
            'idresidentes' => $this->residente->idresidentes,
            'items' => [
                ['idproductos' => $this->producto, 'cantidad' => 1, 'precio' => 2500], // ok
                ['idproductos' => $producto2, 'cantidad' => 5, 'precio' => 1200], // solo hay 2
            ],
        ]);

        $response->assertStatus(422);
        // Atomicidad del carrito: ni siquiera el ítem 1 (que sí tenía stock) se registró
        $this->assertDatabaseCount('detalleventa', 0);
        $this->assertDatabaseCount('venta', 0);
    }

    public function test_residents_with_balance_only_includes_active_residents()
    {
        Residente::create(['documentor' => '2002', 'nombresr' => 'Inactivo', 'estado' => 'I']);

        $response = $this->actingAs($this->user)->getJson('/api/tienda/residentes');

        $response->assertStatus(200)->assertJsonCount(1);
    }
}
