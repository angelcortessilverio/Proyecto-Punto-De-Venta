<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Precio por volumen: "desde 10 piezas, $1.50 c/u".
        Schema::create('precios_mayoreo', function (Blueprint $table) {
            $table->id();
            $table->foreignId('articulo_id')->constrained('articulos')->cascadeOnDelete();
            $table->decimal('cantidad_minima', 12, 3);
            $table->decimal('precio', 10, 2);
            $table->auditoria();

            $table->unique(['articulo_id', 'cantidad_minima']);
        });

        // Costo al momento de vender, para calcular la utilidad en los reportes.
        Schema::table('venta_detalles', function (Blueprint $table) {
            $table->decimal('costo_unitario', 10, 2)->nullable()->after('precio_unitario');
        });
        DB::table('venta_detalles')->whereNull('costo_unitario')->update([
            'costo_unitario' => DB::raw('(SELECT costo FROM articulos WHERE articulos.id = venta_detalles.articulo_id)'),
        ]);
    }

    public function down(): void
    {
        Schema::table('venta_detalles', fn (Blueprint $table) => $table->dropColumn('costo_unitario'));
        Schema::dropIfExists('precios_mayoreo');
    }
};
