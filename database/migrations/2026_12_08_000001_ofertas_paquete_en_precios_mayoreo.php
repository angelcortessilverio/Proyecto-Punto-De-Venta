<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ofertas "N piezas por $X" (3 por $5): se guardan junto a los precios de mayoreo.
 * es_paquete = false → "desde N piezas, cada una a $precio" (mayoreo de siempre).
 * es_paquete = true  → "cada N piezas cuestan $precio en total".
 * Un artículo puede tener las dos cosas con el mismo N, así que la llave única ahora incluye es_paquete.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('precios_mayoreo', function (Blueprint $t) {
            $t->boolean('es_paquete')->default(false);
            // Primero la nueva (la llave foránea necesita un índice que empiece por articulo_id), luego se quita la vieja.
            $t->unique(['articulo_id', 'cantidad_minima', 'es_paquete'], 'precios_mayoreo_articulo_cant_tipo_unique');
        });
        Schema::table('precios_mayoreo', fn (Blueprint $t) => $t->dropUnique(['articulo_id', 'cantidad_minima']));
    }

    public function down(): void
    {
        Schema::table('precios_mayoreo', fn (Blueprint $t) => $t->unique(['articulo_id', 'cantidad_minima']));
        Schema::table('precios_mayoreo', function (Blueprint $t) {
            $t->dropUnique('precios_mayoreo_articulo_cant_tipo_unique');
            $t->dropColumn('es_paquete');
        });
    }
};
