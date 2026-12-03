<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Al dar clic en el banner, la tienda muestra este producto en una ventana para pedirlo.
        Schema::table('banners', function (Blueprint $table) {
            $table->foreignId('producto_id')->nullable()->after('titulo')->constrained('productos')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('banners', fn (Blueprint $table) => $table->dropConstrainedForeignId('producto_id'));
    }
};
