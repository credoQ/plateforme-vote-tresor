<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Pôle TMIE et ACD (R6, R7) sur une base déjà remplie : création du pôle, rattachement des types TMIE et ACD, et
     * trésoreries ministérielles promues structures électorales (R8), chacune sa zone de vote. Une base vide est
     * remplie par les seeders, qui portent déjà ce découpage.
     */
    public function up(): void
    {
        if (! DB::table('poles_electoraux')->exists()) {
            return;
        }

        DB::transaction(function (): void {
            $pole = DB::table('poles_electoraux')->where('code', 'TMIE_ACD')->value('id')
                ?? DB::table('poles_electoraux')->insertGetId(['code' => 'TMIE_ACD', 'libelle' => 'Pôle TMIE et ACD', 'created_at' => now(), 'updated_at' => now()]);

            DB::table('types_structure')->whereIn('code', ['TMIE', 'ACD'])->update(['pole_electoral_id' => $pole, 'updated_at' => now()]);

            $tmie = DB::table('types_structure')->where('code', 'TMIE')->value('id');
            DB::table('structures')->where('type_structure_id', $tmie)->where('niveau', 2)->update(['niveau' => 1, 'updated_at' => now()]);
        });
    }

    public function down(): void
    {
        $structures = DB::table('poles_electoraux')->where('code', 'STRUCTURES')->value('id');
        if ($structures === null) {
            return;
        }

        DB::transaction(function () use ($structures): void {
            DB::table('types_structure')->whereIn('code', ['TMIE', 'ACD'])->update(['pole_electoral_id' => $structures, 'updated_at' => now()]);

            $tmie = DB::table('types_structure')->where('code', 'TMIE')->value('id');
            DB::table('structures')->where('type_structure_id', $tmie)->whereNotNull('structure_parente_id')->update(['niveau' => 2, 'updated_at' => now()]);

            $pole = DB::table('poles_electoraux')->where('code', 'TMIE_ACD')->value('id');
            $utilise = DB::table('scrutins')->where('pole_electoral_id', $pole)->exists() || DB::table('colleges')->where('pole_electoral_id', $pole)->exists();
            if ($pole !== null && ! $utilise) {
                DB::table('poles_electoraux')->where('id', $pole)->delete();
            }
        });
    }
};
