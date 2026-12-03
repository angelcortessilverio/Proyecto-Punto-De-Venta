<?php

namespace Tests\Feature;

use App\Models\ConfiguracionSitio;
use App\Models\Rol;
use App\Models\Usuario;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NombreNegocioTest extends TestCase
{
    use RefreshDatabase;

    public function test_el_panel_dice_el_oferton_y_el_nombre_se_puede_cambiar(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->actingAs(Usuario::create(['rol_id' => Rol::ADMINISTRADOR, 'nombre' => 'Admin', 'usuario' => 'admin2', 'password' => 'Secreto1234']));

        $this->get('/panel')->assertOk()->assertSee('El Ofertón')->assertDontSee('Laravel');
        $this->get('/panel/login')->assertDontSee('Laravel');

        ConfiguracionSitio::updateOrCreate(['clave' => 'nombre_tienda'], ['valor' => 'Dulces La Esquina', 'tipo' => 'texto']);
        $this->get('/panel')->assertSee('Dulces La Esquina')->assertDontSee('Laravel');
        $this->get('/panel/sitio')->assertOk()->assertSee('Nombre del negocio');
    }
}
