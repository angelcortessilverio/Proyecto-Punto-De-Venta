<?php

namespace Tests\Feature;

use App\Models\Articulo;
use App\Models\Cliente;
use App\Models\Conversacion;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Promocion;
use App\Models\Rol;
use App\Models\Usuario;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PromocionesChatTest extends TestCase
{
    use RefreshDatabase;

    private Articulo $a;
    private Usuario $dueno;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->a = Producto::create(['nombre' => 'Gomitas', 'visible_tienda' => true])->articulos()
            ->create(['unidad_medida_id' => 1, 'codigo_barras' => 'GOM', 'precio' => 10, 'costo' => 5, 'stock' => 100]);
        $this->a->preciosMayoreo()->create(['cantidad_minima' => 20, 'precio' => 7]);
        $this->dueno = Usuario::create(['rol_id' => Rol::DUENO, 'nombre' => 'Dueño', 'usuario' => 'dueno', 'password' => 'Secreto1234']);
    }

    public function test_promocion_con_vigencia_y_mejor_precio_con_mayoreo(): void
    {
        $this->actingAs($this->dueno);
        $this->get('/panel/promociones')->assertOk();
        $this->post('/panel/promociones', ['articulos' => [$this->a->id], 'tipo' => 'porcentaje', 'valor' => 20, 'etiqueta' => 'Buen Fin',
            'inicia' => now()->subHour()->format('Y-m-d H:i'), 'termina' => now()->addDays(3)->format('Y-m-d H:i')])->assertSessionHas('ok');
        // No se cruzan dos promociones del mismo artículo.
        $this->post('/panel/promociones', ['articulos' => [$this->a->id], 'tipo' => 'precio', 'valor' => 5,
            'inicia' => now()->format('Y-m-d H:i')])->assertSessionHas('error');

        $a = Articulo::with(['preciosMayoreo', 'promocionVigente'])->find($this->a->id);
        $this->assertSame(8.0, $a->precioVigente());       // 10 - 20%
        $this->assertSame(8.0, $a->precioPara(5));
        $this->assertSame(7.0, $a->precioPara(20));         // mayoreo gana si es menor

        // Tienda: etiqueta, precio tachado, sección de ofertas.
        $this->get('/')->assertSee('🔥 Ofertas')->assertSee('Buen Fin')->assertSee('$8.00');
        $this->get('/?ofertas=1')->assertSee('Gomitas');

        // Mostrador cobra el precio de promoción.
        $this->post('/panel/caja/abrir', ['fondo_inicial' => 0]);
        $this->getJson('/panel/venta/buscar?q=GOM')->assertJsonPath('resultados.0.precio', 8)->assertJsonPath('resultados.0.precio_normal', 10);
        $this->postJson('/panel/ventas', ['renglones' => [['articulo_id' => $this->a->id, 'cantidad' => 3]], 'metodo_pago' => 'tarjeta'])
            ->assertJsonPath('total', 24);

        // Al terminar, vuelve el precio normal.
        $this->post('/panel/promociones/'.Promocion::first()->id.'/terminar')->assertSessionHas('ok');
        $this->assertSame(10.0, Articulo::find($this->a->id)->precioVigente());
        $this->get('/')->assertDontSee('Buen Fin');
    }

    public function test_editar_promocion(): void
    {
        $this->actingAs($this->dueno)->post('/panel/promociones', ['articulos' => [$this->a->id], 'tipo' => 'porcentaje', 'valor' => 10,
            'inicia' => now()->subHour()->format('Y-m-d H:i')]);
        $p = Promocion::first();
        $this->get('/panel/promociones')->assertSee('Editar');
        $this->put("/panel/promociones/{$p->id}", ['tipo' => 'precio', 'valor' => 12, 'inicia' => now()->subHour()->format('Y-m-d H:i')])->assertSessionHas('error');
        $this->put("/panel/promociones/{$p->id}", ['tipo' => 'precio', 'valor' => 6.5, 'etiqueta' => 'Remate',
            'inicia' => now()->subHour()->format('Y-m-d H:i'), 'termina' => now()->addDay()->format('Y-m-d H:i')])->assertSessionHas('ok');
        $this->assertSame(6.5, Articulo::find($this->a->id)->precioVigente());
        $this->assertSame('Remate', $p->fresh()->etiqueta);
    }

    public function test_promocion_futura_no_aplica_todavia(): void
    {
        $this->actingAs($this->dueno)->post('/panel/promociones', ['articulos' => [$this->a->id], 'tipo' => 'precio', 'valor' => 6,
            'inicia' => now()->addDay()->format('Y-m-d H:i')])->assertSessionHas('ok');
        $this->assertSame(10.0, Articulo::find($this->a->id)->precioVigente());
        $this->travel(2)->days();
        $this->assertSame(6.0, Articulo::find($this->a->id)->precioVigente());

        // Pedido en línea con el precio de promoción.
        $c = Cliente::create(['nombre' => 'Ana', 'telefono' => '1', 'correo' => 'ana@ejemplo.test', 'password' => 'secreto123']);
        $this->actingAs($c, 'cliente')->post('/carrito', ['articulo_id' => $this->a->id, 'cantidad' => 2]);
        $this->post('/carrito/confirmar');
        $this->assertEquals(12, Pedido::first()->total);
    }

    public function test_chat_cliente_y_empleado_en_turno(): void
    {
        $c = Cliente::create(['nombre' => 'Ana', 'telefono' => '555', 'correo' => 'ana@ejemplo.test', 'password' => 'secreto123']);
        $emp = Usuario::create(['rol_id' => Rol::EMPLEADO, 'nombre' => 'Luis', 'usuario' => 'luis', 'password' => 'Secreto1234']);

        // Sin sesión no hay chat.
        $this->getJson('/chat')->assertUnauthorized();

        $this->actingAs($c, 'cliente');
        $this->postJson('/chat', ['cuerpo' => '¿Tienen mazapán?'])->assertOk()->assertJsonPath('mensaje.de_tienda', false);
        $conv = Conversacion::first();

        // El empleado ve el aviso, abre y contesta.
        $this->actingAs($emp, 'web');
        $this->getJson('/panel/mensajes/contador')->assertJsonPath('pendientes', 1);
        $this->get('/panel/mensajes')->assertOk();
        $this->getJson('/panel/mensajes/conversaciones')->assertJsonPath('conversaciones.0.cliente', 'Ana')->assertJsonPath('conversaciones.0.no_leidos', 1);
        $this->getJson("/panel/mensajes/{$conv->id}")->assertJsonPath('mensajes.0.cuerpo', '¿Tienen mazapán?');
        $this->getJson('/panel/mensajes/contador')->assertJsonPath('pendientes', 0);
        $this->postJson("/panel/mensajes/{$conv->id}", ['cuerpo' => 'Sí, de 20 piezas'])->assertOk()->assertJsonPath('mensaje.autor', 'Luis');

        // El cliente recibe la respuesta a nombre de la tienda (sin decir qué empleado).
        $this->actingAs($c, 'cliente');
        $this->getJson('/chat?desde=0')->assertJsonPath('no_leidos', 1)->assertJsonPath('mensajes.1.autor', null)->assertJsonPath('mensajes.1.de_tienda', true);
        $this->getJson('/chat?desde=0&abierto=1');
        $this->getJson('/chat?desde=0')->assertJsonPath('no_leidos', 0);

        // Un cliente no puede leer conversaciones de otro (solo existe su propio hilo).
        $otro = Cliente::create(['nombre' => 'B', 'telefono' => '1', 'correo' => 'b@ejemplo.test', 'password' => 'secreto123']);
        $this->actingAs($otro, 'cliente')->getJson('/chat')->assertJsonCount(0, 'mensajes');
    }
}
