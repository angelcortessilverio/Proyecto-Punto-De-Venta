<?php

namespace Tests\Feature;

use App\Models\Categoria;
use App\Models\Rol;
use App\Models\Usuario;
use App\Services\Caja;
use App\Services\VigilanteSincronizacion;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class VigilanteSincronizacionTest extends TestCase
{
    use RefreshDatabase;

    private VigilanteSincronizacion $v;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        config(['sync.url' => 'https://web.test', 'sync.token' => 'clave', 'sync.cada_minutos' => 2]);
        $this->v = app(VigilanteSincronizacion::class);
        DB::table('sync_estado')->delete();
        VigilanteSincronizacion::reiniciar();
        VigilanteSincronizacion::$sincronizando = false;
        $this->travelTo(now()->startOfMinute());
    }

    private function respuestaBuena(): void
    {
        Http::fake(['*' => Http::response(['ok' => true, 'filas' => [], 'archivos' => [], 'errores' => [], 'llave' => null, 'ids' => []], 200)]);
    }

    private function estado(string $clave): ?string
    {
        return DB::table('sync_estado')->where('clave', $clave)->value('valor');
    }

    public function test_solo_las_escrituras_en_tablas_sincronizadas_marcan_pendiente(): void
    {
        DB::table('bitacora')->count();                                   // lectura: nada
        DB::table('cache')->insert(['key' => 'k', 'value' => 'v', 'expiration' => 9999999999]);   // tabla que no se sincroniza
        $this->assertFalse(VigilanteSincronizacion::hayPendientes());

        Categoria::create(['nombre' => 'Dulces', 'slug' => 'dulces']);    // tabla sincronizada
        $this->assertTrue(VigilanteSincronizacion::hayPendientes());
    }

    public function test_lo_que_guarda_la_propia_sincronizacion_no_cuenta_como_cambio(): void
    {
        VigilanteSincronizacion::$sincronizando = true;
        Categoria::create(['nombre' => 'Bajada de la web', 'slug' => 'bajada']);
        VigilanteSincronizacion::$sincronizando = false;
        $this->assertFalse(VigilanteSincronizacion::hayPendientes());
    }

    public function test_sin_configurar_no_hace_nada(): void
    {
        config(['sync.url' => null, 'sync.token' => null]);
        Categoria::create(['nombre' => 'X', 'slug' => 'x']);
        $this->assertFalse(VigilanteSincronizacion::hayPendientes());
        $this->assertSame('nada', $this->v->tick());
    }

    public function test_sincroniza_unos_segundos_despues_del_cambio_y_deja_de_estar_pendiente(): void
    {
        $this->respuestaBuena();
        $this->estado('ultima_ronda');                                    // (sin ronda previa)
        DB::table('sync_estado')->insert(['clave' => 'ultima_ronda', 'valor' => (string) now()->timestamp, 'actualizado_en' => now()]);

        Categoria::create(['nombre' => 'Dulces', 'slug' => 'dulces']);
        $this->assertSame('nada', $this->v->tick());                      // acaba de cambiar: espera a que no haya más cambios

        $this->travel(4)->seconds();
        $this->assertSame('sincronizado', $this->v->tick());
        $this->assertFalse(VigilanteSincronizacion::hayPendientes());
        $this->assertSame('nada', $this->v->tick());                      // ya no hay nada que mandar
        $this->assertTrue((bool) json_decode($this->estado('sync_ultimo'), true)['ok']);
    }

    public function test_sin_internet_pausa_con_reintentos_cada_vez_mas_espaciados_y_se_reanuda(): void
    {
        DB::table('sync_estado')->insert(['clave' => 'ultima_ronda', 'valor' => (string) now()->timestamp, 'actualizado_en' => now()]);
        $internet = false;
        Http::fake(function () use (&$internet) {
            if (! $internet) {
                throw new ConnectionException('Could not resolve host');
            }

            return Http::response(['ok' => true, 'filas' => [], 'archivos' => [], 'errores' => [], 'llave' => null, 'ids' => []], 200);
        });

        Categoria::create(['nombre' => 'Dulces', 'slug' => 'dulces']);
        $this->travel(4)->seconds();
        $this->assertSame('sin_internet', $this->v->tick());
        $this->assertTrue(VigilanteSincronizacion::hayPendientes());       // el cambio sigue esperando
        $this->assertSame(10, (int) $this->estado('pausa_hasta') - now()->timestamp);

        // En pausa no vuelve a intentarlo (ni a gastar la batería/red).
        $this->travel(5)->seconds();
        $this->assertSame('nada', $this->v->tick());

        // Pasada la pausa lo reintenta; sigue sin internet: la pausa se duplica.
        $this->travel(6)->seconds();
        $this->assertSame('sin_internet', $this->v->tick());
        $this->assertSame(20, (int) $this->estado('pausa_hasta') - now()->timestamp);
        $this->assertStringContainsString('Sin conexión', json_decode($this->estado('sync_ultimo'), true)['mensaje']);

        // Vuelve internet: al terminar la pausa manda todo y limpia lo pendiente.
        $this->travel(21)->seconds();
        $internet = true;
        $this->assertSame('sincronizado', $this->v->tick());
        $this->assertFalse(VigilanteSincronizacion::hayPendientes());
        $this->assertNull($this->estado('pausa_hasta'));
        $this->assertSame('0', $this->estado('fallos'));
    }

    public function test_aunque_no_haya_cambios_revisa_la_web_cada_cierto_tiempo(): void
    {
        $this->respuestaBuena();
        $this->assertSame('sincronizado', $this->v->tick());              // primera vez: nunca había revisado
        $this->assertSame('nada', $this->v->tick());
        $this->travel(119)->seconds();
        $this->assertSame('nada', $this->v->tick());
        $this->travel(2)->seconds();                                      // ya pasaron 2 minutos
        $this->assertSame('sincronizado', $this->v->tick());
    }

    public function test_espera_mientras_hay_un_corte_de_caja_por_autorizar(): void
    {
        $this->respuestaBuena();
        $admin = Usuario::where('usuario', 'admin')->first();
        $this->actingAs($admin);
        $corte = app(Caja::class)->abrir(100);
        DB::table('solicitudes_corte')->insert(['corte_id' => $corte->id, 'solicitado_por' => $admin->id, 'efectivo_contado' => 100, 'efectivo_esperado' => 100, 'estado' => 'pendiente']);

        $this->travel(4)->seconds();
        $this->assertSame('en_corte', $this->v->tick());
        $this->assertTrue(VigilanteSincronizacion::hayPendientes());       // no se perdió nada, solo espera

        DB::table('solicitudes_corte')->update(['estado' => 'autorizada']);
        $this->assertSame('sincronizado', $this->v->tick());               // al resolverse el corte, sincroniza de inmediato
        $this->assertFalse(VigilanteSincronizacion::hayPendientes());
    }

    public function test_el_panel_avisa_que_hay_cambios_por_enviar(): void
    {
        $this->actingAs(Usuario::create(['rol_id' => Rol::DUENO, 'nombre' => 'D', 'usuario' => 'dueno9', 'password' => 'Secreto1234']));
        Categoria::create(['nombre' => 'Dulces', 'slug' => 'dulces']);
        $this->get('/panel')->assertSee('Hay cambios por enviar');
    }
}
