<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('banners', fn (Blueprint $t) => $t->uuid('uuid')->nullable()->unique());
        DB::table('banners')->whereNull('uuid')->pluck('id')->each(
            fn ($id) => DB::table('banners')->where('id', $id)->update(['uuid' => (string) Str::uuid()])
        );
    }

    public function down(): void
    {
        Schema::table('banners', fn (Blueprint $t) => $t->dropColumn('uuid'));
    }
};
