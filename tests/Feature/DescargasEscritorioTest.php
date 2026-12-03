<?php

namespace Tests\Feature;

use App\Models\Rol;
use App\Models\Usuario;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class DescargasEscritorioTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Storage::fake('instaladores');
    }

    private function usuario(int $rol, string $u): Usuario
    {
        return Usuario::create(['rol_id' => $rol, 'nombre' => $u, 'usuario' => $u, 'password' => 'Secreto1234']);
    }

    private function zip(string $nombre, bool $conLanzador = true, string $entrada = 'escritorio/El-Oferton.bat'): UploadedFile
    {
        $ruta = tempnam(sys_get_temp_dir(), 'zip');
        $z = new ZipArchive;
        $z->open($ruta, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $z->addFromString($conLanzador ? $entrada : 'otra-cosa.txt', 'contenido');
        $z->close();

        return new UploadedFile($ruta, $nombre, 'application/zip', null, true);
    }

    public function test_solo_con_sesion_y_nivel_dueno_o_administrador(): void
    {
        $this->get('/panel/descargas')->assertRedirect('/panel/login');
        $this->get('/panel/descargas/escritorio')->assertRedirect('/panel/login');

        $this->actingAs($this->usuario(Rol::EMPLEADO, 'emp'));
        $this->get('/panel/descargas')->assertForbidden();
        $this->get('/panel/descargas/escritorio')->assertForbidden();
    }

    public function test_subir_descargar_y_reemplazar(): void
    {
        $admin = $this->usuario(Rol::ADMINISTRADOR, 'adm');
        $this->actingAs($admin);

        $this->get('/panel/descargas')->assertOk()->assertSee('Todavía no hay un instalador')->assertSee('Subir una versión nueva');
        $this->get('/panel/descargas/escritorio')->assertNotFound();

        // Nombre equivocado y zip sin el lanzador: se rechazan.
        $this->post('/panel/descargas/escritorio', ['instalador' => $this->zip('cualquier-cosa.zip')])->assertSessionHas('error');
        $this->post('/panel/descargas/escritorio', ['instalador' => $this->zip('El-Oferton-completo-v1.0.0.zip', false)])->assertSessionHas('error');
        $this->assertSame([], Storage::disk('instaladores')->files());

        $this->post('/panel/descargas/escritorio', ['instalador' => $this->zip('El-Oferton-completo-v1.0.0.zip')])->assertSessionHas('ok');
        $this->get('/panel/descargas')->assertSee('El-Oferton-completo-v1.0.0.zip')->assertSee('Descargar instalador');
        $this->get('/panel/descargas/escritorio')->assertOk()->assertDownload('El-Oferton-completo-v1.0.0.zip');

        // Una versión nueva reemplaza a la anterior.
        $this->post('/panel/descargas/escritorio', ['instalador' => $this->zip('El-Oferton-completo-v1.1.0.zip')])->assertSessionHas('ok');
        $this->assertSame(['El-Oferton-completo-v1.1.0.zip'], Storage::disk('instaladores')->files());

        // La app de escritorio en línea (ligera) usa otro nombre y también se acepta; reemplaza a la anterior.
        $this->post('/panel/descargas/escritorio', ['instalador' => $this->zip('El-Oferton-escritorio-v2.0.0.zip')])->assertSessionHas('ok');
        $this->assertSame(['El-Oferton-escritorio-v2.0.0.zip'], Storage::disk('instaladores')->files());
        $this->get('/panel/descargas')->assertSee('Versión 2.0.0');
    }

    public function test_acepta_zips_con_rutas_de_windows_con_diagonal_invertida(): void
    {
        // Los paquetes viejos generados con PowerShell 5.1 guardan "escritorio\El-Oferton.bat".
        $this->actingAs($this->usuario(Rol::ADMINISTRADOR, 'adm2'));
        $this->post('/panel/descargas/escritorio', ['instalador' => $this->zip('El-Oferton-completo-v1.0.0.zip', true, 'escritorio\El-Oferton.bat')])->assertSessionHas('ok');
        $this->assertSame(['El-Oferton-completo-v1.0.0.zip'], Storage::disk('instaladores')->files());
    }

    public function test_el_dueno_descarga_pero_no_sube(): void
    {
        Storage::disk('instaladores')->put('El-Oferton-completo-v1.0.0.zip', 'x');
        $this->actingAs($this->usuario(Rol::DUENO, 'duena'));

        $this->get('/panel/descargas')->assertOk()->assertSee('Descargar instalador')->assertDontSee('Subir una versión nueva');
        $this->get('/panel/descargas/escritorio')->assertOk();
        $this->post('/panel/descargas/escritorio', ['instalador' => $this->zip('El-Oferton-completo-v9.9.9.zip')])->assertForbidden();
    }
}
