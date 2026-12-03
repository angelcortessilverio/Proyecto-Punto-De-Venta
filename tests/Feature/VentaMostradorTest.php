<?php

namespace Tests\Feature;

use App\Models\Articulo;
use App\Models\CorteCaja;
use App\Models\Producto;
use App\Models\Rol;
use App\Models\Usuario;
use App\Models\Venta;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VentaMostradorTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $empleado;
    private Usuario $encargado;
    private Articulo $paleta;
    private Articulo $chicle;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->empleado = Usuario::create(['rol_id' => Rol::EMPLEADO, 'nombre' => 'Emp', 'usuario' => 'emp', 'password' => 'secreto123']);
        $this->encargado = Usuario::create(['rol_id' => Rol::ENCARGADO, 'nombre' => 'Enc', 'usuario' => 'enc', 'password' => 'clave-enc']);

        $p = Producto::create(['nombre' => 'Paleta']);
        $this->paleta = $p->articulos()->create(['unidad_medida_id' => 1, 'codigo_barras' => '111', 'precio' => 7.5, 'stock' => 10, 'stock_apartado' => 2]);
        $c = Producto::create(['nombre' => 'Chicle']);
        $this->chicle = $c->articulos()->create(['unidad_medida_id' => 1, 'codigo_barras' => '222', 'precio' => 2, 'stock' => 50]);
    }

    public function test_no_se_vende_sin_caja_abierta(): void
    {
        $this->actingAs($this->empleado)->get('/panel/venta')->assertRedirect('/panel/caja');
        $this->postJson('/panel/ventas', ['renglones' => [['articulo_id' => $this->chicle->id, 'cantidad' => 1]], 'metodo_pago' => 'tarjeta'])
            ->assertStatus(422)->assertJsonPath('message', 'Primero abre la caja.');
    }

    public function test_venta_completa_y_corte_autorizado(): void
    {
        $this->actingAs($this->empleado);
        $this->post('/panel/caja/abrir', ['fondo_inicial' => 500])->assertRedirect('/panel/venta');
        $this->get('/panel/venta')->assertOk();

        $this->getJson('/panel/venta/buscar?q=111')->assertJsonPath('exacto', true)->assertJsonPath('resultados.0.disponible', 8);
        $this->getJson('/panel/venta/buscar?q=chic')->assertJsonPath('exacto', false)->assertJsonCount(1, 'resultados');

        // Efectivo: 2 paletas (15) + 5 chicles (10) = 25, paga con 50.
        $r = $this->postJson('/panel/ventas', [
            'renglones' => [['articulo_id' => $this->paleta->id, 'cantidad' => 2], ['articulo_id' => $this->chicle->id, 'cantidad' => 5]],
            'metodo_pago' => 'efectivo', 'recibido' => 50,
        ])->assertOk()->assertJsonPath('total', 25)->assertJsonPath('cambio', 25)->assertJsonPath('folio', 'SPB-V000001');

        $this->assertEquals(8, $this->paleta->fresh()->stock);
        $this->assertEquals(45, $this->chicle->fresh()->stock);
        $this->assertDatabaseHas('movimientos_inventario', ['articulo_id' => $this->chicle->id, 'tipo' => 'venta', 'cantidad' => -5]);

        // No deja vender lo apartado: hay 8 físicas, 2 apartadas → 6 disponibles.
        $this->postJson('/panel/ventas', ['renglones' => [['articulo_id' => $this->paleta->id, 'cantidad' => 7]], 'metodo_pago' => 'tarjeta'])
            ->assertStatus(422);

        // Efectivo insuficiente.
        $this->postJson('/panel/ventas', ['renglones' => [['articulo_id' => $this->chicle->id, 'cantidad' => 1]], 'metodo_pago' => 'efectivo', 'recibido' => 1])
            ->assertStatus(422);

        // Tarjeta.
        $this->postJson('/panel/ventas', ['renglones' => [['articulo_id' => $this->chicle->id, 'cantidad' => 10]], 'metodo_pago' => 'tarjeta'])->assertOk();

        $this->get('/panel/ventas')->assertOk()->assertSee('SPB-V000001')->assertSee('$45.00');
        $this->get('/panel/ventas/'.Venta::first()->id.'/ticket')->assertOk()->assertSee('Chicle')->assertSee('@page { size: 58mm auto', false);   // sin ajuste elegido: papel de 58 mm
        $this->get('/panel/ventas/'.Venta::first()->id.'/ticket')->assertSee('onload="window.print()"', false);                       // Imprimir
        $this->get('/panel/ventas/'.Venta::first()->id.'/ticket?ver=1')->assertOk()->assertSee('Chicle')->assertSee('Vista previa del ticket')->assertDontSee('onload="window.print()"', false);   // Ver
        $this->get('/panel/ticket-prueba')->assertOk()->assertSee('TICKET DE PRUEBA');
        $this->get('/panel/ventas/'.Venta::first()->id.'/detalle')->assertOk()->assertSee('Venta SPB-V000001')->assertSee('Venta de mostrador')->assertSee('Paleta');

        // El empleado no puede cancelar ni ver cortes.
        $this->post('/panel/ventas/1/cancelar')->assertForbidden();

        // Corte: el empleado necesita autorización válida de un encargado.
        $this->post('/panel/caja/cerrar', ['efectivo_contado' => 520, 'autoriza_usuario' => 'enc', 'autoriza_password' => 'mala'])
            ->assertSessionHasErrors('autoriza_usuario');
        $this->post('/panel/caja/cerrar', ['efectivo_contado' => 520, 'autoriza_usuario' => 'emp', 'autoriza_password' => 'secreto123'])
            ->assertSessionHasErrors('autoriza_usuario');
        $this->post('/panel/caja/cerrar', ['efectivo_contado' => 520, 'autoriza_usuario' => 'enc', 'autoriza_password' => 'clave-enc'])
            ->assertSessionHasNoErrors();

        $corte = CorteCaja::first();
        $this->assertSame('cerrado', $corte->estado);
        $this->assertEquals(525, $corte->efectivo_esperado); // 500 fondo + 25 efectivo
        $this->assertEquals(-5, $corte->diferencia);
        $this->assertSame($this->encargado->id, $corte->autorizado_por);
        $this->assertSame($this->empleado->id, $corte->cerrado_por);

        // El empleado que cerró ve su corte y su ticket; otro empleado no.
        $this->get('/panel/caja/cortes/'.$corte->id)->assertOk()->assertSee('Ver ticket de corte')->assertSee('Imprimir ticket de corte');
        $this->get('/panel/caja/cortes/'.$corte->id.'/ticket')->assertOk()->assertSee('CORTE DE CAJA')->assertSee('FALTANTE')->assertSee('@page', false)
            ->assertSee('onload="window.print()"', false)->assertDontSee('Vista previa del ticket');      // «Imprimir»: sale directo
        $this->get('/panel/caja/cortes/'.$corte->id.'/ticket?ver=1')->assertOk()->assertSee('CORTE DE CAJA')
            ->assertSee('Vista previa del ticket')->assertDontSee('onload="window.print()"', false);   // «Ver»: solo se muestra
        $otro = Usuario::create(['rol_id' => Rol::EMPLEADO, 'nombre' => 'Otro', 'usuario' => 'otro', 'password' => 'Secreto1234']);
        $this->actingAs($otro)->get('/panel/caja/cortes/'.$corte->id.'/ticket')->assertForbidden();
    }

    public function test_encargado_cancela_venta_y_regresa_stock(): void
    {
        $this->actingAs($this->encargado);
        $this->post('/panel/caja/abrir', ['fondo_inicial' => 0]);
        $this->postJson('/panel/ventas', ['renglones' => [['articulo_id' => $this->chicle->id, 'cantidad' => 4]], 'metodo_pago' => 'efectivo', 'recibido' => 10])->assertOk();
        $this->assertEquals(46, $this->chicle->fresh()->stock);

        $venta = Venta::first();
        $this->post("/panel/ventas/{$venta->id}/cancelar", ['motivo' => 'Se equivocó'])->assertSessionHas('ok');
        $this->assertSame('cancelada', $venta->fresh()->estado);
        $this->assertEquals(50, $this->chicle->fresh()->stock);
        $this->post("/panel/ventas/{$venta->id}/cancelar")->assertSessionHas('error');

        // El encargado cierra sin pedir autorización a otro.
        $this->post('/panel/caja/cerrar', ['efectivo_contado' => 0])->assertSessionHasNoErrors();
        $this->get('/panel/caja/cortes')->assertOk();
        $this->get('/panel/caja/cortes/'.CorteCaja::first()->id)->assertOk()->assertSee('Cuadra exacto');
    }
}
