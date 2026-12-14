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

class ArticulosPresentacionesTest extends TestCase
{
    use RefreshDatabase;

    private Producto $p;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->actingAs(Usuario::create(['rol_id' => Rol::DUENO, 'nombre' => 'D', 'usuario' => 'dueno', 'password' => 'Secreto1234']));
        $this->p = Producto::create(['nombre' => 'Mazapán']);
    }

    private function url(): string
    {
        return "/panel/productos/{$this->p->id}/articulos";
    }

    private function um(string $abr): int
    {
        return UnidadMedida::where('abreviatura', $abr)->value('id');
    }

    public function test_sin_codigo_de_barras_se_genera_uno_interno_y_unico(): void
    {
        $this->post($this->url(), ['unidad_medida_id' => $this->um('PZ'), 'precio' => 5])->assertSessionHasNoErrors();
        $this->post($this->url(), ['unidad_medida_id' => $this->um('CJ'), 'codigo_barras' => '   ', 'precio' => 100])->assertSessionHasNoErrors();

        $codigos = Articulo::pluck('codigo_barras');
        $this->assertCount(2, $codigos);
        foreach ($codigos as $c) {
            $this->assertMatchesRegularExpression('/^20\d{11}$/', $c);   // EAN-13 interno (prefijo 20)
        }
        $this->assertCount(2, $codigos->unique());
    }

    public function test_se_puede_registrar_una_unidad_nueva_al_momento(): void
    {
        $this->post($this->url(), ['unidad_medida_id' => '__nueva', 'unidad_nueva_nombre' => 'Docena', 'unidad_nueva_abreviatura' => 'doc', 'precio' => 50])
            ->assertSessionHasNoErrors();
        $u = UnidadMedida::where('nombre', 'Docena')->first();
        $this->assertNotNull($u);
        $this->assertSame('DOC', $u->abreviatura);
        $this->assertSame($u->id, Articulo::first()->unidad_medida_id);

        // Faltan los datos de la unidad nueva: se pide el nombre.
        $this->post($this->url(), ['unidad_medida_id' => '__nueva', 'precio' => 1])->assertSessionHasErrors(['unidad_nueva_nombre', 'unidad_nueva_abreviatura']);

        // Si escribe una que ya existe (por nombre), se usa la existente en vez de duplicarla.
        $antes = UnidadMedida::count();
        $this->post($this->url(), ['unidad_medida_id' => '__nueva', 'unidad_nueva_nombre' => 'caja', 'unidad_nueva_abreviatura' => 'XX', 'precio' => 100])->assertSessionHasNoErrors();
        $this->assertSame($antes, UnidadMedida::count());
        $this->assertSame($this->um('CJ'), Articulo::orderByDesc('id')->first()->unidad_medida_id);
    }

    public function test_contiene_acepta_cualquier_unidad_y_crea_el_articulo_que_falta(): void
    {
        // Primero la caja, que contiene 12 piezas, aunque todavía no exista el artículo "pieza".
        $this->post($this->url(), ['unidad_medida_id' => $this->um('CJ'), 'precio' => 120, 'costo' => 60, 'contiene_unidad_id' => $this->um('PZ'), 'cantidad_contenida' => 12, 'desempacable' => 1])
            ->assertSessionHasNoErrors();

        $caja = Articulo::where('unidad_medida_id', $this->um('CJ'))->first();
        $pieza = Articulo::where('unidad_medida_id', $this->um('PZ'))->first();
        $this->assertNotNull($pieza, 'la pieza se crea sola');
        $this->assertSame($pieza->id, $caja->contiene_articulo_id);
        $this->assertEquals(12, $caja->cantidad_contenida);
        $this->assertEquals(10.00, $pieza->precio);        // 120 / 12
        $this->assertEquals(5.00, $pieza->costo);          // 60 / 12
        $this->assertMatchesRegularExpression('/^20\d{11}$/', $pieza->codigo_barras);
        $this->assertSame(2, $this->p->articulos()->count());

        // Si luego se agrega la pieza a mano ya existe: se avisa y no se duplica.
        $this->post($this->url(), ['unidad_medida_id' => $this->um('PZ'), 'precio' => 10])->assertSessionHasErrors('unidad_medida_id');
    }

    public function test_contiene_una_unidad_nueva_y_reutiliza_el_articulo_si_ya_existe(): void
    {
        $this->post($this->url(), ['unidad_medida_id' => $this->um('PAQ'), 'precio' => 30, 'contiene_unidad_id' => '__nueva',
            'contiene_nueva_nombre' => 'Bolsita', 'contiene_nueva_abreviatura' => 'bol', 'cantidad_contenida' => 6, 'desempacable' => 1])->assertSessionHasNoErrors();
        $bolsita = UnidadMedida::where('nombre', 'Bolsita')->first();
        $this->assertNotNull($bolsita);
        $this->assertSame(1, Articulo::where('unidad_medida_id', $bolsita->id)->count());

        // Una caja que contiene esas mismas bolsitas: usa el artículo que ya existe, sin crear otro.
        $this->post($this->url(), ['unidad_medida_id' => $this->um('CJ'), 'precio' => 300, 'contiene_unidad_id' => $bolsita->id, 'cantidad_contenida' => 10, 'desempacable' => 1])->assertSessionHasNoErrors();
        $this->assertSame(1, Articulo::where('unidad_medida_id', $bolsita->id)->count());
        $this->assertSame(3, $this->p->articulos()->count());
    }

    public function test_no_puede_contenerse_a_si_mismo_ni_hacer_ciclos(): void
    {
        $this->post($this->url(), ['unidad_medida_id' => $this->um('CJ'), 'precio' => 1, 'contiene_unidad_id' => $this->um('CJ'), 'cantidad_contenida' => 2])
            ->assertSessionHasErrors('contiene_unidad_id');
        $this->assertSame(0, Articulo::count());                      // nada quedó a medias

        $this->post($this->url(), ['unidad_medida_id' => $this->um('CJ'), 'precio' => 100, 'contiene_unidad_id' => $this->um('PZ'), 'cantidad_contenida' => 10, 'desempacable' => 1]);
        $pieza = Articulo::where('unidad_medida_id', $this->um('PZ'))->first();
        // La pieza no puede "contener" la caja que ya la contiene a ella.
        $this->put("/panel/articulos/{$pieza->id}", ['unidad_medida_id' => $this->um('PZ'), 'codigo_barras' => $pieza->codigo_barras, 'precio' => 10, 'activo' => 1,
            'contiene_unidad_id' => $this->um('CJ'), 'cantidad_contenida' => 1, 'desempacable' => 1])->assertSessionHasErrors('contiene_unidad_id');
    }

    public function test_contiene_es_un_dato_informativo_y_no_exige_el_articulo_ni_el_desempaque(): void
    {
        // La caja trae 12 piezas, pero sin activar «se puede desempacar»: no se crea ni se enlaza ninguna pieza.
        $this->post($this->url(), ['unidad_medida_id' => $this->um('CJ'), 'precio' => 120, 'contiene_unidad_id' => $this->um('PZ'), 'cantidad_contenida' => 12])
            ->assertSessionHasNoErrors();

        $caja = Articulo::first();
        $this->assertSame(1, Articulo::count());
        $this->assertSame($this->um('PZ'), $caja->contiene_unidad_id);
        $this->assertEquals(12, $caja->cantidad_contenida);
        $this->assertNull($caja->contiene_articulo_id);
        $this->assertSame('12 piezas', $caja->contenidoTexto());
        $this->assertSame('12 Piezas', $caja->contenidoLista());

        // Se ve en la tabla del producto y en la tienda, y no ofrece desempacar.
        $this->get("/panel/productos/{$this->p->id}/edit")->assertOk()->assertSee('12 Piezas');
        $this->p->update(['visible_tienda' => true]);
        $this->get('/')->assertSee('Contiene 12 piezas');
        $this->postJson('/panel/inventario/buscar', ['codigo' => $caja->codigo_barras])->assertOk()->assertJsonPath('articulo.contiene', null);

        // Sin la unidad no se acepta la cantidad suelta; y se puede quitar lo que contiene.
        $this->post($this->url(), ['unidad_medida_id' => $this->um('PZ'), 'precio' => 10, 'cantidad_contenida' => 3])->assertSessionHasErrors('contiene_unidad_id');
        $this->put("/panel/articulos/{$caja->id}", ['unidad_medida_id' => $this->um('CJ'), 'codigo_barras' => $caja->codigo_barras, 'precio' => 120, 'activo' => 1])->assertSessionHasNoErrors();
        $caja->refresh();
        $this->assertNull($caja->contiene_unidad_id);
        $this->assertNull($caja->cantidad_contenida);
    }

    public function test_tras_agregar_un_articulo_regresa_al_formulario_limpio_y_ofrece_seguir_con_otro_producto(): void
    {
        $cat = \App\Models\Categoria::create(['nombre' => 'Dulce', 'slug' => 'dulce']);
        $this->p->update(['categoria_id' => $cat->id]);

        $r = $this->from("/panel/productos/{$this->p->id}/edit")->post($this->url(), ['unidad_medida_id' => $this->um('PZ'), 'precio' => 5]);
        $r->assertSessionHasNoErrors();
        $this->assertStringEndsWith('#agregar-articulo', $r->headers->get('Location'));     // vuelve justo al formulario de agregar

        // El formulario sale limpio y hay un enlace para registrar otro producto conservando la categoría.
        $html = $this->get("/panel/productos/{$this->p->id}/edit")->assertOk()->getContent();
        $this->assertStringContainsString('id="agregar-articulo"', $html);
        $this->assertStringContainsString('Listo, registrar otro producto', $html);
        $this->assertStringContainsString('categoria_id='.$cat->id, $html);

        // El producto nuevo arranca con la categoría del anterior.
        $this->get(route('panel.productos.create', ['categoria_id' => $cat->id]))->assertOk();
    }

    public function test_el_formulario_ofrece_todas_las_unidades_y_marca_las_ya_agregadas(): void
    {
        $this->post($this->url(), ['unidad_medida_id' => $this->um('PZ'), 'precio' => 5]);
        $html = $this->get("/panel/productos/{$this->p->id}/edit")->assertOk()->getContent();

        $this->assertStringContainsString('Nueva unidad de medida', $html);
        $this->assertStringContainsString('(ya está agregada)', $html);          // la pieza ya está en este producto
        $this->assertStringContainsString('Se puede desempacar', $html);          // el desempaque es opcional (casilla)
        $this->assertStringContainsString('Contiene (cuántas trae dentro)', $html);
        $this->assertStringContainsString('Escanea o déjalo vacío', $html);
    }
}
