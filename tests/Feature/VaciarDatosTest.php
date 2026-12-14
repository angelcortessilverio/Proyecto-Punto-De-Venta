<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\Producto;
use App\Models\Rol;
use App\Models\Usuario;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class VaciarDatosTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->actingAs(Usuario::create(['rol_id' => Rol::DUENO, 'nombre' => 'Dueña', 'usuario' => 'duena', 'password' => 'Secreto1234']));
        $art = Producto::create(['nombre' => 'Chicle', 'visible_tienda' => true])->articulos()
            ->create(['unidad_medida_id' => 1, 'codigo_barras' => 'CHI', 'precio' => 2, 'costo' => 1, 'stock' => 50]);
        Cliente::create(['nombre' => 'Ana', 'telefono' => '1', 'correo' => 'ana@ejemplo.test', 'password' => 'secreto123']);
        $this->post('/panel/caja/abrir', ['fondo_inicial' => 0]);
        $this->postJson('/panel/ventas', ['renglones' => [['articulo_id' => $art->id, 'cantidad' => 2]], 'metodo_pago' => 'tarjeta'])->assertOk();
    }

    public function test_sin_aplicar_solo_muestra_el_plan_y_no_borra_nada(): void
    {
        $this->artisan('datos:vaciar')
            ->expectsOutputToContain('Solo simulación')
            ->expectsOutputToContain('productos')
            ->assertSuccessful();

        $this->assertSame(1, DB::table('productos')->count());
        $this->assertSame(1, DB::table('ventas')->count());
        $this->assertSame(1, DB::table('clientes')->count());
    }

    public function test_pide_confirmar_escribiendo_vaciar(): void
    {
        $this->artisan('datos:vaciar', ['--aplicar' => true])
            ->expectsQuestion('Escribe VACIAR para borrar todo esto (no se puede deshacer)', 'no')
            ->assertFailed();
        $this->assertSame(1, DB::table('ventas')->count());      // no se borró nada

        $this->artisan('datos:vaciar', ['--aplicar' => true])
            ->expectsQuestion('Escribe VACIAR para borrar todo esto (no se puede deshacer)', 'VACIAR')
            ->assertSuccessful();
        $this->assertSame(0, DB::table('ventas')->count());
    }

    public function test_vacia_los_datos_conserva_usuarios_y_recrea_lo_basico(): void
    {
        DB::table('configuracion_sitio')->where('clave', 'nombre_tienda')->update(['valor' => 'Dulces La Esquina']);
        $usuarios = DB::table('usuarios')->pluck('usuario', 'id')->all();
        $this->assertGreaterThan(0, DB::table('contadores_folio')->count());

        $this->artisan('datos:vaciar', ['--aplicar' => true, '--forzar' => true])->assertSuccessful();

        // Todo lo del negocio quedó en blanco, incluidos clientes, movimientos, bitácora y los contadores de folio.
        foreach (['productos', 'articulos', 'ventas', 'venta_detalles', 'cortes_caja', 'movimientos_inventario', 'clientes', 'pedidos', 'bitacora', 'contadores_folio', 'sync_estado'] as $t) {
            $this->assertSame(0, DB::table($t)->count(), "$t debe quedar vacía");
        }

        // Los usuarios siguen igual (con su rol y su contraseña).
        $this->assertSame($usuarios, DB::table('usuarios')->pluck('usuario', 'id')->all());
        $this->assertSame(Rol::DUENO, Usuario::where('usuario', 'duena')->value('rol_id'));

        // Lo base se conserva: roles, sucursal, unidades, temporadas y los ajustes del sitio (con lo que se hubiera personalizado).
        $this->assertSame(4, DB::table('roles')->count());
        $this->assertSame(1, DB::table('sucursales')->count());
        $this->assertGreaterThan(0, DB::table('unidades_medida')->count());
        $this->assertGreaterThan(0, DB::table('temporadas')->count());
        $this->assertSame('Dulces La Esquina', DB::table('configuracion_sitio')->where('clave', 'nombre_tienda')->value('valor'));

        // Los folios empiezan otra vez desde 1.
        $this->post('/panel/caja/abrir', ['fondo_inicial' => 0]);
        $art = Producto::create(['nombre' => 'Nuevo'])->articulos()->create(['unidad_medida_id' => 1, 'codigo_barras' => 'N1', 'precio' => 5, 'stock' => 5]);
        $this->postJson('/panel/ventas', ['renglones' => [['articulo_id' => $art->id, 'cantidad' => 1]], 'metodo_pago' => 'tarjeta'])
            ->assertOk()->assertJsonPath('folio', 'SPB-V000001');
    }
}
