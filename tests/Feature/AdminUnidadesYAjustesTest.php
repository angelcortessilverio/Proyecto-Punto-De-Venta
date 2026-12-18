<?php

namespace Tests\Feature;

use App\Models\Articulo;
use App\Models\Producto;
use App\Models\Rol;
use App\Models\UnidadMedida;
use App\Models\Usuario;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Administrador: unidades de medida y ajustes de inventario. */
class AdminUnidadesYAjustesTest extends TestCase
{
    use RefreshDatabase;

    private function como(int $rol): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->actingAs(Usuario::create(['rol_id' => $rol, 'nombre' => 'X', 'usuario' => 'u'.$rol, 'password' => 'Secreto1234']));
    }

    public function test_solo_el_administrador_entra(): void
    {
        $this->como(Rol::DUENO);
        $this->get(route('panel.unidades.index'))->assertForbidden();
        $this->get(route('panel.admin.inventario'))->assertForbidden();
    }

    public function test_el_administrador_crea_edita_y_borra_unidades(): void
    {
        $this->como(Rol::ADMINISTRADOR);
        $this->get(route('panel.unidades.index'))->assertOk();
        $this->post(route('panel.unidades.store'), ['nombre' => 'Bolsita', 'abreviatura' => 'bols'])->assertSessionHasNoErrors();
        $u = UnidadMedida::where('nombre', 'Bolsita')->firstOrFail();
        $this->post(route('panel.unidades.store'), ['nombre' => 'bolsita', 'abreviatura' => 'x'])->assertSessionHasErrors('nombre');

        $this->put(route('panel.unidades.update', $u), ['nombre' => 'Bolsa chica', 'abreviatura' => 'bols', 'activo' => 0])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('unidades_medida', ['id' => $u->id, 'nombre' => 'Bolsa chica', 'activo' => 0]);

        $producto = Producto::create(['nombre' => 'P']);
        $producto->articulos()->create(['unidad_medida_id' => $u->id, 'codigo_barras' => 'X1', 'precio' => 1, 'stock' => 1]);
        $this->delete(route('panel.unidades.destroy', $u))->assertSessionHas('error');
        $this->assertDatabaseHas('unidades_medida', ['id' => $u->id]);

        $libre = UnidadMedida::create(['nombre' => 'Libre', 'abreviatura' => 'lib']);
        $this->delete(route('panel.unidades.destroy', $libre))->assertSessionHas('ok');
        $this->assertDatabaseMissing('unidades_medida', ['id' => $libre->id]);
    }

    public function test_el_administrador_corrige_existencias_y_minimo(): void
    {
        $this->como(Rol::ADMINISTRADOR);
        $a = Producto::create(['nombre' => 'Paleta'])->articulos()->create(['unidad_medida_id' => 1, 'codigo_barras' => 'P1', 'precio' => 2, 'stock' => 10]);

        $this->get(route('panel.admin.inventario', ['q' => 'Paleta']))->assertOk()->assertSee('Paleta');
        $this->post(route('panel.admin.inventario.guardar', $a), ['conteo' => 7, 'stock_minimo' => 3, 'nota' => 'conteo'])->assertSessionHas('ok');

        $a = $a->fresh();
        $this->assertEquals(7, $a->stock);
        $this->assertEquals(3, $a->stock_minimo);
        $this->assertDatabaseHas('movimientos_inventario', ['articulo_id' => $a->id, 'tipo' => 'ajuste', 'cantidad' => -3, 'metodo' => 'manual']);

        $a->update(['stock_apartado' => 5]);
        $this->post(route('panel.admin.inventario.guardar', $a), ['conteo' => 2])->assertSessionHasErrors('conteo');
        $this->assertEquals(7, $a->fresh()->stock);
    }
}
