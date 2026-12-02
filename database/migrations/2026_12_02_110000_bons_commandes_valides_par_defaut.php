<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE bons_commandes MODIFY statut VARCHAR(255) NOT NULL DEFAULT 'valide'");
        DB::table('bons_commandes')->where('statut', 'en_cours')->update(['statut' => 'valide']);
    }

    public function down(): void
    {
        DB::statement("ALTER TABLE bons_commandes MODIFY statut VARCHAR(255) NOT NULL DEFAULT 'en_cours'");
    }
};
