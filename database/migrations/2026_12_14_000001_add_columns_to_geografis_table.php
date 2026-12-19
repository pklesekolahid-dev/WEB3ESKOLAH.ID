<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TEXT_COLUMNS = [
        'hero_desc', 'maps_embed_url', 'maps_caption', 'letak_desc', 'batas', 'topografi_title', 'topografi',
    ];

    public function up(): void
    {
        foreach (self::TEXT_COLUMNS as $column) {
            if (! Schema::hasColumn('geografis', $column)) {
                Schema::table('geografis', fn (Blueprint $table) => $table->text($column)->nullable());
            }
        }
    }

    public function down(): void
    {
        foreach (self::TEXT_COLUMNS as $column) {
            if (Schema::hasColumn('geografis', $column)) {
                Schema::table('geografis', fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
    }
};
