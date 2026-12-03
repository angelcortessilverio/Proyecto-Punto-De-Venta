<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/** Identidad global (UUID) para el catálogo y usuarios, estado de sincronización y aviso de existencias en pedidos. */
return new class extends Migration
{
    private array $tablas = ['categorias', 'marcas', 'productos', 'articulos', 'precios_mayoreo', 'promociones', 'usuarios'];

    public function up(): void
    {
        foreach ($this->tablas as $tabla) {
            Schema::table($tabla, fn (Blueprint $t) => $t->uuid('uuid')->nullable()->unique());
            DB::table($tabla)->whereNull('uuid')->pluck('id')->each(
                fn ($id) => DB::table($tabla)->where('id', $id)->update(['uuid' => (string) Str::uuid()])
            );
        }

        Schema::create('sync_estado', function (Blueprint $t) {
            $t->string('clave', 80)->primary();
            $t->text('valor')->nullable();
            $t->timestamp('actualizado_en')->nullable();
        });

        Schema::table('pedidos', fn (Blueprint $t) => $t->text('aviso_existencias')->nullable());
    }

    public function down(): void
    {
        Schema::table('pedidos', fn (Blueprint $t) => $t->dropColumn('aviso_existencias'));
        Schema::dropIfExists('sync_estado');
        foreach ($this->tablas as $tabla) {
            Schema::table($tabla, fn (Blueprint $t) => $t->dropColumn('uuid'));
        }
    }
};
