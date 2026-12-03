<?php

namespace Tests\Feature;

use App\Models\CorteCaja;
use App\Models\Producto;
use App\Models\Rol;
use App\Models\SolicitudCorte;
use App\Models\Usuario;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SolicitudCorteTest extends TestCase
{
    use RefreshDatabase;

    public function test_corte_autorizado_a_distancia(): void
    {
        $this->seed(DatabaseSeeder::class);
        $emp = Usuario::create(['rol_id' => Rol::EMPLEADO, 'nombre' => 'Alejandro', 'usuario' => 'ale', 'password' => 'Secreto1234']);
        $enc = Usuario::create(['rol_id' => Rol::ENCARGADO, 'nombre' => 'Encargada', 'usuario' => 'enc', 'password' => 'Secreto1234']);
        $art = Producto::create(['nombre' => 'Chicle'])->articulos()->create(['unidad_medida_id' => 1, 'codigo_barras' => 'C1', 'precio' => 10, 'stock' => 50]);

        $this->actingAs($emp);
        $this->post('/panel/caja/abrir', ['fondo_inicial' => 100]);
        $this->postJson('/panel/ventas', ['renglones' => [['articulo_id' => $art->id, 'cantidad' => 3]], 'metodo_pago' => 'efectivo', 'recibido' => 30])->assertOk();

        // El empleado envía la solicitud: no puede vender mientras espera.
        $this->post('/panel/caja/solicitar', ['efectivo_contado' => 125, 'notas' => 'Faltan 5'])->assertSessionHas('ok');
        $this->post('/panel/caja/solicitar', ['efectivo_contado' => 125])->assertSessionHas('error');
        $this->get('/panel/venta')->assertRedirect('/panel/caja');
        $this->postJson('/panel/ventas', ['renglones' => [['articulo_id' => $art->id, 'cantidad' => 1]], 'metodo_pago' => 'tarjeta'])->assertStatus(422);
        $this->get('/panel/caja')->assertSee('Corte esperando autorización');
        $this->get('/panel/caja/solicitudes')->assertForbidden();

        // El encargado lo ve en su panel; rechazar exige notas.
        $s = SolicitudCorte::first();
        $this->actingAs($enc);
        $this->get('/panel')->assertSee('Corte por autorizar');
        $this->get('/panel/caja/solicitudes')->assertOk()->assertSee('Alejandro pide autorizar')->assertSee('Faltante')->assertSee('Faltan 5');
        $this->post("/panel/caja/solicitudes/{$s->id}/resolver", ['decision' => 'rechazar'])->assertSessionHasErrors('notas_encargado');
        $this->post("/panel/caja/solicitudes/{$s->id}/resolver", ['decision' => 'rechazar', 'notas_encargado' => 'Vuelve a contar'])->assertSessionHas('ok');
        $this->assertSame('abierto', CorteCaja::first()->estado);

        // El empleado ve el rechazo, puede vender y vuelve a enviar.
        $this->actingAs($emp)->get('/panel/caja')->assertSee('Vuelve a contar');
        $this->get('/panel/venta')->assertOk();
        $this->post('/panel/caja/solicitar', ['efectivo_contado' => 130]);

        $s2 = SolicitudCorte::where('estado', 'pendiente')->first();
        $this->actingAs($enc)->post("/panel/caja/solicitudes/{$s2->id}/resolver", ['decision' => 'autorizar', 'notas_encargado' => 'Todo bien'])
            ->assertRedirect('/panel/caja/cortes/'.CorteCaja::first()->id);

        $corte = CorteCaja::first();
        $this->assertSame('cerrado', $corte->estado);
        $this->assertSame($emp->id, $corte->cerrado_por);
        $this->assertSame($enc->id, $corte->autorizado_por);
        $this->assertEquals(130, $corte->efectivo_contado);
        $this->assertEquals(0, $corte->diferencia);
        $this->assertSame('Todo bien', $corte->notas_autorizacion);
        $this->get('/panel/caja/cortes/'.$corte->id)->assertSee('Todo bien')->assertSee('Cuadra exacto');
        $this->post("/panel/caja/solicitudes/{$s2->id}/resolver", ['decision' => 'autorizar'])->assertSessionHas('error');
    }
}
