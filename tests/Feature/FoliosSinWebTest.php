<?php

namespace Tests\Feature;

use App\Models\Pedido;
use App\Support\Folios;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FoliosSinWebTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_sin_prefijo_configurado_el_folio_usa_el_codigo_de_la_sucursal(): void
    {
        config(['sync.prefijo_folio' => null]);
        $this->assertSame('SPB-V000001', Folios::generar('V'));
        $this->assertSame('SPB-P000001', Folios::generar('P'));
    }

    public function test_quita_el_prefijo_web_de_los_folios_existentes_y_respeta_choques(): void
    {
        $san = DB::table('sucursales')->value('id');
        $base = ['sucursal_id' => $san, 'total' => 10, 'metodo_pago' => 'efectivo', 'recibido' => 10, 'cambio' => 0, 'estado' => 'completada', 'fecha' => now(), 'creado_en' => now(), 'modificado_en' => now()];
        $corte = DB::table('cortes_caja')->insertGetId(['abierto_por' => DB::table('usuarios')->value('id'), 'fondo_inicial' => 0, 'abierto_en' => now(), 'estado' => 'abierto', 'sucursal_id' => $san, 'uuid' => 'c-1']);
        $usuario = DB::table('usuarios')->value('id');
        DB::table('ventas')->insert($base + ['folio' => 'WEB-V000001', 'corte_id' => $corte, 'usuario_id' => $usuario, 'uuid' => 'v-1']);
        DB::table('ventas')->insert($base + ['folio' => 'WEB-V000002', 'corte_id' => $corte, 'usuario_id' => $usuario, 'uuid' => 'v-2']);

        // Primero solo muestra lo que haría.
        $this->artisan('folios:quitar-web')->expectsOutputToContain('Cambiaría ventas: WEB-V000001 → SPB-V000001')->assertSuccessful();
        $this->assertSame(['WEB-V000001', 'WEB-V000002'], DB::table('ventas')->orderBy('id')->pluck('folio')->all());

        $this->artisan('folios:quitar-web', ['--aplicar' => true])->assertSuccessful();
        $this->assertSame(['SPB-V000001', 'SPB-V000002'], DB::table('ventas')->orderBy('id')->pluck('folio')->all());
        $this->artisan('folios:quitar-web')->expectsOutputToContain('No hay folios con prefijo WEB-')->assertSuccessful();

        // Si el nuevo folio ya existe, no toca nada.
        DB::table('ventas')->insert($base + ['folio' => 'WEB-V000009', 'corte_id' => $corte, 'usuario_id' => $usuario, 'uuid' => 'v-9']);
        DB::table('ventas')->insert($base + ['folio' => 'SPB-V000009', 'corte_id' => $corte, 'usuario_id' => $usuario, 'uuid' => 'v-10']);
        $this->artisan('folios:quitar-web', ['--aplicar' => true])->assertFailed();
        $this->assertNotNull(DB::table('ventas')->where('folio', 'WEB-V000009')->first());
    }
}
