<?php

namespace Tests\Feature;

use App\Models\Categoria;
use App\Models\Cliente;
use App\Models\Marca;
use App\Models\PedidoEspecial;
use App\Models\Producto;
use App\Models\Rol;
use App\Models\Usuario;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MarcasYAvisosTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $dueno;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->dueno = Usuario::create(['rol_id' => Rol::DUENO, 'nombre' => 'Dueña', 'usuario' => 'duena', 'password' => 'Secreto1234']);
    }

    public function test_alta_rapida_de_categoria_y_marca_y_producto_con_marca(): void
    {
        $this->actingAs($this->dueno);
        $c = $this->postJson('/panel/opciones/categoria', ['nombre' => 'Dulces'])->assertOk()->assertJsonPath('nueva', true)->json();
        $this->postJson('/panel/opciones/categoria', ['nombre' => 'dulces'])->assertJsonPath('nueva', false)->assertJsonPath('id', $c['id']);
        $m = $this->postJson('/panel/opciones/marca', ['nombre' => 'Vero'])->assertOk()->assertJsonPath('texto', 'Vero')->json();
        $this->postJson('/panel/opciones/marca', ['nombre' => 'VERO'])->assertJsonPath('nueva', false);

        $this->get('/panel/productos/create')->assertOk()->assertSee('Busca o crea');
        $this->post('/panel/productos', ['nombre' => 'Paleta Mix', 'categoria_id' => $c['id'], 'marca_id' => $m['id'], 'visible_tienda' => 1, 'activo' => 1])
            ->assertSessionHasNoErrors();
        $p = Producto::first();
        $this->assertSame($m['id'], $p->marca_id);
        $p->articulos()->create(['unidad_medida_id' => 1, 'codigo_barras' => 'PM1', 'precio' => 3, 'stock' => 5]);

        // Tienda: la marca aparece en la tarjeta, se busca por marca y se filtra dentro de la categoría.
        $cat = Categoria::find($c['id']);
        $this->get('/?q=vero')->assertSee('Paleta Mix');
        $this->get('/?categoria='.$cat->slug)->assertSee('Marcas:')->assertSee('Vero');
        $this->get('/?categoria='.$cat->slug.'&marca='.Marca::first()->slug)->assertSee('Paleta Mix');
        $this->get('/panel/categorias')->assertSee('Marcas')->assertSee('Vero');
        $this->get('/panel/productos?q=vero')->assertSee('Paleta Mix');
    }

    public function test_foto_de_referencia_y_avisos_del_menu(): void
    {
        Storage::fake('publico');
        $c = Cliente::create(['nombre' => 'Ana', 'telefono' => '1', 'correo' => 'ana@ejemplo.test', 'password' => 'secreto123']);
        $this->actingAs($c, 'cliente')->post('/pedido-especial', [
            'descripcion' => 'Figuras de chocolate de Mamá Coco', 'cantidad' => 6,
            'fecha_entrega' => now()->addDays(9)->format('Y-m-d H:i'),
            'imagen_referencia' => UploadedFile::fake()->image('coco.jpg', 600, 600),
        ])->assertRedirect();
        $p = PedidoEspecial::first();
        $this->assertNotNull($p->imagen_referencia);
        Storage::disk('publico')->assertExists($p->imagen_referencia);
        $this->get("/pedido-especial/{$p->id}")->assertSee('Tu foto de referencia');

        $this->actingAs($this->dueno, 'web');
        $this->get("/panel/especiales/{$p->id}")->assertSee('Foto de referencia del cliente');
        // Aviso en el menú: 1 por cotizar.
        $this->get('/panel')->assertSee('Por cotizar');
        $this->getJson('/panel/mensajes/contador')->assertJsonPath('especiales.solicitado', 1);
    }
}
