<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * La impresora de tickets de la tienda es de 58 mm. Si nadie había elegido un ancho de papel (la configuración
 * vivía en la base local de la PC y ahora todo está en la web), se deja en 58 mm; si ya hay uno, se respeta.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! DB::table('configuracion_sitio')->where('clave', 'ancho_ticket')->exists()) {
            DB::table('configuracion_sitio')->insert(['clave' => 'ancho_ticket', 'valor' => '58', 'tipo' => 'texto', 'creado_en' => now(), 'modificado_en' => now()]);
        }
    }

    public function down(): void {}
};
