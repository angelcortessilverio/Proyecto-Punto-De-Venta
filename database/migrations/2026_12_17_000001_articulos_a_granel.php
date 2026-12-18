<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Artículos a granel: se venden por fracciones de la unidad (¼ kg) o por monto ($10 de producto). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('articulos', fn (Blueprint $t) => $t->boolean('a_granel')->default(false));
    }

    public function down(): void
    {
        Schema::table('articulos', fn (Blueprint $t) => $t->dropColumn('a_granel'));
    }
};