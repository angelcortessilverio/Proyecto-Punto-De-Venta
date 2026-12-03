<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Descuento temporal de un artículo: porcentaje o precio especial, con vigencia.
        Schema::create('promociones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('articulo_id')->constrained('articulos')->cascadeOnDelete();
            $table->string('etiqueta', 60)->nullable(); // ej. "Buen Fin", "2x1 de temporada"
            $table->string('tipo', 12); // porcentaje | precio
            $table->decimal('valor', 10, 2);
            $table->dateTime('inicia');
            $table->dateTime('termina')->nullable();
            $table->boolean('activo')->default(true);
            $table->auditoria();

            $table->index(['articulo_id', 'activo', 'inicia', 'termina']);
        });

        // Chat de la tienda: una conversación por cliente, la contesta el personal en turno.
        Schema::create('conversaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cliente_id')->unique()->constrained('clientes')->cascadeOnDelete();
            $table->timestamp('ultimo_mensaje_en')->nullable()->index();
            $table->timestamp('creado_en')->useCurrent();
        });

        Schema::create('mensajes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversacion_id')->constrained('conversaciones')->cascadeOnDelete();
            $table->foreignId('usuario_id')->nullable()->constrained('usuarios')->nullOnDelete(); // null = lo escribió el cliente
            $table->text('cuerpo');
            $table->timestamp('leido_en')->nullable();
            $table->timestamp('creado_en')->useCurrent();

            $table->index(['conversacion_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mensajes');
        Schema::dropIfExists('conversaciones');
        Schema::dropIfExists('promociones');
    }
};
