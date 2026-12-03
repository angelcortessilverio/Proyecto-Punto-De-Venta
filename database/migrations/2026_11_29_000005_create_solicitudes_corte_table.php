<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // El empleado pide el corte; un encargado o superior lo autoriza o rechaza desde su panel.
        Schema::create('solicitudes_corte', function (Blueprint $table) {
            $table->id();
            $table->foreignId('corte_id')->constrained('cortes_caja')->cascadeOnDelete();
            $table->foreignId('solicitado_por')->constrained('usuarios');
            $table->decimal('efectivo_contado', 10, 2);
            $table->decimal('efectivo_esperado', 10, 2);
            $table->text('notas_empleado')->nullable();
            $table->string('estado', 20)->default('pendiente'); // pendiente, autorizada, rechazada, retirada
            $table->foreignId('resuelto_por')->nullable()->constrained('usuarios')->nullOnDelete();
            $table->text('notas_encargado')->nullable();
            $table->timestamp('resuelto_en')->nullable();
            $table->timestamp('creado_en')->useCurrent();

            $table->index(['estado', 'corte_id']);
        });

        Schema::table('cortes_caja', function (Blueprint $table) {
            $table->text('notas_autorizacion')->nullable()->after('notas');
        });
    }

    public function down(): void
    {
        Schema::table('cortes_caja', fn (Blueprint $table) => $table->dropColumn('notas_autorizacion'));
        Schema::dropIfExists('solicitudes_corte');
    }
};
