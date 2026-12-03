<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('configuracion_sitio', function (Blueprint $table) {
            $table->id();
            $table->string('clave', 60)->unique();
            $table->text('valor')->nullable();
            $table->string('tipo', 20)->default('texto'); // texto, color, imagen
            $table->auditoria();
        });

        Schema::create('banners', function (Blueprint $table) {
            $table->id();
            $table->string('imagen');
            $table->string('titulo')->nullable();
            $table->string('enlace')->nullable();
            $table->unsignedSmallInteger('orden')->default(0);
            $table->boolean('activo')->default(true);
            $table->auditoria();
        });

        // Registro automático de altas, cambios y bajas en cualquier tabla.
        Schema::create('bitacora', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->nullable()->constrained('usuarios')->nullOnDelete();
            $table->string('tabla', 60);
            $table->unsignedBigInteger('registro_id');
            $table->string('accion', 10); // crear, editar, borrar
            $table->json('valores_antes')->nullable();
            $table->json('valores_despues')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('fecha')->useCurrent();

            $table->index(['tabla', 'registro_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bitacora');
        Schema::dropIfExists('banners');
        Schema::dropIfExists('configuracion_sitio');
    }
};
