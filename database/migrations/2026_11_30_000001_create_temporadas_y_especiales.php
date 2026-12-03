<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Temporadas: San Valentín, Día de las Madres, Muertos, Navidad, Reyes…
        Schema::create('temporadas', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 80);
            $table->string('slug', 90)->unique();
            $table->string('emoji', 8)->nullable();
            $table->date('inicia');
            $table->date('termina');
            $table->boolean('repetir_anual')->default(true); // solo cuentan día y mes
            $table->string('modo', 10)->default('auto');      // auto (por fechas) | mostrar | ocultar
            $table->string('imagen')->nullable();
            $table->text('descripcion')->nullable();
            $table->auditoria();
        });

        Schema::table('productos', function (Blueprint $table) {
            $table->foreignId('temporada_id')->nullable()->after('categoria_id')->constrained('temporadas')->nullOnDelete();
        });

        // Catálogo de modelos para pedidos especiales (arreglos, cajas de chocolates, dulceros…).
        Schema::create('modelos_especiales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('temporada_id')->nullable()->constrained('temporadas')->nullOnDelete();
            $table->string('nombre', 120);
            $table->text('descripcion')->nullable();
            $table->string('imagen')->nullable();
            $table->decimal('precio_base', 10, 2)->nullable(); // "desde $…" de referencia
            $table->boolean('activo')->default(true);
            $table->auditoria();
        });

        Schema::create('pedidos_especiales', function (Blueprint $table) {
            $table->id();
            $table->string('folio', 20)->unique();
            $table->foreignId('cliente_id')->nullable()->constrained('clientes')->nullOnDelete();
            $table->string('contacto_nombre', 120)->nullable();   // si lo levantó el personal en mostrador
            $table->string('contacto_telefono', 20)->nullable();
            $table->foreignId('temporada_id')->nullable()->constrained('temporadas')->nullOnDelete();
            $table->foreignId('modelo_id')->nullable()->constrained('modelos_especiales')->nullOnDelete();
            $table->text('descripcion');                           // lo que pide (modelo + personalización o libre)
            $table->unsignedInteger('cantidad')->default(1);
            $table->string('dedicatoria', 255)->nullable();
            $table->dateTime('fecha_entrega');
            $table->text('notas_cliente')->nullable();
            // solicitado → cotizado → aceptado → en_preparacion → listo → entregado | rechazado | cancelado
            $table->string('estado', 20)->default('solicitado');
            $table->decimal('precio_total', 10, 2)->nullable();
            $table->decimal('anticipo_requerido', 10, 2)->nullable();
            $table->decimal('pagado', 10, 2)->default(0);
            $table->text('notas_tienda')->nullable();
            $table->foreignId('cotizado_por')->nullable()->constrained('usuarios')->nullOnDelete();
            $table->timestamp('cotizado_en')->nullable();
            $table->auditoria();

            $table->index(['estado', 'fecha_entrega']);
        });

        // Anticipos, liquidaciones y devoluciones; entran al corte de caja.
        Schema::create('pagos_especiales', function (Blueprint $table) {
            $table->id();
            $table->string('folio', 20)->unique();
            $table->foreignId('pedido_especial_id')->constrained('pedidos_especiales')->cascadeOnDelete();
            $table->foreignId('corte_id')->constrained('cortes_caja');
            $table->foreignId('usuario_id')->constrained('usuarios');
            $table->string('tipo', 12);              // anticipo | liquidacion | devolucion
            $table->decimal('monto', 10, 2);         // negativo en devoluciones
            $table->string('metodo_pago', 20)->default('efectivo');
            $table->decimal('recibido', 10, 2)->nullable();
            $table->decimal('cambio', 10, 2)->nullable();
            $table->timestamp('fecha')->useCurrent();

            $table->index('fecha');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pagos_especiales');
        Schema::dropIfExists('pedidos_especiales');
        Schema::dropIfExists('modelos_especiales');
        Schema::table('productos', fn (Blueprint $table) => $table->dropConstrainedForeignId('temporada_id'));
        Schema::dropIfExists('temporadas');
    }
};
