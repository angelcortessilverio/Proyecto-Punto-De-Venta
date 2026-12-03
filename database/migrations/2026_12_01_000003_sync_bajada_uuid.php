<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/** UUID para lo que viaja en las dos direcciones (clientes, pedidos, chat) y los modelos de pedido especial. */
return new class extends Migration
{
    private array $tablas = ['clientes', 'modelos_especiales', 'pedido_estados', 'conversaciones', 'mensajes'];

    public function up(): void
    {
        foreach ($this->tablas as $tabla) {
            Schema::table($tabla, fn (Blueprint $t) => $t->uuid('uuid')->nullable()->unique());
            DB::table($tabla)->whereNull('uuid')->pluck('id')->each(
                fn ($id) => DB::table($tabla)->where('id', $id)->update(['uuid' => (string) Str::uuid()])
            );
        }
    }

    public function down(): void
    {
        foreach ($this->tablas as $tabla) {
            Schema::table($tabla, fn (Blueprint $t) => $t->dropColumn('uuid'));
        }
    }
};
