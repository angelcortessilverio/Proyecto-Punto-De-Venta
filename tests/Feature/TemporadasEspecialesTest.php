<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\CorteCaja;
use App\Models\ModeloEspecial;
use App\Models\PagoEspecial;
use App\Models\PedidoEspecial;
use App\Models\Producto;
use App\Models\Rol;
use App\Models\Temporada;
use App\Models\Usuario;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TemporadasEspecialesTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $dueno;
    private Usuario $emp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->dueno = Usuario::create(['rol_id' => Rol::DUENO, 'nombre' => 'Dueña', 'usuario' => 'duena', 'password' => 'Secreto1234']);
        $this->emp = Usuario::create(['rol_id' => Rol::EMPLEADO, 'nombre' => 'Luis', 'usuario' => 'luis', 'password' => 'Secreto1234']);
    }

    public function test_temporada_por_fechas_que_cruza_de_anio_y_modo_manual(): void
    {
        $reyes = Temporada::where('slug', 'dia-de-reyes')->first(); // 26 dic – 6 ene, cada año
        $this->assertTrue($reyes->enFechas(Carbon::create(2030, 12, 30)));
        $this->assertTrue($reyes->enFechas(Carbon::create(2031, 1, 5)));
        $this->assertFalse($reyes->enFechas(Carbon::create(2031, 2, 1)));

        $sv = Temporada::where('slug', 'san-valentin')->first();
        $this->travelTo(Carbon::create(now()->year, 7, 1));
        $choco = Producto::create(['nombre' => 'Corazón de chocolate', 'visible_tienda' => true, 'temporada_id' => $sv->id]);
        $choco->articulos()->create(['unidad_medida_id' => 1, 'codigo_barras' => 'CH1', 'precio' => 50, 'stock' => 10]);
        $normal = Producto::create(['nombre' => 'Galletas', 'visible_tienda' => true]);
        $normal->articulos()->create(['unidad_medida_id' => 1, 'codigo_barras' => 'GA1', 'precio' => 20, 'stock' => 10]);

        // Julio: San Valentín oculto; la galleta sí se ve.
        $this->get('/')->assertSee('Galletas')->assertDontSee('Corazón de chocolate');
        $this->post('/carrito', ['articulo_id' => $choco->articulos->first()->id, 'cantidad' => 1]);
        $c = Cliente::create(['nombre' => 'Ana', 'telefono' => '1', 'correo' => 'ana@ejemplo.test', 'password' => 'secreto123']);
        $this->actingAs($c, 'cliente')->post('/carrito/confirmar')->assertSessionHas('error');

        // El dueño la muestra a mano.
        $this->actingAs($this->dueno, 'web')->put("/panel/temporadas/{$sv->id}", ['solo_modo' => 1, 'modo' => 'mostrar'])->assertSessionHas('ok');
        $this->get('/')->assertSee('Corazón de chocolate')->assertSee('💝 San Valentín');

        // En febrero, en automático, se ve sola.
        $sv->update(['modo' => 'auto']);
        $this->travelTo(Carbon::create(now()->year, 2, 10));
        $this->get('/')->assertSee('Corazón de chocolate');
    }

    public function test_pedido_especial_completo_con_anticipo_y_tickets(): void
    {
        $sv = Temporada::where('slug', 'san-valentin')->first();
        $this->travelTo(Carbon::create(now()->year, 2, 1, 10));
        $modelo = ModeloEspecial::create(['nombre' => 'Arreglo con globo', 'temporada_id' => $sv->id, 'precio_base' => 350, 'activo' => true]);

        $c = Cliente::create(['nombre' => 'Ana', 'telefono' => '555', 'correo' => 'ana@ejemplo.test', 'password' => 'secreto123']);
        $this->actingAs($c, 'cliente');
        $this->get('/pedido-especial')->assertOk()->assertSee('Arreglo con globo');

        // Menos de 3 días: se rechaza.
        $this->post('/pedido-especial', ['modelo_id' => $modelo->id, 'cantidad' => 2, 'fecha_entrega' => now()->addDay()->format('Y-m-d H:i')])
            ->assertSessionHasErrors('fecha_entrega');
        // Libre sin descripción: se rechaza.
        $this->post('/pedido-especial', ['cantidad' => 1, 'fecha_entrega' => now()->addDays(5)->format('Y-m-d H:i')])->assertSessionHasErrors('descripcion');

        $this->post('/pedido-especial', ['modelo_id' => $modelo->id, 'descripcion' => 'rojo y dorado', 'cantidad' => 2, 'dedicatoria' => 'Te quiero',
            'fecha_entrega' => now()->addDays(13)->setTime(17, 0)->format('Y-m-d H:i')])->assertRedirect();
        $p = PedidoEspecial::first();
        $this->assertSame('SPB-E000001', $p->folio);
        $this->assertSame('Arreglo con globo: rojo y dorado', $p->descripcion);
        $this->assertSame($sv->id, $p->temporada_id);

        // El empleado cotiza con anticipo libre.
        $this->actingAs($this->emp, 'web');
        $this->get('/panel/especiales')->assertSee('SPB-E000001');
        $this->post("/panel/especiales/{$p->id}/cotizar", ['precio_total' => 800, 'anticipo_requerido' => 900])->assertSessionHas('error');
        $this->post("/panel/especiales/{$p->id}/cotizar", ['precio_total' => 800, 'anticipo_requerido' => 300, 'notas_tienda' => 'Incluye globo metálico'])->assertSessionHas('ok');

        // El cliente acepta.
        $this->actingAs($c, 'cliente')->get("/pedido-especial/{$p->id}")->assertSee('$800.00')->assertSee('Incluye globo metálico');
        $this->post("/pedido-especial/{$p->id}/responder", ['acepta' => 1])->assertSessionHas('ok');
        $this->assertSame('aceptado', $p->fresh()->estado);

        // Otro cliente no lo ve.
        $otro = Cliente::create(['nombre' => 'B', 'telefono' => '1', 'correo' => 'b@ejemplo.test', 'password' => 'secreto123']);
        $this->actingAs($otro, 'cliente')->get("/pedido-especial/{$p->id}")->assertNotFound();

        // Anticipo en caja con ticket.
        $this->actingAs($this->emp, 'web');
        $this->post("/panel/especiales/{$p->id}/pagar", ['monto' => 300, 'metodo_pago' => 'efectivo', 'recibido' => 500])->assertSessionHas('error'); // caja cerrada
        $this->post('/panel/caja/abrir', ['fondo_inicial' => 100]);
        $this->post("/panel/especiales/{$p->id}/pagar", ['monto' => 300, 'metodo_pago' => 'efectivo', 'recibido' => 500])->assertSessionHas('ticket');
        $p->refresh();
        $this->assertSame('en_preparacion', $p->estado);
        $this->assertEquals(300, $p->pagado);
        $anticipo = PagoEspecial::first();
        $this->assertSame('anticipo', $anticipo->tipo);
        $this->get("/panel/especiales/pagos/{$anticipo->id}/ticket")->assertOk()->assertSee('ANTICIPO')->assertSee('SPB-E000001')->assertSee('$500.00'); // saldo
        $this->get("/panel/especiales/pagos/{$anticipo->id}/ticket?ver=1")->assertOk()->assertSee('ANTICIPO')->assertSee('Vista previa del ticket')->assertDontSee('onload="window.print()"', false);

        // Listo y liquidación (pasa a entregado).
        $this->post("/panel/especiales/{$p->id}/listo")->assertSessionHas('ok');
        $this->post("/panel/especiales/{$p->id}/pagar", ['monto' => 600, 'metodo_pago' => 'tarjeta'])->assertSessionHas('error'); // más que el saldo
        $this->post("/panel/especiales/{$p->id}/pagar", ['monto' => 500, 'metodo_pago' => 'tarjeta'])->assertSessionHas('ok');
        $this->assertSame('entregado', $p->fresh()->estado);
        $this->assertSame('liquidacion', PagoEspecial::latest('id')->first()->tipo);

        // La caja suma el anticipo en efectivo al esperado: 100 fondo + 300.
        $this->get('/panel/caja')->assertSee('Pedidos especiales')->assertSee('$400.00');
        $this->actingAs($this->dueno, 'web')->get('/panel/reportes')->assertSee('pedidos especiales');
    }

    public function test_pedido_en_mostrador_y_cancelacion_con_devolucion(): void
    {
        $this->actingAs($this->emp, 'web');
        $this->post('/panel/especiales', ['contacto_nombre' => 'Sra. López', 'contacto_telefono' => '5551112222',
            'descripcion' => 'Dulceros para 40 niños, sin chile', 'cantidad' => 40, 'fecha_entrega' => now()->addDays(2)->format('Y-m-d H:i')])->assertRedirect();
        $p = PedidoEspecial::first();
        $this->get("/panel/especiales/{$p->id}")->assertSee('Sra. López')->assertSee('Dulceros para 40 niños');

        $this->post("/panel/especiales/{$p->id}/cotizar", ['precio_total' => 1200, 'anticipo_requerido' => 600]);
        $this->post('/panel/caja/abrir', ['fondo_inicial' => 0]);
        // Pagar estando cotizado equivale a aceptar.
        $this->post("/panel/especiales/{$p->id}/pagar", ['monto' => 600, 'metodo_pago' => 'efectivo', 'recibido' => 600]);
        $this->assertSame('en_preparacion', $p->fresh()->estado);

        $this->post("/panel/especiales/{$p->id}/cancelar", ['motivo' => 'Se canceló la fiesta', 'devolver' => 1])->assertSessionHas('ticket');
        $p->refresh();
        $this->assertSame('cancelado', $p->estado);
        $this->assertEquals(0, $p->pagado);
        $this->assertEquals(-600, PagoEspecial::latest('id')->first()->monto);
        $this->assertEquals(0, app(\App\Services\Caja::class)->resumen(CorteCaja::first())['efectivo_esperado']);
    }
}
