<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * «Contiene» pasa a ser un dato informativo (12 piezas) que no exige tener creado el artículo de esa unidad ni poder desempacar.
 * contiene_unidad_id = la unidad que contiene; contiene_articulo_id (opcional) = el artículo enlazado para desempacar.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('articulos', function (Blueprint $t) {
            $t->foreignId('contiene_unidad_id')->nullable()->constrained('unidades_medida')->nullOnDelete();
        });

        // Los que ya contenían un artículo: se anota también su unidad.
        DB::table('articulos')->whereNotNull('contiene_articulo_id')->get(['id', 'contiene_articulo_id'])->each(function ($a) {
            $unidad = DB::table('articulos')->where('id', $a->contiene_articulo_id)->value('unidad_medida_id');
            DB::table('articulos')->where('id', $a->id)->update(['contiene_unidad_id' => $unidad]);
        });
    }

    public function down(): void
    {
        Schema::table('articulos', function (Blueprint $t) {
            $t->dropConstrainedForeignId('contiene_unidad_id');
        });
    }
};