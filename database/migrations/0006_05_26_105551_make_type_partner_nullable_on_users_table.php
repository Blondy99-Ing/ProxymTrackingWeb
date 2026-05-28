<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('users') || ! Schema::hasColumn('users', 'type_partner')) {
            return;
        }

        $column = DB::selectOne("SHOW COLUMNS FROM users WHERE Field = 'type_partner'");

        if (! $column || empty($column->Type)) {
            return;
        }

        DB::statement("
            ALTER TABLE users
            MODIFY COLUMN type_partner {$column->Type} NULL DEFAULT NULL
        ");
    }

    public function down(): void
    {
        if (! Schema::hasTable('users') || ! Schema::hasColumn('users', 'type_partner')) {
            return;
        }

        DB::table('users')
            ->whereNull('type_partner')
            ->update(['type_partner' => 'SIMPLE_PARTNER']);

        $column = DB::selectOne("SHOW COLUMNS FROM users WHERE Field = 'type_partner'");

        if (! $column || empty($column->Type)) {
            return;
        }

        DB::statement("
            ALTER TABLE users
            MODIFY COLUMN type_partner {$column->Type} NOT NULL DEFAULT 'SIMPLE_PARTNER'
        ");
    }
};