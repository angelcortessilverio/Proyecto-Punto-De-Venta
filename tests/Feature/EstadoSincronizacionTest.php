<?php

namespace Tests\Feature;

use App\Models\Rol;
use App\Models\Usuario;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class EstadoSincronizacionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_sin_configurar_no_aparece_nada_en_el_panel(): void
    {
        $this->actingAs(Usuario::create(['rol_id' => Rol::DUENO, 'nombre' => 'D', 'usuario' => 'dueno1', 'password' => 'Secreto1234']));
        $this->get('/panel')->assertOk()->assertDontSee('Sincronizado con la web')->assertDontSee('Sin sincronizar');
        $this->post('/panel/sincronizar')->assertNotFound();
    }

    public function test_muestra_el_motivo_cuando_la_clave_no_coincide_y_luego_el_exito(): void
    {
        config(['sync.url' => 'https://web.test', 'sync.token' => 'clave-equivocada']);
        $this->actingAs(Usuario::create(['rol_id' => Rol::DUENO, 'nombre' => 'D', 'usuario' => 'dueno2', 'password' => 'Secreto1234']));
        $this->get('/panel')->assertSee('Aún no ha sincronizado');

        Http::fake(['*' => Http::response(['error' => 'No autorizado.'], 401)]);
        $this->post('/panel/sincronizar')->assertSessionHas('error');
        $this->get('/panel')->assertSee('Sin sincronizar')->assertSee('no coincide con la de la web');

    }

    public function test_muestra_el_exito_tras_sincronizar(): void
    {
        config(['sync.url' => 'https://web.test', 'sync.token' => 'clave']);
        $this->actingAs(Usuario::create(['rol_id' => Rol::DUENO, 'nombre' => 'D', 'usuario' => 'dueno3', 'password' => 'Secreto1234']));
        Http::fake(['*' => Http::response(['ok' => true, 'filas' => [], 'archivos' => [], 'errores' => [], 'llave' => null, 'ids' => []], 200)]);
        $this->post('/panel/sincronizar')->assertSessionHas('ok');
        $this->get('/panel')->assertSee('Sincronizado con la web')->assertSee('enviados');
    }

    public function test_un_empleado_ve_el_estado_pero_no_el_boton(): void
    {
        config(['sync.url' => 'https://web.test', 'sync.token' => 'x']);
        $this->actingAs(Usuario::create(['rol_id' => Rol::EMPLEADO, 'nombre' => 'E', 'usuario' => 'emp1', 'password' => 'Secreto1234']));
        $this->get('/panel')->assertSee('Aún no ha sincronizado')->assertDontSee('Sincronizar ahora');
        $this->post('/panel/sincronizar')->assertForbidden();
    }
}
