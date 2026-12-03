<?php

namespace Tests\Feature;

use App\Models\CorteCaja;
use App\Models\MovimientoInventario;
use App\Models\Producto;
use App\Models\Rol;
use App\Models\Sucursal;
use App\Models\Usuario;
use App\Models\Venta;
use App\Support\Folios;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SucursalesTest extends TestCase
{
    use RefreshDatabase;

    public function test_hay_una_sucursal_san_pablo_y_todo_queda_etiquetado(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->assertSame(1, Sucursal::count());
        $san = Sucursal::principal();
        $this->assertSame('San Pablo', $san->nombre);
        $this->assertSame('SPB', $san->codigo);

        $admin = Usuario::where('usuario', 'admin')->first();
        $this->assertSame($san->id, $admin->sucursal_id);

        $art = Producto::create(['nombre' => 'Chicle'])->articulos()->create(['unidad_medida_id' => 1, 'codigo_barras' => 'C1', 'precio' => 10, 'stock' => 20]);
        $this->actingAs($admin);
        $this->post('/panel/caja/abrir', ['fondo_inicial' => 0]);
        $this->postJson('/panel/ventas', ['renglones' => [['articulo_id' => $art->id, 'cantidad' => 2]], 'metodo_pago' => 'tarjeta'])
            ->assertOk()->assertJsonPath('folio', 'SPB-V000001');

        $venta = Venta::first();
        $corte = CorteCaja::first();
        $this->assertSame($san->id, $venta->sucursal_id);
        $this->assertSame($san->id, $corte->sucursal_id);
        $this->assertSame($san->id, MovimientoInventario::first()->sucursal_id);
        // Identidad global para sincronizar.
        $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $venta->uuid);
        $this->assertNotNull($venta->detalles()->first()->uuid);
    }

    public function test_folios_por_sucursal_no_se_cruzan(): void
    {
        $this->seed(DatabaseSeeder::class);
        $otra = Sucursal::create(['nombre' => 'Centro', 'codigo' => 'CEN']);
        $san = Sucursal::principal();

        $this->assertSame('SPB-V000001', Folios::generar('V', $san->id));
        $this->assertSame('SPB-V000002', Folios::generar('V', $san->id));
        $this->assertSame('CEN-V000001', Folios::generar('V', $otra->id));   // contador propio
        $this->assertSame('SPB-P000001', Folios::generar('P', $san->id));    // por tipo
        $this->assertSame('CEN-V000002', Folios::generar('V', $otra->id));
    }

    public function test_cada_sucursal_tiene_su_propia_caja_abierta(): void
    {
        $this->seed(DatabaseSeeder::class);
        $otra = Sucursal::create(['nombre' => 'Centro', 'codigo' => 'CEN']);
        $a = Usuario::create(['rol_id' => Rol::EMPLEADO, 'nombre' => 'Ana', 'usuario' => 'ana', 'password' => 'Secreto1234']);
        $b = Usuario::create(['rol_id' => Rol::EMPLEADO, 'nombre' => 'Beto', 'usuario' => 'beto', 'password' => 'Secreto1234', 'sucursal_id' => $otra->id]);
        $this->assertSame(Sucursal::principal()->id, $a->sucursal_id);

        $this->actingAs($a)->post('/panel/caja/abrir', ['fondo_inicial' => 100])->assertRedirect('/panel/venta');
        // En la otra sucursal se puede abrir su propia caja sin chocar con la primera.
        $this->actingAs($b)->post('/panel/caja/abrir', ['fondo_inicial' => 50])->assertRedirect('/panel/venta');
        $this->assertSame(2, CorteCaja::where('estado', 'abierto')->count());
        $this->assertNotSame(CorteCaja::first()->sucursal_id, CorteCaja::latest('id')->first()->sucursal_id);
    }
}
