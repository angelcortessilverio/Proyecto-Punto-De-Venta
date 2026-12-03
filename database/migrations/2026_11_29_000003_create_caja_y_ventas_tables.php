<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cortes_caja', function (Blueprint $table) {
            $table->id();
            $table->foreignId('abierto_por')->constrained('usuarios');
            $table->decimal('fondo_inicial', 10, 2)->default(0);
            $table->timestamp('abierto_en')->useCurrent();
            $table->timestamp('cerrado_en')->nullable();
            $table->foreignId('cerrado_por')->nullable()->constrained('usuarios')->nullOnDelete();
            $table->foreignId('autorizado_por')->nullable()->constrained('usuarios')->nullOnDelete();
            $table->decimal('efectivo_esperado', 10, 2)->nullable();
            $table->decimal('efectivo_contado', 10, 2)->nullable();
            $table->decimal('diferencia', 10, 2)->nullable();
            $table->string('estado', 20)->default('abierto'); // abierto, cerrado
            $table->text('notas')->nullable();
        });

        Schema::create('ventas', function (Blueprint $table) {
            $table->id();
            $table->string('folio', 20)->unique();
            $table->foreignId('corte_id')->constrained('cortes_caja');
            $table->foreignId('usuario_id')->constrained('usuarios');
            $table->foreignId('pedido_id')->nullable()->unique()->constrained('pedidos'); // null = venta de mostrador
            $table->decimal('total', 10, 2);
            $table->string('metodo_pago', 20)->default('efectivo'); // efectivo, tarjeta, transferencia
            $table->decimal('recibido', 10, 2)->nullable();
            $table->decimal('cambio', 10, 2)->nullable();
            $table->string('estado', 20)->default('completada'); // completada, cancelada
            $table->timestamp('fecha')->useCurrent();
            $table->auditoria();

            $table->index('fecha');
        });

        Schema::create('venta_detalles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('venta_id')->constrained('ventas')->cascadeOnDelete();
            $table->foreignId('articulo_id')->constrained('articulos');
            $table->decimal('cantidad', 12, 3);
            $table->decimal('precio_unitario', 10, 2);
            $table->decimal('subtotal', 10, 2);
        });

        // Kardex: cada cambio de stock de un artículo.
        Schema::create('movimientos_inventario', function (Blueprint $table) {
            $table->id();
            $table->foreignId('articulo_id')->constrained('articulos');
            // entrada, venta, ajuste, desempaque_salida, desempaque_entrada, merma, cancelacion
            $table->string('tipo', 30);
            $table->decimal('cantidad', 12, 3); // positiva entra, negativa sale
            $table->decimal('stock_resultante', 12, 3);
            $table->string('metodo', 10)->default('escaneo'); // escaneo, manual
            $table->foreignId('usuario_id')->nullable()->constrained('usuarios')->nullOnDelete();
            $table->foreignId('venta_id')->nullable()->constrained('ventas')->nullOnDelete();
            $table->decimal('costo_unitario', 10, 2)->nullable(); // en entradas
            $table->string('nota')->nullable();
            $table->timestamp('fecha')->useCurrent();

            $table->index(['articulo_id', 'fecha']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('movimientos_inventario');
        Schema::dropIfExists('venta_detalles');
        Schema::dropIfExists('ventas');
        Schema::dropIfExists('cortes_caja');
    }
};
