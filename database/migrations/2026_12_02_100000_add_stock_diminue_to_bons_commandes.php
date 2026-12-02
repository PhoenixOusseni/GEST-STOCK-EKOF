<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bons_commandes', function (Blueprint $table) {
            $table->boolean('stock_diminue')->default(false)->after('statut');
        });
    }

    public function down(): void
    {
        Schema::table('bons_commandes', function (Blueprint $table) {
            $table->dropColumn('stock_diminue');
        });
    }
};
