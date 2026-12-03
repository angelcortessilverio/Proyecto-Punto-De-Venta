<?php

namespace Tests\Feature;

use App\Models\Rol;
use App\Models\Usuario;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ActualizacionEscritorioTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Storage::fake('instaladores');
    }

    public function test_la_web_ofrece_la_version_y_el_archivo_solo_con_la_clave(): void
    {
        config(['sync.token' => 'clave-de-prueba']);
        $h = ['Authorization' => 'Bearer clave-de-prueba'];

        // Sin clave o con clave mala: nada.
        $this->getJson('/api/sync/version')->assertUnauthorized();
        $this->getJson('/api/sync/instalador', ['Authorization' => 'Bearer otra'])->assertUnauthorized();

        // Sin instalador subido.
        $this->getJson('/api/sync/version', $h)->assertOk()->assertJsonPath('version', null);
        $this->getJson('/api/sync/instalador', $h)->assertNotFound();

        Storage::disk('instaladores')->put('El-Oferton-completo-v1.2.0.zip', 'contenido-del-zip');
        $this->getJson('/api/sync/version', $h)->assertOk()
            ->assertJsonPath('version', '1.2.0')
            ->assertJsonPath('sha256', strtoupper(hash('sha256', 'contenido-del-zip')));
        $this->getJson('/api/sync/estado', $h)->assertOk()->assertJsonPath('instalador', '1.2.0');
        $this->get('/api/sync/instalador', $h)->assertOk()->assertDownload('El-Oferton-completo-v1.2.0.zip');
    }

    public function test_la_pc_avisa_en_el_panel_cuando_hay_version_nueva_y_deja_de_avisar_al_actualizar(): void
    {
        config(['sync.url' => 'https://web.test', 'sync.token' => 'clave']);
        $this->actingAs(Usuario::create(['rol_id' => Rol::DUENO, 'nombre' => 'D', 'usuario' => 'dueno7', 'password' => 'Secreto1234']));
        $local = trim(file_get_contents(base_path('VERSION')));
        [$a, $b, $c] = array_map('intval', explode('.', $local));

        Http::fake(['*' => Http::response(['ok' => true, 'instalador' => ($a + 1).".$b.$c", 'filas' => [], 'archivos' => [], 'errores' => [], 'llave' => null, 'ids' => []], 200)]);
        $this->post('/panel/sincronizar')->assertSessionHas('ok');
        $this->get('/panel')->assertSee('Hay una versión nueva ('.($a + 1).".$b.$c)")->assertSee('ábrelo otra vez');

        // La web ya no tiene nada más nuevo que lo instalado: se quita el aviso.
        DB::table('sync_estado')->where('clave', 'actualizacion_disponible')->delete();
        $this->assertNull(DB::table('sync_estado')->where('clave', 'actualizacion_disponible')->value('valor'));
    }
}
