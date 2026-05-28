<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('alerts')) {
            return;
        }

        if (!Schema::hasColumn('alerts', 'processed_at')) {
            Schema::table('alerts', function (Blueprint $table) {
                $column = $table->timestamp('processed_at')->nullable();

                if (Schema::hasColumn('alerts', 'commentaire')) {
                    $column->after('commentaire');
                } elseif (Schema::hasColumn('alerts', 'processed_by')) {
                    $column->after('processed_by');
                }
            });
        }

        // Pour les anciennes alertes déjà traitées,
        // on utilise updated_at comme approximation historique.
        if (Schema::hasColumn('alerts', 'processed_at')) {
            DB::table('alerts')
                ->where('processed', true)
                ->whereNull('processed_at')
                ->update([
                    'processed_at' => DB::raw('updated_at')
                ]);
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('alerts') || !Schema::hasColumn('alerts', 'processed_at')) {
            return;
        }

        Schema::table('alerts', function (Blueprint $table) {
            $table->dropColumn('processed_at');
        });
    }
};