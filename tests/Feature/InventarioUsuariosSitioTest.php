<?php

namespace Tests\Feature;

use App\Models\Articulo;
use App\Models\Banner;
use App\Models\Bitacora;
use App\Models\ConfiguracionSitio;
use App\Models\Producto;
use App\Models\Rol;
use App\Models\Usuario;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class InventarioUsuariosSitioTest extends TestCase
{
    use RefreshDatabase;

    private Articulo $pieza;
    private Articulo $caja;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $p = Producto::create(['nombre' => 'Mazapán']);
        $this->pieza = $p->articulos()->create(['unidad_medida_id' => 1, 'codigo_barras' => 'MZ-PZ', 'precio' => 4, 'stock' => 5]);
        $this->caja = $p->articulos()->create(['unidad_medida_id' => 2, 'codigo_barras' => 'MZ-CJ', 'precio' => 90, 'stock' => 3, 'stock_apartado' => 1,
            'contiene_articulo_id' => $this->pieza->id, 'cantidad_contenida' => 30]);
    }

    private function usuario(int $rol, string $u): Usuario
    {
        return Usuario::create(['rol_id' => $rol, 'nombre' => ucfirst($u), 'usuario' => $u, 'password' => 'Secreto1234']);
    }

    public function test_desempacar_conteo_y_merma_por_escaneo(): void
    {
        $this->actingAs($this->usuario(Rol::EMPLEADO, 'emp'));
        $this->get('/panel/inventario/ajustes')->assertOk();
        $this->getJson('/panel/inventario/articulo?q=MZ-CJ')->assertOk()->assertJsonPath('resultados.0.contiene', '30 Piezas');

        // Desempacar 2 cajas → +60 piezas. No se pueden abrir las apartadas (3 físicas, 1 apartada).
        $this->postJson('/panel/inventario/ajustes', ['metodo' => 'escaneo', 'codigo' => 'MZ-CJ', 'accion' => 'desempacar', 'cantidad' => 3])->assertStatus(422);
        $this->postJson('/panel/inventario/ajustes', ['metodo' => 'escaneo', 'codigo' => 'MZ-CJ', 'accion' => 'desempacar', 'cantidad' => 2])->assertOk();
        $this->assertEquals(1, $this->caja->fresh()->stock);
        $this->assertEquals(65, $this->pieza->fresh()->stock);

        // Conteo físico: había 65, se cuentan 60 → ajuste -5. No puede quedar menos de lo apartado.
        $this->postJson('/panel/inventario/ajustes', ['metodo' => 'escaneo', 'codigo' => 'MZ-PZ', 'accion' => 'conteo', 'cantidad' => 60, 'nota' => 'Inventario mensual'])->assertOk();
        $this->assertEquals(60, $this->pieza->fresh()->stock);
        $this->postJson('/panel/inventario/ajustes', ['metodo' => 'escaneo', 'codigo' => 'MZ-CJ', 'accion' => 'conteo', 'cantidad' => 0])->assertStatus(422);

        $this->postJson('/panel/inventario/ajustes', ['metodo' => 'escaneo', 'codigo' => 'MZ-PZ', 'accion' => 'merma', 'cantidad' => 2, 'nota' => 'Caducados'])->assertOk();
        $this->assertEquals(58, $this->pieza->fresh()->stock);

        $this->assertDatabaseHas('movimientos_inventario', ['articulo_id' => $this->pieza->id, 'tipo' => 'desempaque_entrada', 'cantidad' => 60]);
        $this->assertDatabaseHas('movimientos_inventario', ['articulo_id' => $this->pieza->id, 'tipo' => 'ajuste', 'cantidad' => -5, 'metodo' => 'escaneo']);

        // El empleado no puede hacerlo manual ni buscar por nombre, ni ver movimientos.
        $this->postJson('/panel/inventario/ajustes', ['metodo' => 'manual', 'articulo_id' => $this->pieza->id, 'accion' => 'merma', 'cantidad' => 1])->assertStatus(422);
        $this->getJson('/panel/inventario/articulo?q=Mazap')->assertNotFound();
        $this->get('/panel/inventario/movimientos')->assertForbidden();
    }

    public function test_dueno_ajusta_manual_y_ve_movimientos(): void
    {
        $this->actingAs($this->usuario(Rol::DUENO, 'dueno'));
        $this->getJson('/panel/inventario/articulo?q=Mazap')->assertOk()->assertJsonPath('metodo', 'manual')->assertJsonCount(2, 'resultados');
        $this->postJson('/panel/inventario/ajustes', ['metodo' => 'manual', 'articulo_id' => $this->pieza->id, 'accion' => 'conteo', 'cantidad' => 12])->assertOk();
        $this->assertDatabaseHas('movimientos_inventario', ['articulo_id' => $this->pieza->id, 'metodo' => 'manual', 'cantidad' => 7]);
        $this->get('/panel/inventario/movimientos?articulo='.$this->pieza->id)->assertOk()->assertSee('Mazapán')->assertSee('Manual');
    }

    public function test_usuarios_reglas_de_roles(): void
    {
        $dueno = $this->usuario(Rol::DUENO, 'dueno');
        $admin = Usuario::where('usuario', 'admin')->first();
        $this->actingAs($dueno);

        $this->post('/panel/usuarios', ['nombre' => 'Luis', 'usuario' => 'luis', 'rol_id' => Rol::EMPLEADO, 'activo' => 1,
            'password' => 'corta', 'password_confirmation' => 'corta'])->assertSessionHasErrors('password');
        $this->post('/panel/usuarios', ['nombre' => 'Luis', 'usuario' => 'luis', 'rol_id' => Rol::ADMINISTRADOR, 'activo' => 1,
            'password' => 'Dulces2026x', 'password_confirmation' => 'Dulces2026x'])->assertSessionHasErrors('rol_id');
        $this->post('/panel/usuarios', ['nombre' => 'Luis', 'usuario' => 'luis', 'rol_id' => Rol::EMPLEADO, 'activo' => 1,
            'password' => 'Dulces2026x', 'password_confirmation' => 'Dulces2026x'])->assertRedirect('/panel/usuarios');

        $luis = Usuario::where('usuario', 'luis')->first();
        $this->assertStringStartsWith('$2y$', $luis->password);
        $this->assertFalse(Bitacora::where('tabla', 'usuarios')->where('registro_id', $luis->id)->get()
            ->contains(fn ($b) => isset($b->valores_despues['password'])), 'La contraseña no debe quedar en bitácora');

        $this->get("/panel/usuarios/{$admin->id}/edit")->assertForbidden();

        // Desactivar a Luis sin cambiar su contraseña.
        $this->put("/panel/usuarios/{$luis->id}", ['nombre' => 'Luis', 'usuario' => 'luis', 'rol_id' => Rol::EMPLEADO, 'activo' => 0])->assertRedirect();
        $this->assertFalse($luis->fresh()->activo);
        $this->post('/panel/logout');
        $this->post('/panel/login', ['usuario' => 'luis', 'password' => 'Dulces2026x'])->assertSessionHasErrors('usuario');

        // Nadie se desactiva a sí mismo.
        $this->actingAs($dueno)->put("/panel/usuarios/{$dueno->id}", ['nombre' => 'D', 'usuario' => 'dueno', 'rol_id' => Rol::EMPLEADO, 'activo' => 0]);
        $this->assertTrue($dueno->fresh()->activo);
        $this->assertSame(Rol::DUENO, $dueno->fresh()->rol_id);

        $this->get('/panel/sitio')->assertForbidden();
    }

    public function test_admin_personaliza_tienda_y_ve_bitacora(): void
    {
        Storage::fake('publico');
        $this->actingAs(Usuario::where('usuario', 'admin')->first());

        $this->put('/panel/sitio', ['nombre_tienda' => 'Dulces Lupita', 'telefono' => '555', 'direccion' => 'Centro', 'horario' => '9 a 8',
            'color_primario' => '#123456', 'color_secundario' => '#abcdef', 'logo' => UploadedFile::fake()->image('logo.png')])->assertSessionHas('ok');
        $this->put('/panel/sitio', ['nombre_tienda' => 'X', 'color_primario' => 'rojo', 'color_secundario' => '#abcdef'])->assertSessionHasErrors('color_primario');

        $this->assertSame('Dulces Lupita', ConfiguracionSitio::valor('nombre_tienda'));
        Storage::disk('publico')->assertExists(ConfiguracionSitio::valor('logo'));

        $prod = Producto::create(['nombre' => 'Paleta Banner', 'visible_tienda' => true]);
        $prod->articulos()->create(['unidad_medida_id' => 1, 'codigo_barras' => 'BAN1', 'precio' => 3, 'stock' => 4]);
        $this->post('/panel/sitio/banners', ['imagen' => UploadedFile::fake()->image('b.jpg', 1500, 500), 'titulo' => 'Navidad', 'producto_id' => $prod->id])->assertSessionHas('ok');
        $this->assertSame($prod->id, Banner::first()->producto_id);
        $this->assertSame(1, Banner::count());

        $this->get('/')->assertSee('Dulces Lupita')->assertSee('#123456', false)->assertSee('Navidad')->assertSee('Pedir Paleta Banner')->assertSee('Disponibles: 4');
        $this->get('/panel/bitacora?tabla=configuracion_sitio')->assertOk()->assertSee('Dulces Lupita');
    }
}
