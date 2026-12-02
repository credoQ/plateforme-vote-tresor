<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Visibilité des résultats pour les électeurs, réglée par le comité pour chaque édition : visibles par défaut, comme
 * jusqu'ici, ce qui laisse les éditions existantes inchangées.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('editions', function (Blueprint $table) {
            $table->boolean('resultats_visibles')->default(true)->after('delai_reeligibilite');
        });
    }

    public function down(): void
    {
        Schema::table('editions', function (Blueprint $table) {
            $table->dropColumn('resultats_visibles');
        });
    }
};
