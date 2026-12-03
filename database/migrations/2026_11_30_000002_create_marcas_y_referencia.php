<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Categoría (Dulces, Enlatados, Juguetes…) → Marca (Vero, Ricolino…) → Producto → Artículos (UM).
        Schema::create('marcas', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 100)->unique();
            $table->string('slug', 110)->unique();
            $table->boolean('activo')->default(true);
            $table->auditoria();
        });

        Schema::table('productos', function (Blueprint $table) {
            $table->foreignId('marca_id')->nullable()->after('categoria_id')->constrained('marcas')->nullOnDelete();
        });

        // Foto de referencia que sube el cliente en un pedido especial.
        Schema::table('pedidos_especiales', function (Blueprint $table) {
            $table->string('imagen_referencia')->nullable()->after('notas_cliente');
        });
    }

    public function down(): void
    {
        Schema::table('pedidos_especiales', fn (Blueprint $table) => $table->dropColumn('imagen_referencia'));
        Schema::table('productos', fn (Blueprint $table) => $table->dropConstrainedForeignId('marca_id'));
        Schema::dropIfExists('marcas');
    }
};
