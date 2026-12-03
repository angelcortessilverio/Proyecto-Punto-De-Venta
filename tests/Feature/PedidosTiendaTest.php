<?php

namespace Tests\Feature;

use App\Models\Articulo;
use App\Models\Cliente;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Rol;
use App\Models\Usuario;
use App\Models\Venta;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PedidosTiendaTest extends TestCase
{
    use RefreshDatabase;

    private Articulo $pieza;
    private Articulo $caja;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $p = Producto::create(['nombre' => 'Paleta Corazón', 'visible_tienda' => true]);
        $this->pieza = $p->articulos()->create(['unidad_medida_id' => 1, 'codigo_barras' => 'PZ1', 'precio' => 5, 'stock' => 10]);
        $this->caja = $p->articulos()->create(['unidad_medida_id' => 2, 'codigo_barras' => 'CJ1', 'precio' => 100, 'stock' => 2]);
        Producto::create(['nombre' => 'Oculto', 'visible_tienda' => false])
            ->articulos()->create(['unidad_medida_id' => 1, 'codigo_barras' => 'X', 'precio' => 1, 'stock' => 5]);
    }

    private function registrar(): Cliente
    {
        $this->post('/registro', ['nombre' => 'Ana', 'telefono' => '5551234', 'correo' => 'ana@ejemplo.test',
            'password' => 'secreto123', 'password_confirmation' => 'secreto123'])->assertRedirect();

        return Cliente::first();
    }

    public function test_flujo_completo_del_pedido(): void
    {
        $this->get('/')->assertOk()->assertSee('Paleta Corazón')->assertDontSee('Oculto')->assertSee('Disponibles: 10');

        // Carrito sin sesión, luego se pide entrar.
        $this->post('/carrito', ['articulo_id' => $this->pieza->id, 'cantidad' => 4]);
        $this->post('/carrito', ['articulo_id' => $this->caja->id, 'cantidad' => 1]);
        $this->get('/carrito')->assertOk()->assertSee('$120.00')->assertSee('Entra para confirmar');
        $this->post('/carrito/confirmar')->assertRedirect('/entrar');

        $cliente = $this->registrar();
        $this->post('/carrito/confirmar', ['notas' => 'Paso a las 6'])->assertRedirect();

        $pedido = Pedido::first();
        $this->assertSame('SPB-P000001', $pedido->folio);
        $this->assertSame(Pedido::PENDIENTE, $pedido->estado);
        $this->assertEquals(120, $pedido->total);
        $this->assertEquals(4, $this->pieza->fresh()->stock_apartado);
        $this->assertEquals(10, $this->pieza->fresh()->stock); // el físico no cambia al pedir
        $this->get('/')->assertSee('Disponibles: 6');
        $this->get("/mis-pedidos/{$pedido->id}")->assertOk()->assertSee('SPB-P000001')->assertSee('Apartado');

        // Otro cliente no puede ver el pedido.
        $otro = Cliente::create(['nombre' => 'B', 'telefono' => '1', 'correo' => 'b@ejemplo.test', 'password' => 'secreto123']);
        $this->actingAs($otro, 'cliente')->get("/mis-pedidos/{$pedido->id}")->assertNotFound();

        // Panel: surtir escaneando (la caja solo 1, la pieza 3 de 4), listo, cobrar.
        $emp = Usuario::create(['rol_id' => Rol::EMPLEADO, 'nombre' => 'Emp', 'usuario' => 'emp', 'password' => 'secreto123']);
        $this->actingAs($emp);
        $this->get('/panel/pedidos')->assertOk()->assertSee('SPB-P000001');
        $this->get("/panel/pedidos/{$pedido->id}")->assertOk()->assertSee('Paso a las 6');
        $this->postJson("/panel/pedidos/{$pedido->id}/surtir", ['codigo' => 'NOEXISTE'])->assertStatus(422);
        $this->postJson("/panel/pedidos/{$pedido->id}/surtir", ['codigo' => 'CJ1'])->assertOk()->assertJsonPath('surtida', 1);
        $this->postJson("/panel/pedidos/{$pedido->id}/surtir", ['codigo' => 'CJ1'])->assertStatus(422); // ya completo
        foreach (range(1, 3) as $_) {
            $this->postJson("/panel/pedidos/{$pedido->id}/surtir", ['codigo' => 'PZ1'])->assertOk();
        }
        $this->assertSame(Pedido::SURTIENDO, $pedido->fresh()->estado);
        $this->post("/panel/pedidos/{$pedido->id}/listo")->assertSessionHas('ok');

        $this->post("/panel/pedidos/{$pedido->id}/cobrar", ['metodo_pago' => 'tarjeta'])->assertSessionHas('error'); // caja cerrada
        $this->post('/panel/caja/abrir', ['fondo_inicial' => 0]);
        $this->post("/panel/pedidos/{$pedido->id}/cobrar", ['metodo_pago' => 'efectivo', 'recibido' => 200])->assertSessionHas('ok');

        $pedido->refresh();
        $this->assertSame(Pedido::ENTREGADO, $pedido->estado);
        $this->assertEquals(115, $pedido->total); // 3 piezas + 1 caja
        $venta = Venta::first();
        $this->assertSame($pedido->id, $venta->pedido_id);
        $this->assertEquals(85, $venta->cambio);
        $this->assertEquals(0, $this->pieza->fresh()->stock_apartado);
        $this->assertEquals(7, $this->pieza->fresh()->stock);
        $this->assertEquals(1, $this->caja->fresh()->stock);
        $this->get('/panel/ventas')->assertSee('Pedido SPB-P000001');
    }

    public function test_vence_a_las_24_horas_y_se_reactiva_si_hay_stock(): void
    {
        $cliente = $this->registrar();
        $this->post('/carrito', ['articulo_id' => $this->caja->id, 'cantidad' => 2]);
        $this->post('/carrito/confirmar');
        $pedido = Pedido::first();
        $this->assertEquals(2, $this->caja->fresh()->stock_apartado);

        // No se puede pedir más de lo disponible.
        $this->post('/carrito', ['articulo_id' => $this->caja->id, 'cantidad' => 1]);
        $this->post('/carrito/confirmar')->assertSessionHas('error');
        $this->assertSame(1, Pedido::count());
        session()->forget('carrito');

        // Pasan 25 horas: cualquier visita vence el pedido y libera el stock.
        $this->travel(25)->hours();
        $this->artisan('pedidos:vencer')->assertSuccessful();
        $this->assertSame(Pedido::VENCIDO, $pedido->fresh()->estado);
        $this->assertEquals(0, $this->caja->fresh()->stock_apartado);

        // Alguien compra 1 caja en mostrador → ya no alcanza para reactivar.
        $this->caja->update(['stock' => 1]);
        $this->actingAs($cliente, 'cliente')->post("/mis-pedidos/{$pedido->id}/reactivar")->assertSessionHas('error');
        $this->assertSame(Pedido::VENCIDO, $pedido->fresh()->estado);

        // Llega mercancía → sí se reactiva, con 24 h nuevas.
        $this->caja->update(['stock' => 5]);
        $this->post("/mis-pedidos/{$pedido->id}/reactivar")->assertSessionHas('ok');
        $pedido->refresh();
        $this->assertSame(Pedido::PENDIENTE, $pedido->estado);
        $this->assertSame(1, $pedido->reactivaciones);
        $this->assertTrue($pedido->vence_en->greaterThan(now()->addHours(23)));
        $this->assertEquals(2, $this->caja->fresh()->stock_apartado);

        // El cliente cancela y se libera.
        $this->post("/mis-pedidos/{$pedido->id}/cancelar")->assertSessionHas('ok');
        $this->assertEquals(0, $this->caja->fresh()->stock_apartado);
        $this->assertCount(4, $pedido->historial()->get()); // creado, vencido, reactivado, cancelado
    }
}
