<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Proveedor;
use App\Models\Pedido;
use App\Models\DetallePedido;
use App\Models\Producto;
use App\Models\PagoProveedor;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SupplyTest extends TestCase
{
    protected $user;

    protected function setUp(): void
    {
        parent::setUp();

        // 1. Create SQLite tables programmatically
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

        Schema::create('proveedores', function ($table) {
            $table->increments('idproveedores');
            $table->string('nombre');
            $table->integer('estado')->default(1);
        });

        Schema::create('pedidos', function ($table) {
            $table->increments('idpedidos');
            $table->date('fecha');
            $table->string('documento');
            $table->float('valor')->default(0);
            $table->string('observaciones', 500)->nullable();
            $table->integer('idproveedores');
        });

        Schema::create('detallepedido', function ($table) {
            $table->increments('iddetallepedido');
            $table->integer('idproductos');
            $table->integer('cantidad');
            $table->float('valor');
            $table->integer('idpedidos');
        });

        Schema::create('pagoproveedores', function ($table) {
            $table->increments('idpagoproveedores');
            $table->date('fecha');
            $table->integer('valorentrada')->default(0);
            $table->integer('valorsalida')->default(0);
            $table->string('observaciones', 250)->nullable();
            $table->integer('idproveedores');
        });

        Schema::create('productos', function ($table) {
            $table->increments('idproductos');
            $table->string('detalle');
            $table->integer('valorcompra');
            $table->integer('valorventa');
            $table->integer('idproveedores');
            $table->char('estado', 1)->default('1');
        });

        Schema::create('colombia', function ($table) {
            $table->increments('idcolombia');
            $table->date('fecha');
            $table->string('concepto');
            $table->integer('valorentrada')->default(0);
            $table->integer('valorsalida')->default(0);
            $table->integer('acumulado')->default(0);
        });

        Schema::create('pagos', function ($table) {
            $table->increments('idpagos');
            $table->date('fechaabono');
            $table->integer('valorpago')->default(0);
            $table->integer('abono')->default(0);
            $table->integer('idpedidos');
        });

        Schema::create('asientos', function ($table) {
            $table->increments('idasientos');
            $table->date('fecha');
            $table->string('concepto');
            $table->string('detalle');
            $table->integer('idtipologia');
        });

        Schema::create('audit_logs', function ($table) {
            $table->increments('id');
            $table->integer('user_id')->nullable();
            $table->string('action');
            $table->string('model')->nullable();
            $table->integer('model_id')->nullable();
            $table->text('details')->nullable();
            $table->string('ip_address')->nullable();
            $table->timestamps();
        });

        // 2. Create user for authentication
        $this->user = User::create([
            'documento' => '87654321',
            'nombres' => 'Supply',
            'apellidos' => 'Admin',
            'password' => bcrypt('password'),
            'idroles' => 2,
            'estado' => 1,
        ]);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('usuarios');
        Schema::dropIfExists('proveedores');
        Schema::dropIfExists('pedidos');
        Schema::dropIfExists('detallepedido');
        Schema::dropIfExists('pagoproveedores');
        Schema::dropIfExists('productos');
        Schema::dropIfExists('colombia');
        Schema::dropIfExists('pagos');
        Schema::dropIfExists('asientos');
        Schema::dropIfExists('audit_logs');

        parent::tearDown();
    }

    public function test_proveedores_crud()
    {
        // 1. Create Supplier
        $response = $this->actingAs($this->user)
            ->postJson('/api/proveedores', [
                'nombre' => 'DISTRIMAYORISTA SAS'
            ]);

        $response->assertStatus(201)
            ->assertJsonPath('nombre', 'DISTRIMAYORISTA SAS');

        $this->assertDatabaseHas('proveedores', [
            'nombre' => 'DISTRIMAYORISTA SAS',
            'estado' => 1
        ]);

        $id = $response->json('idproveedores');

        // 2. List Suppliers
        $response = $this->actingAs($this->user)
            ->getJson('/api/proveedores');

        $response->assertStatus(200)
            ->assertJsonFragment(['nombre' => 'DISTRIMAYORISTA SAS']);

        // 3. Update Supplier
        $response = $this->actingAs($this->user)
            ->putJson('/api/proveedores/' . $id, [
                'nombre' => 'DISTRIMAYORISTA MODIFICADO',
                'estado' => 1
            ]);

        $response->assertStatus(200);
        $this->assertDatabaseHas('proveedores', [
            'idproveedores' => $id,
            'nombre' => 'DISTRIMAYORISTA MODIFICADO'
        ]);

        // 4. Delete/Deactivate Supplier
        $response = $this->actingAs($this->user)
            ->deleteJson('/api/proveedores/' . $id);

        $response->assertStatus(200);
        $this->assertDatabaseHas('proveedores', [
            'idproveedores' => $id,
            'estado' => 0
        ]);
    }

    public function test_pedido_lifecycle_and_payment_flow()
    {
        // Setup base data
        $prov = Proveedor::create(['nombre' => 'NESTLE COLOMBIA', 'estado' => 1]);
        $prod1 = Producto::create(['detalle' => 'CHOCOLATE 100G', 'valorcompra' => 1500, 'valorventa' => 2000, 'idproveedores' => $prov->idproveedores, 'estado' => '1']);
        $prod2 = Producto::create(['detalle' => 'GALLETAS NESTLE', 'valorcompra' => 800, 'valorventa' => 1200, 'idproveedores' => $prov->idproveedores, 'estado' => '1']);

        // 1. Create a draft purchase order (Pedido)
        $response = $this->actingAs($this->user)
            ->postJson('/api/pedidos', [
                'fecha' => '2026-05-17',
                'documento' => 'FAC-9988',
                'idproveedores' => $prov->idproveedores,
                'valor' => 0,
                'observaciones' => 'Abastecimiento de confitería'
            ]);

        $response->assertStatus(201);
        $idpedidos = $response->json('idpedidos');

        // 2. Add product items to Pedido
        // Add 10 Chocolates at 1500 cost price
        $response = $this->actingAs($this->user)
            ->postJson("/api/pedidos/{$idpedidos}/items", [
                'idproductos' => $prod1->idproductos,
                'cantidad' => 10,
                'valor' => 1500
            ]);
        $response->assertStatus(201);
        $itemId = $response->json('iddetallepedido');

        // Add 20 Cookies at 800 cost price
        $response = $this->actingAs($this->user)
            ->postJson("/api/pedidos/{$idpedidos}/items", [
                'idproductos' => $prod2->idproductos,
                'cantidad' => 20,
                'valor' => 800
            ]);
        $response->assertStatus(201);

        // Verify estimated total cost updated: (10 * 1500) + (20 * 800) = 15000 + 16000 = 31000
        $this->assertDatabaseHas('pedidos', [
            'idpedidos' => $idpedidos,
            'valor' => 31000
        ]);

        // 3. Remove one cookie item to verify remove endpoint works
        $response = $this->actingAs($this->user)
            ->deleteJson("/api/pedidos/{$idpedidos}/items/{$itemId}");
        $response->assertStatus(200);

        // Estimated cost should now be just Cookies: 20 * 800 = 16000
        $this->assertDatabaseHas('pedidos', [
            'idpedidos' => $idpedidos,
            'valor' => 16000
        ]);

        // 4. Finalize and Pay Invoice via Bancolombia (colombia)
        // Setup initial bank balance of 50,000
        \Illuminate\Support\Facades\DB::table('colombia')->insert([
            'fecha' => '2026-05-16',
            'concepto' => 'APERTURA',
            'valorentrada' => 50000,
            'valorsalida' => 0,
            'acumulado' => 50000
        ]);

        $response = $this->actingAs($this->user)
            ->postJson("/api/pedidos/{$idpedidos}/finalizar", [
                'channel' => 'colombia',
                'fecha' => '2026-05-17'
            ]);

        $response->assertStatus(200)
            ->assertJsonPath('total', 16000);

        // Assert payments are properly inserted matching legacy
        $this->assertDatabaseHas('pagos', [
            'fechaabono' => '2026-05-17',
            'valorpago' => 0,
            'abono' => 16000,
            'idpedidos' => $idpedidos
        ]);

        // Assert supplier ledger updated
        $this->assertDatabaseHas('pagoproveedores', [
            'fecha' => '2026-05-17',
            'valorentrada' => 0,
            'valorsalida' => 16000,
            'idproveedores' => $prov->idproveedores
        ]);

        // Assert accounting seat logged
        $this->assertDatabaseHas('asientos', [
            'fecha' => '2026-05-17',
            'concepto' => 'Pedido',
            'detalle' => "NESTLE COLOMBIA FAC-9988",
            'idtipologia' => 2
        ]);

        // Assert bank balance subtracted and recalculated in cascade: 50,000 - 16,000 = 34,000
        $this->assertDatabaseHas('colombia', [
            'fecha' => '2026-05-17',
            'concepto' => 'Pago Proveedor NESTLE COLOMBIA FAC-9988',
            'valorsalida' => 16000,
            'acumulado' => 34000
        ]);

        // Assert audit log created
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'Finalizó y Pagó Factura Compra #FAC-9988 por valor total de $16.000,00'
        ]);
    }
}
