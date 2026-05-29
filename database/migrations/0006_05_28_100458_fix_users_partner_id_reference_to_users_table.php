<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('SET FOREIGN_KEY_CHECKS=0');

        // 1. Supprimer toutes les FK existantes sur users.partner_id
        $foreignKeys = DB::select("
            SELECT CONSTRAINT_NAME
            FROM information_schema.KEY_COLUMN_USAGE
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'users'
              AND COLUMN_NAME = 'partner_id'
              AND REFERENCED_TABLE_NAME IS NOT NULL
        ");

        foreach ($foreignKeys as $fk) {
            DB::statement("ALTER TABLE users DROP FOREIGN KEY `{$fk->CONSTRAINT_NAME}`");
        }

        // 2. Nettoyer les partner_id invalides
        DB::statement("
            UPDATE users u
            LEFT JOIN users p ON p.id = u.partner_id
            SET u.partner_id = NULL
            WHERE u.partner_id IS NOT NULL
              AND p.id IS NULL
        ");

        // 3. Recréer la vraie FK : users.partner_id -> users.id
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedBigInteger('partner_id')->nullable()->change();

            $table->foreign('partner_id', 'users_partner_id_users_id_fk')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });

        DB::statement('SET FOREIGN_KEY_CHECKS=1');
    }

    public function down(): void
    {
        DB::statement('SET FOREIGN_KEY_CHECKS=0');

        $foreignKeys = DB::select("
            SELECT CONSTRAINT_NAME
            FROM information_schema.KEY_COLUMN_USAGE
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'users'
              AND COLUMN_NAME = 'partner_id'
              AND REFERENCED_TABLE_NAME IS NOT NULL
        ");

        foreach ($foreignKeys as $fk) {
            DB::statement("ALTER TABLE users DROP FOREIGN KEY `{$fk->CONSTRAINT_NAME}`");
        }

        DB::statement('SET FOREIGN_KEY_CHECKS=1');
    }
};