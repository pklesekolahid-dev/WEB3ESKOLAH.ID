<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Fresh installations create this table before the product foreign key.
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! in_array('2026_02_14_021341_create_kategori_produks_table', app('migration.repository')->getRan(), true)) {
            Schema::dropIfExists('kategori_produks');
        }
    }
};
