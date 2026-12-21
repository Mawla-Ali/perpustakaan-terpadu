<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private function keys(): array
    {
        return [
            'fk_loans_book' => ['loans', 'book_id', 'books', 'id', 'RESTRICT'],
            'fk_loans_member' => ['loans', 'member_id', 'members', 'id', 'RESTRICT'],
            'fk_res_book' => ['reservations', 'book_id', 'books', 'id', 'CASCADE'],
            'fk_res_member' => ['reservations', 'member_id', 'members', 'id', 'CASCADE'],
            'fk_res_loan' => ['reservations', 'promoted_by_loan', 'loans', 'id', 'SET NULL'],
        ];
    }

    private function mysql(): bool
    {
        return in_array(DB::getDriverName(), ['mysql', 'mariadb'], true);
    }

    private function exists(string $table, string $name): bool
    {
        return DB::selectOne(
            "SELECT 1 AS x FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = ? AND CONSTRAINT_NAME = ? AND CONSTRAINT_TYPE = 'FOREIGN KEY'",
            [$table, $name],
        ) !== null;
    }

    public function up(): void
    {
        if (! $this->mysql()) {
            return;
        }
        foreach ($this->keys() as $name => [$table, $col, $parent, $pcol, $action]) {
            if ($this->exists($table, $name)) {
                continue;
            }
            $orphans = (int) DB::selectOne(
                "SELECT COUNT(*) AS n FROM $table t LEFT JOIN $parent p ON p.$pcol = t.$col WHERE t.$col IS NOT NULL AND p.$pcol IS NULL",
            )->n;
            if ($orphans > 0) {
                throw new RuntimeException(
                    "Tidak bisa menambah $name: $orphans baris di $table.$col menunjuk ke $parent yang sudah tidak ada. "
                    ."Periksa dengan: SELECT DISTINCT t.$col FROM $table t LEFT JOIN $parent p ON p.$pcol = t.$col WHERE t.$col IS NOT NULL AND p.$pcol IS NULL; "
                    .'lalu tambahkan kembali induknya atau hapus baris yatim itu, dan jalankan php artisan migrate lagi.',
                );
            }
            DB::statement("ALTER TABLE $table ADD CONSTRAINT $name FOREIGN KEY ($col) REFERENCES $parent($pcol) ON DELETE $action");
        }
    }

    public function down(): void
    {
        if (! $this->mysql()) {
            return;
        }
        foreach ($this->keys() as $name => [$table]) {
            if ($this->exists($table, $name)) {
                DB::statement("ALTER TABLE $table DROP FOREIGN KEY $name");
            }
        }
    }
};
