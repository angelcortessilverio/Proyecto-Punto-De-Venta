<?php

namespace Tests\Feature;

use App\Models\Articulo;
use App\Models\Producto;
use App\Models\Rol;
use App\Models\UnidadMedida;
use App\Models\Usuario;
use App\Services\Caja;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Venta a granel (¼ kg, $10 de producto) y búsqueda por nombre en la entrada de mercancía. */
class GranelYEntradaTest extends TestCase
{
    use RefreshDatabase;

    private Articulo $kilo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->actingAs(Usuario::create(['rol_id' => Rol::DUENO, 'nombre' => 'D', 'usuario' => 'dueno', 'password' => 'Secreto1234']));
        $um = fn ($n) => UnidadMedida::firstOrCreate(['nombre' => $n], ['abreviatura' => mb_substr($n, 0, 8)])->id;
        $this->kilo = Producto::create(['nombre' => 'Cacahuate japonés', 'visible_tienda' => true])->articulos()->create([
            'unidad_medida_id' => $um('Kilogramo'), 'codigo_barras' => 'CACA', 'precio' => 25, 'costo' => 15, 'stock' => 20,
            'a_granel' => true, 'cantidad_contenida' => 1000, 'contiene_unidad_id' => $um('Gramos'),
        ]);
        app(Caja::class)->abrir(0);
    }

    private function vender(array $renglon)
    {
        return $this->postJson(route('panel.ventas.store'), ['renglones' => [$renglon + ['articulo_id' => $this->kilo->id]], 'metodo_pago' => 'tarjeta']);
    }

    public function test_se_vende_un_cuarto_de_kilo(): void
    {
        $this->vender(['cantidad' => 0.25])->assertOk()->assertJsonPath('total', 6.25);
        $this->assertEquals(19.75, (float) $this->kilo->fresh()->stock);
    }

    public function test_diez_pesos_de_producto_cobran_exacto_y_descuentan_lo_que_toca(): void
    {
        $this->vender(['cantidad' => 0.4, 'monto' => 10])->assertOk()->assertJsonPath('total', 10);
        $this->assertEquals(19.6, (float) $this->kilo->fresh()->stock);
        $this->assertDatabaseHas('venta_detalles', ['articulo_id' => $this->kilo->id, 'cantidad' => 0.4, 'subtotal' => 10]);

        // $7 no da un número redondo de kilos (0.28): el cobro sigue siendo exactamente $7.
        $this->vender(['cantidad' => 0.28, 'monto' => 7])->assertOk()->assertJsonPath('total', 7);
    }

    public function test_no_se_vende_por_monto_lo_que_no_es_a_granel_ni_mas_de_lo_que_hay(): void
    {
        $this->kilo->update(['a_granel' => false]);
        $this->vender(['cantidad' => 1, 'monto' => 10])->assertStatus(422);
        $this->kilo->update(['a_granel' => true, 'stock' => 0.2]);
        $this->vender(['cantidad' => 1, 'monto' => 10])->assertStatus(422);
        $this->assertEquals(0.2, (float) $this->kilo->fresh()->stock);
    }

    public function test_la_busqueda_del_mostrador_dice_si_es_a_granel(): void
    {
        $this->getJson(route('panel.venta.buscar', ['q' => 'CACA']))
            ->assertJsonPath('resultados.0.a_granel', true)
            ->assertJsonPath('resultados.0.contenido', ['n' => 1000, 'u' => 'gramos']);
    }

    public function test_la_entrada_busca_por_nombre_y_registra_como_manual(): void
    {
        $this->postJson(route('panel.entrada.buscar'), ['codigo' => 'japon'])
            ->assertOk()->assertJsonPath('resultados.0.id', $this->kilo->id);
        $this->postJson(route('panel.entrada.buscar'), ['codigo' => 'zzzz'])->assertStatus(404);

        $this->postJson(route('panel.entrada.store'), ['articulo_id' => $this->kilo->id, 'cantidad' => 5, 'manual' => true])->assertOk();
        $this->assertDatabaseHas('movimientos_inventario', ['articulo_id' => $this->kilo->id, 'tipo' => 'entrada', 'metodo' => 'manual']);
    }

    public function test_quien_no_es_dueno_no_busca_por_nombre_en_la_entrada(): void
    {
        $cajero = Usuario::create(['rol_id' => Rol::EMPLEADO, 'nombre' => 'C', 'usuario' => 'cajero', 'password' => 'Secreto1234']);
        $this->actingAs($cajero)->postJson(route('panel.entrada.buscar'), ['codigo' => 'japon'])->assertStatus(404);
    }
}
