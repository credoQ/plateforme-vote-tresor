<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Archives ZIP préparées en file d'attente (coupons, documents d'une phase) : une ligne par demande, visible de son
 * auteur dans « Mes exports ». Le fichier est supprimé à expiration (deux heures) ; la ligne est gardée une semaine.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30);
            $table->foreignId('phase_id')->nullable()->constrained('phases')->cascadeOnDelete();
            $table->string('libelle');
            $table->string('nom_fichier');
            $table->string('statut', 20)->default('EN_COURS');
            $table->unsignedInteger('fait')->default(0);
            $table->unsignedInteger('total')->default(0);
            $table->unsignedBigInteger('taille')->nullable();
            $table->timestamp('expire_le')->nullable();
            $table->timestamp('vu_le')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exports');
    }
};
