<?php

namespace Tests\Feature;

use App\Models\Articulo;
use App\Models\Categoria;
use App\Models\Cliente;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Rol;
use App\Models\Usuario;
use App\Services\Sincronizacion;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SincronizacionTest extends TestCase
{
    use RefreshDatabase;

    /** Recoge todo lo que la PC enviaría, tabla por tabla. */
    private function paquetes(): array
    {
        $sync = app(Sincronizacion::class);
        $paquetes = [];
        $idsPadre = [];
        foreach (Sincronizacion::TABLAS as $tabla => $def) {
            if (isset($def['hijo_de'])) {
                $paquetes[$tabla] = $sync->hijos($tabla, $idsPadre[$def['hijo_de'][0]] ?? []);
                continue;
            }
            [$filas, , $ids] = $sync->pagina($tabla, null);
            $paquetes[$tabla] = $filas;
            $idsPadre[$tabla] = $ids;
        }

        return $paquetes;
    }

    private function datosDePc(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = Usuario::where('usuario', 'admin')->first();
        $this->actingAs($admin);
        $padre = Categoria::create(['nombre' => 'Dulces', 'slug' => 'dulces']);
        $hija = Categoria::create(['nombre' => 'Paletas', 'slug' => 'paletas', 'padre_id' => $padre->id]);
        $p = Producto::create(['nombre' => 'Paleta Payaso', 'categoria_id' => $hija->id]);
        $pz = $p->articulos()->create(['unidad_medida_id' => 1, 'codigo_barras' => 'PZ1', 'precio' => 5, 'costo' => 3, 'stock' => 50]);
        $p->articulos()->create(['unidad_medida_id' => 2, 'codigo_barras' => 'CJ1', 'precio' => 100, 'stock' => 4, 'contiene_articulo_id' => $pz->id, 'cantidad_contenida' => 24]);
        $pz->preciosMayoreo()->create(['cantidad_minima' => 20, 'precio' => 4]);
        $this->post('/panel/caja/abrir', ['fondo_inicial' => 100]);
        $this->postJson('/panel/ventas', ['renglones' => [['articulo_id' => $pz->id, 'cantidad' => 3]], 'metodo_pago' => 'tarjeta'])->assertOk();
    }

    public function test_lo_que_sube_la_pc_se_reconstruye_igual_en_una_web_vacia(): void
    {
        $this->datosDePc();
        $paquetes = $this->paquetes();
        $conteos = collect($paquetes)->map(fn ($f) => count($f));
        $this->assertGreaterThan(0, $conteos['ventas']);
        $this->assertGreaterThan(0, $conteos['venta_detalles']);
        $this->assertGreaterThan(0, $conteos['movimientos_inventario']);

        // Las relaciones viajan por UUID, no por id numérico.
        $caja = collect($paquetes['articulos'])->firstWhere('codigo_barras', 'CJ1');
        $this->assertSame(collect($paquetes['articulos'])->firstWhere('codigo_barras', 'PZ1')['uuid'], $caja['contiene_articulo_id']);

        // "Web vacía": se vacían las tablas sincronizadas y se corrompen los ids para que no coincidan.
        Schema::disableForeignKeyConstraints();
        foreach (array_reverse(array_keys(Sincronizacion::TABLAS)) as $t) {
            DB::table($t)->delete();
        }
        Schema::enableForeignKeyConstraints();
        DB::table('categorias')->insert(['nombre' => 'Relleno', 'slug' => 'relleno', 'uuid' => 'relleno-uuid']); // desplaza ids

        $sync = app(Sincronizacion::class);
        foreach ($paquetes as $tabla => $filas) {
            $r = $sync->importar($tabla, $filas);
            $this->assertSame([], $r['errores'], "$tabla: ".json_encode($r['errores']));
            $this->assertSame(count($filas), $r['nuevos']);
        }

        $this->assertSame($conteos['ventas'], DB::table('ventas')->count());
        $detalle = DB::table('venta_detalles')->first();
        $venta = DB::table('ventas')->where('id', $detalle->venta_id)->first();
        $this->assertSame('SPB-V000001', $venta->folio);
        $this->assertSame('PZ1', DB::table('articulos')->where('id', $detalle->articulo_id)->value('codigo_barras'));
        $this->assertNotNull(DB::table('ventas')->where('id', $venta->id)->value('corte_id'));
        $cajaBd = DB::table('articulos')->where('codigo_barras', 'CJ1')->first();
        $this->assertSame('PZ1', DB::table('articulos')->where('id', $cajaBd->contiene_articulo_id)->value('codigo_barras'));
        $hija = DB::table('categorias')->where('nombre', 'Paletas')->first();
        $this->assertSame('Dulces', DB::table('categorias')->where('id', $hija->padre_id)->value('nombre'));
        $this->assertSame('Paleta Payaso', DB::table('productos')->where('categoria_id', $hija->id)->value('nombre'));

        // Reenviar lo mismo no duplica nada.
        foreach ($paquetes as $tabla => $filas) {
            $r = $sync->importar($tabla, $filas);
            $this->assertSame(0, $r['nuevos'], $tabla);
        }
        $this->assertSame($conteos['venta_detalles'], DB::table('venta_detalles')->count());
    }

    public function test_la_pc_manda_y_stock_apartado_es_de_la_web(): void
    {
        $this->datosDePc();
        $sync = app(Sincronizacion::class);
        $filas = $sync->pagina('articulos', null)[0];
        $pz = collect($filas)->firstWhere('codigo_barras', 'PZ1');

        DB::table('articulos')->where('codigo_barras', 'PZ1')->update(['precio' => 99, 'stock' => 1, 'stock_apartado' => 7]);
        $sync->importar('articulos', [$pz]);

        $a = DB::table('articulos')->where('codigo_barras', 'PZ1')->first();
        $this->assertEquals(5, $a->precio);          // el de la PC gana
        $this->assertEquals(47, $a->stock);          // 50 - 3 vendidos en la PC
        $this->assertEquals(7, $a->stock_apartado);  // lo apartado lo lleva la web
    }

    public function test_adopta_lo_que_la_web_ya_tenia_con_el_mismo_usuario_o_codigo(): void
    {
        $this->datosDePc();
        $sync = app(Sincronizacion::class);
        $paquetes = $this->paquetes();
        // La web tenia su propio admin y su propio articulo PZ1, con otros UUID.
        DB::table('usuarios')->where('usuario', 'admin')->update(['uuid' => 'uuid-propio-de-la-web']);
        DB::table('articulos')->where('codigo_barras', 'PZ1')->update(['uuid' => 'otro-uuid']);
        $antes = [DB::table('usuarios')->count(), DB::table('articulos')->count()];

        foreach (['usuarios', 'categorias', 'productos', 'articulos'] as $t) {
            $r = $sync->importar($t, $paquetes[$t]);
            $this->assertSame([], $r['errores'], $t);
            $this->assertSame(0, $r['nuevos'], $t);
        }
        $this->assertSame($antes, [DB::table('usuarios')->count(), DB::table('articulos')->count()]);
        $this->assertSame(collect($paquetes['usuarios'])->firstWhere('usuario', 'admin')['uuid'], DB::table('usuarios')->where('usuario', 'admin')->value('uuid'));
    }

    /** Pedido hecho en la tienda (web) con un cliente: devuelve [articulo, pedido]. */
    private function pedidoEnLinea(): array
    {
        $this->seed(DatabaseSeeder::class);
        $p = Producto::create(['nombre' => 'Gomitas', 'visible_tienda' => true]);
        $a = $p->articulos()->create(['unidad_medida_id' => 1, 'codigo_barras' => 'GOM', 'precio' => 10, 'stock' => 10]);
        $this->post('/registro', ['nombre' => 'Ana', 'telefono' => '5551234', 'correo' => 'ana@ejemplo.test', 'password' => 'secreto123', 'password_confirmation' => 'secreto123']);
        $this->post('/carrito', ['articulo_id' => $a->id, 'cantidad' => 4]);
        $this->post('/carrito/confirmar');

        return [$a, Pedido::first()];
    }

    public function test_folios_de_la_web_llevan_su_propio_prefijo(): void
    {
        config(['sync.prefijo_folio' => 'WEB']);
        [, $pedido] = $this->pedidoEnLinea();
        $this->assertSame('WEB-P000001', $pedido->folio);
    }

    public function test_pedido_de_la_web_baja_a_la_pc_y_se_recalcula_el_apartado(): void
    {
        [$a, $pedido] = $this->pedidoEnLinea();
        $this->assertEquals(4, $a->fresh()->stock_apartado);
        $paquetes = $this->paquetes();
        $this->assertCount(1, $paquetes['pedidos']);
        $this->assertCount(1, $paquetes['pedido_detalles']);
        $this->assertGreaterThan(0, count($paquetes['pedido_estados']));
        $this->assertSame($paquetes['clientes'][0]['uuid'], $paquetes['pedidos'][0]['cliente_id']);

        // "PC": no tiene el pedido ni el cliente, y su apartado está en cero.
        Schema::disableForeignKeyConstraints();
        foreach (['pedido_estados', 'pedido_detalles', 'pedidos', 'conversaciones', 'clientes'] as $t) {
            DB::table($t)->delete();
        }
        Schema::enableForeignKeyConstraints();
        DB::table('articulos')->update(['stock_apartado' => 0]);

        $sync = app(Sincronizacion::class);
        foreach (['clientes', 'pedidos', 'pedido_detalles', 'pedido_estados'] as $t) {
            $r = $sync->importar($t, $paquetes[$t]);
            $this->assertSame([], $r['errores'], $t);
        }
        $this->assertSame('ana@ejemplo.test', DB::table('clientes')->value('correo'));
        $this->assertEquals(4, DB::table('articulos')->where('id', $a->id)->value('stock_apartado'));
        $this->assertSame(Pedido::PENDIENTE, DB::table('pedidos')->value('estado'));

        // El pedido cambia en la PC (cancelado) y vuelve a la web: gana el más reciente y libera el apartado.
        $fila = $paquetes['pedidos'][0];
        $fila['estado'] = Pedido::CANCELADO;
        $fila['modificado_en'] = now()->addMinute()->format('Y-m-d H:i:s');
        $sync->importar('pedidos', [$fila]);
        $this->assertSame(Pedido::CANCELADO, DB::table('pedidos')->value('estado'));
        $this->assertEquals(0, DB::table('articulos')->where('id', $a->id)->value('stock_apartado'));

        // Un cambio más viejo que el que ya está no lo pisa.
        $viejo = $fila;
        $viejo['estado'] = Pedido::PENDIENTE;
        $viejo['modificado_en'] = now()->subDay()->format('Y-m-d H:i:s');
        $r = $sync->importar('pedidos', [$viejo]);
        $this->assertSame(1, $r['omitidos']);
        $this->assertSame(Pedido::CANCELADO, DB::table('pedidos')->value('estado'));
    }

    public function test_chat_se_completa_sin_pisar_mensajes(): void
    {
        $this->seed(DatabaseSeeder::class);
        $c = Cliente::create(['nombre' => 'Ana', 'telefono' => '1', 'correo' => 'ana@ejemplo.test', 'password' => 'secreto123']);
        $this->actingAs($c, 'cliente')->postJson('/chat', ['cuerpo' => 'Hola, ¿tienen mazapán?'])->assertOk();
        $paquetes = $this->paquetes();
        $this->assertCount(1, $paquetes['mensajes']);

        $sync = app(Sincronizacion::class);
        // Alguien (la PC) ya leyó el mensaje; el reenvío viejo (sin leído, texto distinto) no lo desmarca ni cambia el texto.
        $leido = $paquetes['mensajes'][0];
        $leido['leido_en'] = '2026-12-01 10:00:00';
        $sync->importar('mensajes', [$leido]);
        $viejo = $paquetes['mensajes'][0];
        $viejo['cuerpo'] = 'texto alterado';
        $viejo['leido_en'] = null;
        $sync->importar('mensajes', [$viejo]);
        $m = DB::table('mensajes')->first();
        $this->assertSame('Hola, ¿tienen mazapán?', $m->cuerpo);
        $this->assertSame('2026-12-01 10:00:00', $m->leido_en);
        $this->assertSame(1, DB::table('mensajes')->count());
    }
    public function test_fotos_se_copian_sin_pisar_y_rechazan_rutas_peligrosas(): void
    {
        $this->seed(DatabaseSeeder::class);
        \Illuminate\Support\Facades\Storage::fake('publico');
        config(['sync.token' => 'clave-secreta-de-prueba']);
        $foto = fn () => \Illuminate\Http\UploadedFile::fake()->image('x.jpg', 20, 20);

        // Sin clave no se puede ni listar ni subir.
        $this->getJson('/api/sync/archivos')->assertUnauthorized();
        $this->post('/api/sync/archivo', ['ruta' => 'productos/abc123.jpg', 'archivo' => $foto()], ['Accept' => 'application/json'])->assertUnauthorized();

        $h = ['Authorization' => 'Bearer clave-secreta-de-prueba', 'Accept' => 'application/json'];
        $this->post('/api/sync/archivo', ['ruta' => 'productos/abc123.jpg', 'archivo' => $foto()], $h)->assertOk();
        \Illuminate\Support\Facades\Storage::disk('publico')->assertExists('productos/abc123.jpg');

        // Rutas peligrosas o no imagen: rechazadas.
        foreach (['../.env', 'productos/../../x.jpg', '/etc/passwd.jpg', 'productos/shell.php', 'productos/a b.jpg'] as $mala) {
            $this->post('/api/sync/archivo', ['ruta' => $mala, 'archivo' => $foto()], $h)->assertStatus(422);
        }
        $this->post('/api/sync/archivo', ['ruta' => 'productos/doc.jpg', 'archivo' => \Illuminate\Http\UploadedFile::fake()->create('doc.pdf', 10, 'application/pdf')], $h)->assertStatus(422);
        $this->getJson('/api/sync/archivo?ruta=../.env', $h)->assertNotFound();

        // Lo que ya existe no se pisa; se lista y se descarga.
        $antes = \Illuminate\Support\Facades\Storage::disk('publico')->size('productos/abc123.jpg');
        $this->post('/api/sync/archivo', ['ruta' => 'productos/abc123.jpg', 'archivo' => \Illuminate\Http\UploadedFile::fake()->image('y.jpg', 300, 300)], $h)->assertOk();
        $this->assertSame($antes, \Illuminate\Support\Facades\Storage::disk('publico')->size('productos/abc123.jpg'));
        $this->getJson('/api/sync/archivos', $h)->assertJsonPath('archivos', ['productos/abc123.jpg' => $antes]);
        $this->get('/api/sync/archivo?ruta=productos/abc123.jpg', $h)->assertOk();
    }
    public function test_endpoint_exige_clave_compartida(): void
    {
        $this->seed(DatabaseSeeder::class);
        $cuerpo = ['tabla' => 'marcas', 'filas' => [['uuid' => 'm-1', 'nombre' => 'Ricolino', 'slug' => 'ricolino', 'activo' => 1, 'creado_por' => null, 'modificado_por' => null]]];

        $this->postJson('/api/sync/subir', $cuerpo)->assertStatus(503);            // sin SYNC_TOKEN configurado
        config(['sync.token' => 'clave-secreta-de-prueba']);
        $this->postJson('/api/sync/subir', $cuerpo)->assertUnauthorized();
        $this->withToken('otra')->postJson('/api/sync/subir', $cuerpo)->assertUnauthorized();
        $this->withToken('clave-secreta-de-prueba')->postJson('/api/sync/subir', ['tabla' => 'bitacora', 'filas' => [[]]])->assertStatus(422);
        $this->withToken('clave-secreta-de-prueba')->postJson('/api/sync/subir', $cuerpo)->assertOk()->assertJsonPath('nuevos', 1);
        $this->assertDatabaseHas('marcas', ['uuid' => 'm-1', 'nombre' => 'Ricolino']);
    }

    public function test_aviso_de_existencias_insuficientes_en_pedido_en_linea(): void
    {
        $this->seed(DatabaseSeeder::class);
        $p = Producto::create(['nombre' => 'Gomitas', 'visible_tienda' => true]);
        $a = $p->articulos()->create(['unidad_medida_id' => 1, 'codigo_barras' => 'GOM', 'precio' => 10, 'stock' => 10]);

        $this->post('/registro', ['nombre' => 'Ana', 'telefono' => '5551234', 'correo' => 'ana@ejemplo.test', 'password' => 'secreto123', 'password_confirmation' => 'secreto123']);
        $this->post('/carrito', ['articulo_id' => $a->id, 'cantidad' => 6]);
        $this->post('/carrito/confirmar');
        $pedido = Pedido::first();
        $this->assertNull($pedido->aviso_existencias);

        // La PC reporta que ya solo quedan 2 (vendió en mostrador mientras no había internet).
        $sync = app(Sincronizacion::class);
        $fila = collect($sync->pagina('articulos', null)[0])->first();
        $fila['stock'] = 2;
        $sync->importar('articulos', [$fila]);
        $this->assertStringContainsString('Existencias insuficientes', $pedido->fresh()->aviso_existencias);
        $this->assertStringContainsString('Gomitas', $pedido->fresh()->aviso_existencias);
        $this->assertSame(Pedido::PENDIENTE, $pedido->fresh()->estado);   // no se cancela solo
        $emp = Usuario::create(['rol_id' => Rol::EMPLEADO, 'nombre' => 'Emp', 'usuario' => 'emp', 'password' => 'Secreto1234']);
        $this->actingAs($emp, 'web');
        $this->get('/panel/pedidos')->assertSee('sin existencias');
        $this->get("/panel/pedidos/{$pedido->id}")->assertSee('Existencias insuficientes');

        // Llega mercancía: el aviso desaparece.
        $fila['stock'] = 20;
        $sync->importar('articulos', [$fila]);
        $this->assertNull($pedido->fresh()->aviso_existencias);
    }
}
