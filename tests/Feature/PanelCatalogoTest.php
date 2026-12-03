<?php

namespace Tests\Feature;

use App\Models\Articulo;
use App\Models\Bitacora;
use App\Models\Producto;
use App\Models\Rol;
use App\Models\Usuario;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PanelCatalogoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function usuario(int $rol): Usuario
    {
        return Usuario::create(['rol_id' => $rol, 'nombre' => "Prueba $rol", 'usuario' => "prueba$rol", 'password' => 'secreto123']);
    }

    public function test_login_y_acceso_por_rol(): void
    {
        $this->get('/panel')->assertRedirect('/panel/login');

        $this->post('/panel/login', ['usuario' => 'prueba1', 'password' => 'mal'])->assertSessionHasErrors('usuario');

        $this->usuario(Rol::EMPLEADO);
        $this->post('/panel/login', ['usuario' => 'prueba1', 'password' => 'secreto123'])->assertRedirect('/panel');
        $this->get('/panel')->assertOk()->assertSee('Prueba 1');
        $this->get('/panel/inventario/entrada')->assertOk();
        $this->get('/panel/productos')->assertForbidden();
    }

    public function test_dueno_crea_producto_articulos_y_entrada_por_escaneo(): void
    {
        $dueno = $this->usuario(Rol::DUENO);
        $this->actingAs($dueno);

        $this->post('/panel/categorias', ['nombre' => 'Chocolates'])->assertSessionHasNoErrors();
        $cat = \App\Models\Categoria::first();
        $this->post('/panel/categorias', ['nombre' => 'Barras', 'padre_id' => $cat->id])->assertSessionHasNoErrors();
        $this->get('/panel/categorias')->assertOk()->assertSee('Barras');

        $this->post('/panel/productos', ['nombre' => 'Paleta Payaso', 'categoria_id' => $cat->id, 'visible_tienda' => 1, 'activo' => 1])
            ->assertSessionHasNoErrors();
        $p = Producto::first();
        $this->assertSame($dueno->id, $p->creado_por);

        $pz = 1; $cj = 2;
        $this->post("/panel/productos/{$p->id}/articulos", ['unidad_medida_id' => $pz, 'codigo_barras' => '7501', 'precio' => 15, 'costo' => 10, 'stock_inicial' => 5])
            ->assertSessionHasNoErrors();
        $pieza = Articulo::where('codigo_barras', '7501')->first();
        $this->assertEquals(5, $pieza->stock);

        $this->post("/panel/productos/{$p->id}/articulos", ['unidad_medida_id' => $cj, 'codigo_barras' => '7502', 'precio' => 160,
            'contiene_articulo_id' => $pieza->id, 'cantidad_contenida' => 12])->assertSessionHasNoErrors();

        // Código repetido se rechaza.
        $this->post("/panel/productos/{$p->id}/articulos", ['unidad_medida_id' => 3, 'codigo_barras' => '7501', 'precio' => 1])
            ->assertSessionHasErrors('codigo_barras');

        $this->get("/panel/productos/{$p->id}/edit")->assertOk()->assertSee('7502')->assertSee('12 Piezas');
        $this->get('/panel/productos?q=7502')->assertOk()->assertSee('Paleta Payaso');

        // Entrada escaneando.
        $this->postJson('/panel/inventario/buscar', ['codigo' => '7502'])->assertOk()->assertJsonPath('articulo.um', 'Caja');
        $this->postJson('/panel/inventario/buscar', ['codigo' => 'nada'])->assertNotFound();
        $caja = Articulo::where('codigo_barras', '7502')->first();
        $this->postJson('/panel/inventario/entrada', ['articulo_id' => $caja->id, 'cantidad' => 3, 'costo_unitario' => 120])
            ->assertOk()->assertJsonPath('articulo.stock', 3);

        $caja->refresh();
        $this->assertEquals(120, $caja->costo);
        $this->assertNotNull($caja->fecha_ultima_compra);
        $this->assertDatabaseHas('movimientos_inventario', ['articulo_id' => $caja->id, 'tipo' => 'entrada', 'usuario_id' => $dueno->id]);
        $this->assertTrue(Bitacora::where('tabla', 'articulos')->where('accion', 'editar')->where('usuario_id', $dueno->id)->exists());

        $this->get('/panel/inventario/entrada')->assertOk()->assertSee('Paleta Payaso');
    }
}
