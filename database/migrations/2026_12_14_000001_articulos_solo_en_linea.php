<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Artículos que solo se venden en la tienda en línea (no aparecen ni se cobran en el mostrador). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('articulos', fn (Blueprint $t) => $t->boolean('solo_en_linea')->default(false));
    }

    public function down(): void
    {
        Schema::table('articulos', fn (Blueprint $t) => $t->dropColumn('solo_en_linea'));
    }
};