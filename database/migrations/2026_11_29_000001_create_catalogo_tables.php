<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categorias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('padre_id')->nullable()->constrained('categorias')->nullOnDelete();
            $table->string('nombre', 100);
            $table->string('slug', 120)->unique();
            $table->boolean('activo')->default(true);
            $table->auditoria();
        });

        Schema::create('unidades_medida', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 50)->unique();
            $table->string('abreviatura', 10)->unique();
            $table->boolean('activo')->default(true);
            $table->auditoria();
        });

        Schema::create('productos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('categoria_id')->nullable()->constrained('categorias')->nullOnDelete();
            $table->string('nombre', 150);
            $table->text('descripcion')->nullable();
            $table->string('imagen')->nullable();
            $table->boolean('visible_tienda')->default(true);
            $table->boolean('activo')->default(true);
            $table->date('fecha_alta')->useCurrent();
            $table->auditoria();

            $table->index('nombre');
        });

        // Cada forma de vender un producto (pieza, caja, bolsa…) con su propio stock.
        Schema::create('articulos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('producto_id')->constrained('productos')->cascadeOnDelete();
            $table->foreignId('unidad_medida_id')->constrained('unidades_medida');
            $table->string('codigo_barras', 50)->unique();
            $table->decimal('precio', 10, 2);
            $table->decimal('costo', 10, 2)->default(0);
            $table->decimal('stock', 12, 3)->default(0);
            $table->decimal('stock_apartado', 12, 3)->default(0);
            $table->decimal('stock_minimo', 12, 3)->default(0);
            // Para "Desempacar": una caja contiene N piezas de otro artículo.
            $table->foreignId('contiene_articulo_id')->nullable()->constrained('articulos')->nullOnDelete();
            $table->decimal('cantidad_contenida', 12, 3)->nullable();
            $table->date('fecha_ultima_compra')->nullable();
            $table->boolean('activo')->default(true);
            $table->auditoria();

            $table->unique(['producto_id', 'unidad_medida_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('articulos');
        Schema::dropIfExists('productos');
        Schema::dropIfExists('unidades_medida');
        Schema::dropIfExists('categorias');
    }
};
