<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** El nombre por defecto del negocio pasa de "Dulcería" a "El Ofertón" (solo si nadie lo había cambiado). */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('configuracion_sitio')->where('clave', 'nombre_tienda')->whereIn('valor', ['Dulcería', 'Dulceria'])
            ->update(['valor' => 'El Ofertón', 'modificado_en' => now()]);
    }

    public function down(): void {}
};
