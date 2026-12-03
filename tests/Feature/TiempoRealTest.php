<?php

namespace Tests\Feature;

use App\Events\AvisoTiempoReal;
use App\Models\Cliente;
use App\Models\Conversacion;
use App\Models\Producto;
use App\Models\Rol;
use App\Models\Usuario;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class TiempoRealTest extends TestCase
{
    use RefreshDatabase;

    public function test_avisos_por_sockets_al_haber_pedido_y_mensajes(): void
    {
        $this->seed(DatabaseSeeder::class);
        Event::fake([AvisoTiempoReal::class]);

        $art = Producto::create(['nombre' => 'Paleta', 'visible_tienda' => true])->articulos()
            ->create(['unidad_medida_id' => 1, 'codigo_barras' => 'P1', 'precio' => 5, 'stock' => 10]);
        $c = Cliente::create(['nombre' => 'Ana', 'telefono' => '1', 'correo' => 'ana@ejemplo.test', 'password' => 'secreto123']);

        $this->actingAs($c, 'cliente');
        $this->post('/carrito', ['articulo_id' => $art->id, 'cantidad' => 2]);
        $this->post('/carrito/confirmar');
        Event::assertDispatched(AvisoTiempoReal::class, fn ($e) => $e->canal === 'panel' && $e->tipo === 'pedidos');
        Event::assertDispatched(AvisoTiempoReal::class, fn ($e) => $e->canal === "cliente.{$c->id}" && $e->tipo === 'pedido');

        $this->postJson('/chat', ['cuerpo' => 'Hola']);
        Event::assertDispatched(AvisoTiempoReal::class, fn ($e) => $e->canal === 'panel' && $e->tipo === 'chat');

        $emp = Usuario::create(['rol_id' => Rol::EMPLEADO, 'nombre' => 'Luis', 'usuario' => 'luis', 'password' => 'Secreto1234']);
        $this->actingAs($emp, 'web')->postJson('/panel/mensajes/'.Conversacion::first()->id, ['cuerpo' => 'Hola, ¿en qué te ayudo?']);
        Event::assertDispatched(AvisoTiempoReal::class, fn ($e) => $e->canal === "cliente.{$c->id}" && $e->tipo === 'chat');

        // El aviso viaja por un canal privado y solo dice qué cambió.
        $e = new AvisoTiempoReal('panel', 'pedidos', ['folio' => 'SPB-P000001']);
        $this->assertSame('private-panel', $e->broadcastOn()[0]->name);
        $this->assertSame(['tipo' => 'pedidos', 'folio' => 'SPB-P000001'], $e->broadcastWith());
    }
}
