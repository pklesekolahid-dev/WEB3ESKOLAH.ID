<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Deleting a news category must not delete its news.
 *
 * Fresh installs already create beritas.kategori_berita_id as nullable with
 * ON DELETE SET NULL, but databases imported from the older site have it
 * NOT NULL with ON DELETE CASCADE. This only changes the column rule and the
 * foreign key; no row is touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('beritas') || ! Schema::hasColumn('beritas', 'kategori_berita_id')
            || ! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        $foreignKey = DB::selectOne(
            "SELECT CONSTRAINT_NAME AS name, DELETE_RULE AS rule FROM information_schema.REFERENTIAL_CONSTRAINTS
             WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'beritas' AND REFERENCED_TABLE_NAME = 'kategori_beritas'"
        );
        if ($foreignKey && $foreignKey->rule === 'SET NULL') {
            return;
        }

        if ($foreignKey) {
            DB::statement('ALTER TABLE beritas DROP FOREIGN KEY `'.$foreignKey->name.'`');
        }
        DB::statement('ALTER TABLE beritas MODIFY kategori_berita_id BIGINT UNSIGNED NULL');
        DB::statement('ALTER TABLE beritas ADD CONSTRAINT beritas_kategori_berita_id_foreign
            FOREIGN KEY (kategori_berita_id) REFERENCES kategori_beritas (id) ON DELETE SET NULL');
    }

    public function down(): void
    {
        // Intentionally left as is: restoring ON DELETE CASCADE would make category deletes destroy news again.
    }
};
