<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\Rol;
use App\Models\Usuario;
use App\Support\Contrasenas;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class SeguridadLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Usuario::create(['rol_id' => Rol::EMPLEADO, 'nombre' => 'Emp', 'usuario' => 'emp', 'password' => 'Secreto1234']);
        Cliente::create(['nombre' => 'Ana', 'telefono' => '1', 'correo' => 'ana@ejemplo.test', 'password' => 'secreto123']);
    }

    public function test_cuenta_del_panel_se_bloquea_tras_5_fallos_aunque_cambie_de_ip(): void
    {
        foreach (range(1, 5) as $i) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.$i"])
                ->post('/panel/login', ['usuario' => 'emp', 'password' => 'mala']);
        }
        // Con la contraseña correcta y otra IP sigue bloqueada.
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.99'])
            ->post('/panel/login', ['usuario' => 'emp', 'password' => 'Secreto1234'])
            ->assertSessionHasErrors(['usuario' => 'Demasiados intentos fallidos. Esta cuenta está bloqueada 15 minuto(s).']);
        $this->assertGuest('web');

        // Pasado el bloqueo, entra.
        $this->travel(16)->minutes();
        $this->post('/panel/login', ['usuario' => 'emp', 'password' => 'Secreto1234'])->assertRedirect('/panel');
    }

    public function test_cuenta_de_cliente_se_bloquea_tras_5_fallos(): void
    {
        foreach (range(1, 5) as $i) {
            $this->post('/entrar', ['correo' => 'ana@ejemplo.test', 'password' => 'mala']);
        }
        $this->post('/entrar', ['correo' => 'ana@ejemplo.test', 'password' => 'secreto123'])->assertSessionHasErrors('correo');
        $this->assertGuest('cliente');
    }

    public function test_panel_cierra_sesion_por_inactividad(): void
    {
        $this->post('/panel/login', ['usuario' => 'emp', 'password' => 'Secreto1234']);
        $this->get('/panel')->assertOk();

        $this->travel(29)->minutes();
        $this->get('/panel')->assertOk();   // la actividad renueva el plazo

        $this->travel(31)->minutes();
        $this->get('/panel')->assertRedirect('/panel/login');
        $this->assertGuest('web');
    }

    public function test_contrasenas_del_personal_exigentes_y_guardadas_con_bcrypt(): void
    {
        $regla = fn ($p) => Validator::make(['p' => $p], ['p' => [Contrasenas::personal()]])->passes();
        $this->assertFalse($regla('corta1'));
        $this->assertFalse($regla('soloLetrasLargas'));
        $this->assertFalse($regla('1234567890'));
        $this->assertTrue($regla('Dulceria2026'));

        $this->assertStringStartsWith('$2y$', Usuario::first()->password);
        $this->assertStringStartsWith('$2y$', Cliente::first()->password);
    }

    public function test_inyeccion_sql_en_login_no_entra(): void
    {
        $this->post('/panel/login', ['usuario' => "' OR '1'='1", 'password' => "' OR '1'='1"])->assertSessionHasErrors('usuario');
        $this->post('/entrar', ['correo' => "a@b.test' OR 1=1 --", 'password' => 'x'])->assertSessionHasErrors('correo');
        $this->assertGuest('web');
        $this->assertGuest('cliente');
    }
}
