<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (in_array('2026_03_07_093437_create_kategori_produks_table', app('migration.repository')->getRan(), true)) {
            return;
        }

        Schema::create('kategori_produks', function (Blueprint $table) {
            $table->id();
            $table->string('nama');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (in_array('2026_03_07_093437_create_kategori_produks_table', app('migration.repository')->getRan(), true)) {
            return;
        }

        Schema::dropIfExists('kategori_produks');
    }
};
