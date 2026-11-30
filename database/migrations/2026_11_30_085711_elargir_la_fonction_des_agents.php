<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * La fonction d'un agent peut dépasser 150 caractères : un trésorier ministériel est désigné par l'intitulé complet
 * des ministères et institutions qu'il sert (jusqu'à 254 caractères dans la liste des agents de la DGTCP).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agents', function (Blueprint $table) {
            $table->string('fonction', 255)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('agents', function (Blueprint $table) {
            $table->string('fonction', 150)->nullable()->change();
        });
    }
};
