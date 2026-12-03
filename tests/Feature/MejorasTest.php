<?php

namespace Tests\Feature;

use App\Models\Articulo;
use App\Models\Cliente;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Rol;
use App\Models\Usuario;
use App\Models\VentaDetalle;
use App\Notifications\RestablecerContrasena;
use App\Support\CodigoBarras;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class MejorasTest extends TestCase
{
    use RefreshDatabase;

    private Articulo $pz;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->pz = Producto::create(['nombre' => 'Bombón', 'visible_tienda' => true])->articulos()
            ->create(['unidad_medida_id' => 1, 'codigo_barras' => '7501234567893', 'precio' => 2, 'costo' => 1.2, 'stock' => 100]);
    }

    private function dueno(): Usuario
    {
        return Usuario::create(['rol_id' => Rol::DUENO, 'nombre' => 'Dueño', 'usuario' => 'dueno', 'password' => 'Secreto1234']);
    }

    public function test_recuperar_contrasena_de_cliente(): void
    {
        Notification::fake();
        $c = Cliente::create(['nombre' => 'Ana', 'telefono' => '1', 'correo' => 'ana@ejemplo.test', 'password' => 'vieja1234']);

        $this->get('/entrar')->assertSee('¿Olvidaste tu contraseña?');
        // Misma respuesta exista o no el correo.
        $this->post('/olvide-contrasena', ['correo' => 'nadie@ejemplo.test'])->assertSessionHas('ok');
        $this->post('/olvide-contrasena', ['correo' => 'ana@ejemplo.test'])->assertSessionHas('ok');

        $token = null;
        Notification::assertSentTo($c, RestablecerContrasena::class, function ($n) use (&$token, $c) {
            $token = $n->token;
            $this->assertStringContainsString('/restablecer/', $n->toMail($c)->actionUrl);

            return true;
        });

        $this->get("/restablecer/{$token}?correo=ana@ejemplo.test")->assertOk();
        $this->post('/restablecer', ['token' => 'malo', 'correo' => 'ana@ejemplo.test', 'password' => 'nueva1234', 'password_confirmation' => 'nueva1234'])
            ->assertSessionHasErrors('correo');
        $this->post('/restablecer', ['token' => $token, 'correo' => 'ana@ejemplo.test', 'password' => 'nueva1234', 'password_confirmation' => 'nueva1234'])
            ->assertRedirect('/entrar');
        $this->assertTrue(Hash::check('nueva1234', $c->fresh()->password));
        $this->post('/entrar', ['correo' => 'ana@ejemplo.test', 'password' => 'nueva1234'])->assertRedirect();
        $this->assertAuthenticated('cliente');
    }

    public function test_etiquetas_y_codigo_interno(): void
    {
        $this->assertTrue(CodigoBarras::esEan13('7501234567893'));
        $interno = CodigoBarras::generarInterno();
        $this->assertMatchesRegularExpression('/^20\d{11}$/', $interno);
        $this->assertTrue(CodigoBarras::esEan13($interno));

        $this->actingAs($this->dueno());
        $this->getJson('/panel/codigo-interno')->assertOk()->assertJsonStructure(['codigo']);
        $this->get('/panel/etiquetas?articulos[]='.$this->pz->id)->assertOk()->assertSee('Bombón');
        $this->getJson('/panel/etiquetas/buscar?q=7501234567893')->assertJsonPath('exacto', true);
        $this->post('/panel/etiquetas/imprimir', ['copias' => [$this->pz->id => 3], 'formato' => 'carta', 'precio' => 1])
            ->assertOk()->assertSee('3 etiqueta(s)')->assertSee('<svg', false)->assertSee('$2.00');
    }

    public function test_mayoreo_en_mostrador_tienda_y_pedido_y_reportes(): void
    {
        $this->actingAs($this->dueno());
        $this->post("/panel/articulos/{$this->pz->id}/mayoreo", ['cantidad_minima' => 10, 'precio' => 1.5])->assertSessionHas('ok');
        $this->post("/panel/articulos/{$this->pz->id}/mayoreo", ['cantidad_minima' => 50, 'precio' => 1.3])->assertSessionHas('ok');
        $this->post("/panel/articulos/{$this->pz->id}/mayoreo", ['cantidad_minima' => 20, 'precio' => 3])->assertSessionHasErrors('precio');

        $this->pz->load('preciosMayoreo');
        $this->assertSame(2.0, $this->pz->precioPara(9));
        $this->assertSame(1.5, $this->pz->precioPara(10));
        $this->assertSame(1.3, $this->pz->precioPara(60));

        // Mostrador: 12 piezas a $1.50 = $18.
        $this->post('/panel/caja/abrir', ['fondo_inicial' => 0]);
        $this->getJson('/panel/venta/buscar?q=7501234567893')->assertJsonPath('resultados.0.mayoreo.0', [10, 1.5]);
        $this->postJson('/panel/ventas', ['renglones' => [['articulo_id' => $this->pz->id, 'cantidad' => 12]], 'metodo_pago' => 'tarjeta'])
            ->assertOk()->assertJsonPath('total', 18);
        $this->assertEquals(1.2, VentaDetalle::first()->costo_unitario);

        // Tienda y pedido con mayoreo.
        $this->get('/')->assertSee('Mayoreo desde 10');
        $c = Cliente::create(['nombre' => 'Ana', 'telefono' => '1', 'correo' => 'ana@ejemplo.test', 'password' => 'secreto123']);
        $this->actingAs($c, 'cliente');
        $this->post('/carrito', ['articulo_id' => $this->pz->id, 'cantidad' => 50]);
        $this->get('/carrito')->assertSee('$65.00')->assertSee('precio de mayoreo');
        // Al cambiar la cantidad en el carrito el precio se recalcula (sale del mayoreo con 40, vuelve con 50).
        $this->putJson('/carrito', ['cantidades' => [$this->pz->id => 40]])->assertJsonPath('total', 60)->assertJsonPath('renglones.0.precio', 1.5);
        $this->putJson('/carrito', ['cantidades' => [$this->pz->id => 5]])->assertJsonPath('total', 10)->assertJsonPath('renglones.0.precio', 2);
        $this->putJson('/carrito', ['cantidades' => [$this->pz->id => 50]])->assertJsonPath('total', 65);
        $this->post('/carrito/confirmar');
        $this->assertEquals(65, Pedido::first()->total);

        // Reportes: venta 18, costo 12 × 1.2 = 14.40 → utilidad 3.60.
        $this->actingAs(Usuario::where('usuario', 'dueno')->first(), 'web');
        $this->get('/panel/reportes')->assertOk()->assertSee('$18.00')->assertSee('$3.60');
        $this->get('/panel/reportes')->assertSee('Desglose de ventas')->assertSee('SPB-V000001')->assertSee('g-categorias', false);
        $det = $this->get('/panel/reportes?exportar=detalle')->assertOk()->streamedContent();
        $this->assertStringContainsString('Folio venta', $det);
        $this->assertStringContainsString('SPB-V000001', $det);
        $this->assertStringContainsString('Pieza', $det);
        $this->assertStringContainsString('1.2', $det);
        $this->get('/panel/reportes?exportar=categorias')->assertOk();
        $csv = $this->get('/panel/reportes?exportar=productos')->assertOk()->streamedContent();
        $this->assertStringContainsString('Bombón', $csv);
        $this->assertStringContainsString('3.6', $csv);
    }

    public function test_reportes_solo_dueno_o_admin(): void
    {
        $emp = Usuario::create(['rol_id' => Rol::ENCARGADO, 'nombre' => 'E', 'usuario' => 'e', 'password' => 'Secreto1234']);
        $this->actingAs($emp)->get('/panel/reportes')->assertForbidden();
    }
}
