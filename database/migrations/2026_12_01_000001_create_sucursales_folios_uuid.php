<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /** Tablas de movimientos: cada registro pertenece a una sucursal. */
    private const CON_SUCURSAL = ['usuarios', 'cortes_caja', 'ventas', 'pedidos', 'pedidos_especiales', 'pagos_especiales', 'movimientos_inventario'];

    /** Tablas que se sincronizan: identidad global (UUID) independiente del id autoincremental. */
    private const CON_UUID = ['cortes_caja', 'ventas', 'venta_detalles', 'pedidos', 'pedido_detalles', 'pedidos_especiales', 'pagos_especiales', 'movimientos_inventario'];

    public function up(): void
    {
        Schema::create('sucursales', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 100)->unique();
            $table->string('codigo', 6)->unique(); // prefijo de los folios, ej. SPB
            $table->string('direccion')->nullable();
            $table->string('telefono', 20)->nullable();
            $table->boolean('activa')->default(true);
            $table->auditoria();
        });
        $sucursal = DB::table('sucursales')->insertGetId(['nombre' => 'San Pablo', 'codigo' => 'SPB', 'activa' => true]);

        // Contador de folios por sucursal y tipo (V ventas, P pedidos, E especiales, A anticipos/pagos).
        Schema::create('contadores_folio', function (Blueprint $table) {
            $table->foreignId('sucursal_id')->constrained('sucursales')->cascadeOnDelete();
            $table->string('tipo', 3);
            $table->unsignedBigInteger('ultimo')->default(0);
            $table->primary(['sucursal_id', 'tipo']);
        });

        foreach (self::CON_SUCURSAL as $tabla) {
            Schema::table($tabla, function (Blueprint $t) {
                $t->foreignId('sucursal_id')->nullable()->constrained('sucursales')->nullOnDelete();
            });
            DB::table($tabla)->update(['sucursal_id' => $sucursal]);
        }

        foreach (self::CON_UUID as $tabla) {
            Schema::table($tabla, function (Blueprint $t) {
                $t->uuid('uuid')->nullable()->unique();
            });
            DB::table($tabla)->orderBy('id')->pluck('id')->each(
                fn ($id) => DB::table($tabla)->where('id', $id)->update(['uuid' => (string) Str::uuid()])
            );
        }

        // Los folios que ya existían (datos de prueba) pasan al nuevo formato SPB-V000001 y el contador sigue desde ahí.
        foreach (['ventas' => 'V', 'pedidos' => 'P', 'pedidos_especiales' => 'E', 'pagos_especiales' => 'A'] as $tabla => $tipo) {
            $max = 0;
            foreach (DB::table($tabla)->get(['id', 'folio']) as $fila) {
                $n = (int) preg_replace('/\D/', '', $fila->folio);
                $max = max($max, $n);
                DB::table($tabla)->where('id', $fila->id)->update(['folio' => 'SPB-'.$tipo.str_pad((string) $n, 6, '0', STR_PAD_LEFT)]);
            }
            DB::table('contadores_folio')->insert(['sucursal_id' => $sucursal, 'tipo' => $tipo, 'ultimo' => $max]);
        }
    }

    public function down(): void
    {
        foreach (self::CON_UUID as $tabla) {
            Schema::table($tabla, fn (Blueprint $t) => $t->dropColumn('uuid'));
        }
        foreach (self::CON_SUCURSAL as $tabla) {
            Schema::table($tabla, fn (Blueprint $t) => $t->dropConstrainedForeignId('sucursal_id'));
        }
        Schema::dropIfExists('contadores_folio');
        Schema::dropIfExists('sucursales');
    }
};
