<?php

namespace Tests\Feature;

use App\Models\Articulo;
use App\Models\Producto;
use App\Models\Rol;
use App\Models\UnidadMedida;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmpaqueYSoloEnLineaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\DatabaseSeeder::class);
    }

    private function admin(): Usuario
    {
        return Usuario::firstOrCreate(['usuario' => 'dueno'], ['rol_id' => Rol::DUENO, 'nombre' => 'D', 'password' => 'Secreto1234']);
    }

    /** Un producto nuevo con: bolsa de 30 piezas, bolsita de 5 piezas y (opcional) pieza suelta. */
    private function bombones(bool $conPieza = true): array
    {
        $um = fn (string $n) => UnidadMedida::firstOrCreate(['nombre' => $n], ['abreviatura' => mb_substr($n, 0, 8)])->id;
        $pieza = $um('Pieza');
        $producto = Producto::create(['nombre' => 'Bombón de prueba', 'visible_tienda' => true]);
        $crear = fn (string $codigo, int $unidad, ?float $trae, float $stock, float $costo = 0) => Articulo::create([
            'producto_id' => $producto->id, 'unidad_medida_id' => $unidad, 'codigo_barras' => $codigo, 'precio' => 10,
            'costo' => $costo, 'stock' => $stock, 'stock_minimo' => 0, 'activo' => true,
            'cantidad_contenida' => $trae, 'contiene_unidad_id' => $trae ? $pieza : null,
        ]);

        return [
            $crear('BOLSA30', $um('Bolsa'), 30, 4, 60),
            $crear('BOLSITA5', $um('Bolsita'), 5, 0),
            $conPieza ? $crear('SUELTA1', $pieza, null, 0) : null,
        ];
    }

    private function empaquetar(string $codigo, float $cantidad, Articulo $destino)
    {
        return $this->actingAs($this->admin())->postJson(route('panel.inventario.aplicar'), [
            'metodo' => 'escaneo', 'codigo' => $codigo, 'accion' => 'empaquetar', 'cantidad' => $cantidad, 'destino_id' => $destino->id,
        ]);
    }

    public function test_una_bolsa_de_30_se_empaqueta_en_6_bolsitas_de_5(): void
    {
        [$bolsa, $bolsita] = $this->bombones();

        $this->actingAs($this->admin())->getJson(route('panel.inventario.buscar', ['q' => 'BOLSA30']))
            ->assertOk()->assertJsonPath('resultados.0.empaquetables.0.id', $bolsita->id);
        $this->empaquetar('BOLSA30', 1, $bolsita)->assertOk();

        $this->assertEquals(3, $bolsa->fresh()->stock);
        $this->assertEquals(6, $bolsita->fresh()->stock);
        $this->assertEquals(10, $bolsita->fresh()->costo);
        $this->assertDatabaseHas('movimientos_inventario', ['articulo_id' => $bolsa->id, 'tipo' => 'empaque_salida', 'cantidad' => -1]);
        $this->assertDatabaseHas('movimientos_inventario', ['articulo_id' => $bolsita->id, 'tipo' => 'empaque_entrada', 'cantidad' => 6]);
    }

    public function test_lo_que_sobra_de_una_bolsa_abierta_pasa_a_piezas(): void
    {
        [$bolsa, $bolsita, $pieza] = $this->bombones();
        $bolsita->update(['cantidad_contenida' => 8]);

        $this->empaquetar('BOLSA30', 1, $bolsita)->assertOk();

        $this->assertEquals(3, $bolsita->fresh()->stock);
        $this->assertEquals(6, $pieza->fresh()->stock);
        $this->assertEquals(3, $bolsa->fresh()->stock);
    }

    public function test_sin_vender_por_pieza_lo_que_sobra_se_queda_en_la_bolsa(): void
    {
        [$bolsa, $bolsita] = $this->bombones(conPieza: false);
        $bolsita->update(['cantidad_contenida' => 8]);

        $this->empaquetar('BOLSA30', 1, $bolsita)->assertOk();

        // Se usan 24 de 30: sale 0.8 de bolsa y quedan 3.2.
        $this->assertEquals(3.2, (float) $bolsa->fresh()->stock);
        $this->assertEquals(3, $bolsita->fresh()->stock);
    }

    public function test_el_redondeo_de_la_fraccion_no_hace_perder_un_paquete(): void
    {
        [$bolsa, $bolsita] = $this->bombones(conPieza: false);
        $bolsita->update(['cantidad_contenida' => 10]);
        $bolsa->update(['stock' => 0.333]);

        $this->empaquetar('BOLSA30', 0.333, $bolsita)->assertOk();

        $this->assertEquals(1, $bolsita->fresh()->stock);
        $this->assertEquals(0, (float) $bolsa->fresh()->stock);
    }

    public function test_desde_piezas_sueltas_solo_se_usan_las_que_entran(): void
    {
        [, $bolsita, $pieza] = $this->bombones();
        $pieza->update(['stock' => 13]);

        $this->empaquetar('SUELTA1', 13, $bolsita)->assertOk();

        $this->assertEquals(2, $bolsita->fresh()->stock);
        $this->assertEquals(3, $pieza->fresh()->stock);
    }

    public function test_un_articulo_solo_en_linea_no_se_vende_en_mostrador(): void
    {
        [$bolsa] = $this->bombones();
        $admin = $this->admin();
        $this->assertTrue($admin->tieneNivel(Rol::DUENO));
        $bolsa->update(['solo_en_linea' => true]);

        $this->actingAs($admin)->getJson(route('panel.venta.buscar', ['q' => 'BOLSA30']))
            ->assertOk()->assertJsonCount(0, 'resultados')->assertJsonPath('aviso', 'Bombón de prueba solo se vende en línea.');
        $porNombre = $this->getJson(route('panel.venta.buscar', ['q' => 'Bombón de prueba']))->json('resultados');
        $this->assertNotContains($bolsa->id, array_column($porNombre, 'id'));

        $this->postJson(route('panel.ventas.store'), [
            'renglones' => [['articulo_id' => $bolsa->id, 'cantidad' => 1]], 'metodo_pago' => 'tarjeta',
        ])->assertStatus(422);
        $this->assertEquals(4, $bolsa->fresh()->stock);
    }
}
