<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clientes', function (Blueprint $table) {
            $table->id();
            $table->string('nombre');
            $table->string('telefono', 20);
            $table->string('correo')->unique();
            $table->string('password');
            $table->boolean('activo')->default(true);
            $table->rememberToken();
            $table->auditoria();
        });

        // Estados: pendiente (apartado), surtiendo, listo, entregado, vencido, cancelado
        Schema::create('pedidos', function (Blueprint $table) {
            $table->id();
            $table->string('folio', 20)->unique();
            $table->foreignId('cliente_id')->constrained('clientes');
            $table->string('estado', 20)->default('pendiente');
            $table->timestamp('apartado_en')->nullable();
            $table->timestamp('vence_en')->nullable();
            $table->unsignedSmallInteger('reactivaciones')->default(0);
            $table->foreignId('surtido_por')->nullable()->constrained('usuarios')->nullOnDelete();
            $table->decimal('total', 10, 2)->default(0);
            $table->text('notas')->nullable();
            $table->auditoria();

            $table->index(['estado', 'vence_en']);
        });

        Schema::create('pedido_detalles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pedido_id')->constrained('pedidos')->cascadeOnDelete();
            $table->foreignId('articulo_id')->constrained('articulos');
            $table->decimal('cantidad', 12, 3);
            $table->decimal('cantidad_surtida', 12, 3)->default(0);
            $table->decimal('precio_unitario', 10, 2);
            $table->decimal('subtotal', 10, 2);
        });

        // Historial de cada cambio de estado del pedido.
        Schema::create('pedido_estados', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pedido_id')->constrained('pedidos')->cascadeOnDelete();
            $table->string('estado', 20);
            $table->foreignId('usuario_id')->nullable()->constrained('usuarios')->nullOnDelete(); // null = cliente o sistema
            $table->timestamp('fecha')->useCurrent();
            $table->string('nota')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pedido_estados');
        Schema::dropIfExists('pedido_detalles');
        Schema::dropIfExists('pedidos');
        Schema::dropIfExists('clientes');
    }
};
