<?php

namespace App\Console\Commands;

use App\Actions\Editions\SupprimerEdition;
use App\Models\Edition;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('editions:supprimer {annee : Année de l’édition à supprimer} {--force : Supprime sans demander de confirmation}')]
#[Description('Supprime une édition d’essai avec ses phases, scrutins, listes, candidates, bulletins et résultats (le journal d’audit est conservé)')]
class SupprimerEditionCommand extends Command
{
    public function handle(SupprimerEdition $supprimer): int
    {
        $edition = Edition::where('annee', (int) $this->argument('annee'))->first();
        if ($edition === null) {
            $this->components->error("Aucune édition {$this->argument('annee')}.");

            return self::FAILURE;
        }

        $this->components->warn("« {$edition->libelle} » ({$edition->statut->libelle()}) : {$edition->phases()->count()} phase(s), {$edition->phases()->withCount('scrutins')->get()->sum('scrutins_count')} scrutin(s). Tous ses votes et résultats seront effacés définitivement.");
        if (! $this->option('force') && $this->ask('Pour confirmer, saisissez l’année de l’édition') !== (string) $edition->annee) {
            $this->components->info('Suppression annulée.');

            return self::FAILURE;
        }

        $bilan = $supprimer->handle($edition);
        $this->components->info("Édition {$edition->annee} supprimée : {$bilan['scrutins']} scrutin(s), {$bilan['inscriptions']} inscription(s), {$bilan['candidates']} candidate(s), {$bilan['bulletins']} bulletin(s).");

        return self::SUCCESS;
    }
}
