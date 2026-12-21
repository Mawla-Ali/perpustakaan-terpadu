<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function statements(bool $mysql): array
    {
        $text = static fn (int $n): string => $mysql ? "VARCHAR($n)" : 'TEXT';
        $len = $mysql ? 'CHAR_LENGTH' : 'length';
        $auto = $mysql ? 'INTEGER NOT NULL AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
        $nocase = $mysql ? '' : ' COLLATE NOCASE';
        $table = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
        $cats = "'000','100','200','300','400','500','600','700','800','900'";
        $res = "'menunggu', 'siap', 'diambil', 'batal', 'kedaluwarsa'";

        return [
            "CREATE TABLE users (
                id            $auto,
                name          {$text(100)} NOT NULL CHECK ($len(name) BETWEEN 1 AND 100),
                email         {$text(120)} NOT NULL UNIQUE$nocase CHECK ($len(email) BETWEEN 3 AND 120),
                password      {$text(255)} NOT NULL,
                role          {$text(10)} NOT NULL CHECK (role IN ('admin', 'petugas')),
                active        INTEGER NOT NULL DEFAULT 1 CHECK (active IN (0, 1)),
                created_at    {$text(30)} NOT NULL,
                last_login_at {$text(30)} NULL
            )$table",
            "CREATE TABLE audit_log (
                id        $auto,
                logged_at {$text(30)} NOT NULL,
                user_id   INTEGER NULL,
                ip        {$text(45)} NULL,
                action    {$text(80)} NOT NULL,
                detail    {$text(500)} NULL
            )$table",
            "CREATE TABLE counters (
                name   {$text(20)} NOT NULL PRIMARY KEY,
                last_no INTEGER NOT NULL DEFAULT 0 CHECK (last_no >= 0)
            )$table",
            "INSERT INTO counters (name, last_no) VALUES ('book', 0), ('member', 0), ('loan', 0), ('reservation', 0)",
            "CREATE TABLE books (
                id        {$text(20)} NOT NULL PRIMARY KEY CHECK ($len(id) BETWEEN 1 AND 20),
                title     {$text(200)} NOT NULL CHECK ($len(title) BETWEEN 1 AND 200),
                author    {$text(120)} NOT NULL DEFAULT '' CHECK ($len(author) <= 120),
                category  {$text(3)} NOT NULL CHECK (category IN ($cats)),
                publisher {$text(120)} NOT NULL DEFAULT '' CHECK ($len(publisher) <= 120),
                year      INTEGER NULL CHECK (year IS NULL OR year BETWEEN 1000 AND 2100),
                copies    INTEGER NOT NULL CHECK (copies BETWEEN 1 AND 999),
                shelf     {$text(20)} NOT NULL DEFAULT '' CHECK ($len(shelf) <= 20)
            )$table",
            "CREATE TABLE members (
                id            {$text(20)} NOT NULL PRIMARY KEY CHECK ($len(id) BETWEEN 1 AND 20),
                name          {$text(100)} NOT NULL CHECK ($len(name) BETWEEN 1 AND 100),
                type          {$text(10)} NOT NULL CHECK (type IN ('Anak', 'Dewasa', 'Lansia')),
                phone         {$text(30)} NOT NULL DEFAULT '' CHECK ($len(phone) <= 30),
                joined        {$text(10)} NOT NULL,
                active        INTEGER NOT NULL DEFAULT 1 CHECK (active IN (0, 1))
            )$table",
            "CREATE TABLE loans (
                id          {$text(40)} NOT NULL PRIMARY KEY,
                book_id     {$text(20)} NOT NULL,
                member_id   {$text(20)} NOT NULL,
                loan_date   {$text(10)} NOT NULL,
                due_date    {$text(10)} NOT NULL,
                return_date {$text(10)} NULL,
                renewals    INTEGER NOT NULL DEFAULT 0 CHECK (renewals >= 0),
                fine        INTEGER NOT NULL DEFAULT 0 CHECK (fine >= 0),
                fine_paid   INTEGER NOT NULL DEFAULT 1 CHECK (fine_paid IN (0, 1)),
                logged_at   {$text(30)} NOT NULL,
                returned_at {$text(30)} NULL,
                CONSTRAINT fk_loans_book   FOREIGN KEY (book_id)   REFERENCES books(id)   ON DELETE RESTRICT,
                CONSTRAINT fk_loans_member FOREIGN KEY (member_id) REFERENCES members(id) ON DELETE RESTRICT
            )$table",
            'CREATE INDEX loans_book   ON loans(book_id)',
            'CREATE INDEX loans_member ON loans(member_id)',
            'CREATE INDEX loans_open   ON loans(return_date, due_date)',
            'CREATE INDEX loans_date   ON loans(loan_date)',
            "CREATE TABLE reservations (
                id               {$text(40)} NOT NULL PRIMARY KEY,
                book_id          {$text(20)} NOT NULL,
                member_id        {$text(20)} NOT NULL,
                status           {$text(12)} NOT NULL CHECK (status IN ($res)),
                placed_at        {$text(30)} NOT NULL,
                ready_at         {$text(30)} NULL,
                hold_until       {$text(10)} NULL,
                taken_at         {$text(30)} NULL,
                promoted_by_loan {$text(40)} NULL,
                prev_status      {$text(12)} NULL CHECK (prev_status IS NULL OR prev_status IN ($res)),
                canceled_at      {$text(30)} NULL,
                CONSTRAINT fk_res_book   FOREIGN KEY (book_id)          REFERENCES books(id)   ON DELETE CASCADE,
                CONSTRAINT fk_res_member FOREIGN KEY (member_id)        REFERENCES members(id) ON DELETE CASCADE,
                CONSTRAINT fk_res_loan   FOREIGN KEY (promoted_by_loan) REFERENCES loans(id)   ON DELETE SET NULL
            )$table",
            'CREATE INDEX res_book   ON reservations(book_id)',
            'CREATE INDEX res_member ON reservations(member_id)',
            'CREATE INDEX res_status ON reservations(status)',
            "CREATE TABLE settings (
                id           INTEGER NOT NULL PRIMARY KEY CHECK (id = 1),
                name         {$text(60)} NOT NULL DEFAULT '' CHECK ($len(name) <= 60),
                loan_days    INTEGER NOT NULL DEFAULT 7    CHECK (loan_days BETWEEN 1 AND 90),
                fine_per_day INTEGER NOT NULL DEFAULT 1000 CHECK (fine_per_day BETWEEN 0 AND 1000000),
                max_loans    INTEGER NOT NULL DEFAULT 3    CHECK (max_loans BETWEEN 1 AND 50),
                max_renew    INTEGER NOT NULL DEFAULT 2    CHECK (max_renew BETWEEN 0 AND 20),
                hold_days    INTEGER NOT NULL DEFAULT 2    CHECK (hold_days BETWEEN 1 AND 14),
                max_reserve  INTEGER NOT NULL DEFAULT 3    CHECK (max_reserve BETWEEN 1 AND 20),
                timezone     {$text(60)} NOT NULL DEFAULT 'Asia/Jakarta' CHECK ($len(timezone) <= 60)
            )$table",
            'INSERT INTO settings (id) VALUES (1)',
        ];
    }

    public function up(): void
    {
        $mysql = in_array(DB::getDriverName(), ['mysql', 'mariadb'], true);
        foreach ($this->statements($mysql) as $sql) {
            DB::statement($sql);
        }
    }

    public function down(): void
    {
        foreach (['settings', 'reservations', 'loans', 'members', 'books', 'counters', 'audit_log', 'users'] as $table) {
            DB::statement("DROP TABLE IF EXISTS $table");
        }
    }
};
