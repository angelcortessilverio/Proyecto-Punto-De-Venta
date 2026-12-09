<?php

namespace Tests\Feature;

use App\Models\Articulo;
use App\Models\Cliente;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Rol;
use App\Models\Usuario;
use App\Models\Venta;
use App\Services\Caja;
use App\Services\Pedidos;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Ofertas «N piezas por $X» (3 por $5) y su efecto en mostrador, tienda y pedidos. */
class OfertasPaqueteTest extends TestCase
{
    use RefreshDatabase;

    private Articulo $a;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->actingAs(Usuario::create(['rol_id' => Rol::DUENO, 'nombre' => 'D', 'usuario' => 'dueno', 'password' => 'Secreto1234']));
        $this->a = Producto::create(['nombre' => 'Chicle', 'visible_tienda' => true])->articulos()
            ->create(['unidad_medida_id' => 1, 'codigo_barras' => 'CHI', 'precio' => 2, 'costo' => 1, 'stock' => 100]);
    }

    private function oferta(int $n = 3, float $precio = 5): void
    {
        $this->post("/panel/articulos/{$this->a->id}/mayoreo", ['tipo' => 'paquete', 'cantidad_minima' => $n, 'precio' => $precio])->assertSessionHasNoErrors();
    }

    private function fresco(): Articulo
    {
        return Articulo::with('preciosMayoreo')->find($this->a->id);
    }

    public function test_el_total_cobra_cada_grupo_completo_y_las_sueltas_a_precio_normal(): void
    {
        $this->oferta(3, 5);
        $a = $this->fresco();

        // Piezas a $2; 3 por $5.
        foreach ([[1, 2.00], [2, 4.00], [3, 5.00], [4, 7.00], [5, 9.00], [6, 10.00], [7, 12.00], [9, 15.00], [10, 17.00]] as [$q, $esperado]) {
            $this->assertEqualsWithDelta($esperado, $a->totalPara($q), 0.001, "total de $q");
        }
        $this->assertEqualsWithDelta(1.67, $a->precioEfectivo(3), 0.001);
        $this->assertEqualsWithDelta(0.0, $a->totalPara(0), 0.001);
    }

    public function test_se_combina_con_mayoreo_y_gana_lo_mas_barato_para_el_cliente(): void
    {
        $this->oferta(3, 5);
        $this->post("/panel/articulos/{$this->a->id}/mayoreo", ['cantidad_minima' => 10, 'precio' => 1.4])->assertSessionHasNoErrors();   // mayoreo: desde 10 a $1.40
        $a = $this->fresco();

        $this->assertEqualsWithDelta(14.00, $a->totalPara(10), 0.001);   // 10 × 1.40 = 14 < 3 paquetes + 1 (5+5+5+1.4 = 16.4)
        $this->assertEqualsWithDelta(7.00, $a->totalPara(4), 0.001);     // el mayoreo aún no aplica: 5 + 2
    }

    public function test_solo_se_acepta_una_oferta_que_de_verdad_ahorra(): void
    {
        $url = "/panel/articulos/{$this->a->id}/mayoreo";
        $this->post($url, ['tipo' => 'paquete', 'cantidad_minima' => 3, 'precio' => 6])->assertSessionHasErrors('precio');     // 3 × $2 = $6: no ahorra
        $this->post($url, ['tipo' => 'paquete', 'cantidad_minima' => 3, 'precio' => 7])->assertSessionHasErrors('precio');
        $this->post($url, ['tipo' => 'paquete', 'cantidad_minima' => 2.5, 'precio' => 3])->assertSessionHasErrors('cantidad_minima');
        $this->post($url, ['tipo' => 'paquete', 'cantidad_minima' => 1, 'precio' => 1])->assertSessionHasErrors('cantidad_minima');
        $this->post($url, ['tipo' => 'paquete', 'cantidad_minima' => 3, 'precio' => 0])->assertSessionHasErrors('precio');

        $this->oferta(3, 5);
        $this->post($url, ['tipo' => 'paquete', 'cantidad_minima' => 3, 'precio' => 4])->assertSessionHasErrors('cantidad_minima');   // ya hay una de 3
        // Un escalón de mayoreo desde 3 sí puede convivir con la oferta de 3.
        $this->post($url, ['cantidad_minima' => 3, 'precio' => 1.5])->assertSessionHasNoErrors();
        $this->assertSame(2, $this->a->preciosMayoreo()->count());
    }

    public function test_el_mostrador_cobra_la_oferta_y_el_ticket_la_marca(): void
    {
        $this->oferta(3, 5);
        $this->post('/panel/caja/abrir', ['fondo_inicial' => 0]);

        $this->getJson('/panel/venta/buscar?q=CHI')->assertJsonPath('resultados.0.paquetes', [[3, 5]])->assertJsonPath('resultados.0.mayoreo', []);

        $this->postJson('/panel/ventas', ['renglones' => [['articulo_id' => $this->a->id, 'cantidad' => 4]], 'metodo_pago' => 'tarjeta'])
            ->assertOk()->assertJsonPath('total', 7);

        $venta = Venta::first();
        $d = $venta->detalles->first();
        $this->assertEquals(7.00, $d->subtotal);
        $this->assertEquals(1.75, $d->precio_unitario);      // precio efectivo por pieza (7 ÷ 4)
        $this->assertEquals(96, $this->fresco()->stock);
        $this->get("/panel/ventas/{$venta->id}/ticket")->assertOk()->assertSee('(oferta)', false);
    }

    public function test_la_tienda_muestra_la_oferta_y_el_pedido_se_cobra_con_ella(): void
    {
        $this->oferta(3, 5);
        $this->get('/')->assertOk()->assertSee('Oferta: 3 por', false);

        $cliente = Cliente::create(['nombre' => 'Ana', 'telefono' => '1', 'correo' => 'ana@ejemplo.test', 'password' => 'secreto123']);
        $this->actingAs($cliente, 'cliente')->post('/carrito', ['articulo_id' => $this->a->id, 'cantidad' => 6]);
        $this->get('/carrito')->assertOk()->assertSee('u0022paquetes\u0022:[[3,5]]', false);      // el navegador recalcula el total en vivo
        $this->post('/carrito/confirmar')->assertRedirect();

        $pedido = Pedido::first();
        $this->assertEquals(10.00, $pedido->total);                // 6 piezas = 2 paquetes de 3 por $5
        $this->assertEquals(10.00, $pedido->detalles->first()->subtotal);

        // Se surten solo 3 de las 6 y se cobra: la mitad del renglón ($5).
        $emp = Usuario::create(['rol_id' => Rol::EMPLEADO, 'nombre' => 'E', 'usuario' => 'emp', 'password' => 'Secreto1234']);
        $this->actingAs($emp, 'web');
        app(Caja::class)->abrir(0);
        DB::table('pedido_detalles')->where('pedido_id', $pedido->id)->update(['cantidad_surtida' => 3]);
        DB::table('pedidos')->where('id', $pedido->id)->update(['estado' => Pedido::LISTO]);
        $venta = app(Pedidos::class)->cobrar($pedido->fresh(), 'efectivo', 50);
        $this->assertEquals(5.00, $venta->total);
    }
}
