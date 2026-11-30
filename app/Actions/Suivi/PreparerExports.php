<?php

namespace App\Actions\Suivi;

use App\Enums\Suivi\StatutExport;
use App\Models\Export;
use App\Models\Phase;
use App\Models\User;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Cycle de vie des archives ZIP de « Mes exports » (coupons d'accès, documents d'une phase) : création de la demande,
 * écriture des documents dans un dossier de travail, assemblage de l'archive, puis suppression du fichier à
 * l'expiration de son délai (Export::DUREE_HEURES). Une ligne expirée reste visible une semaine, sans fichier.
 */
class PreparerExports
{
    public const CONSERVATION_JOURS = 7;

    public function creer(User $auteur, string $type, string $libelle, string $nomFichier, int $total, ?Phase $phase = null): Export
    {
        return Export::create([
            'user_id' => $auteur->id,
            'type' => $type,
            'phase_id' => $phase?->id,
            'libelle' => $libelle,
            'nom_fichier' => $nomFichier,
            'statut' => StatutExport::EnCours,
            'total' => $total,
        ]);
    }

    /**
     * Dernière archive non expirée de l'auteur pour ce type (et cette phase), à suivre sur l'écran qui l'a lancée.
     */
    public function derniere(int $auteur, string $type, ?Phase $phase = null): ?Export
    {
        $export = Export::where('user_id', $auteur)->where('type', $type)->where('phase_id', $phase?->id)->latest('id')->first();

        return $export === null || $export->estExpiree() ? null : $export;
    }

    /**
     * L'archive est-elle encore attendue ? Une demande retirée de « Mes exports » abandonne la préparation.
     */
    public function attendue(int $exportId): ?Export
    {
        $export = Export::find($exportId);
        if ($export === null || ! $export->enCours()) {
            $this->disque()->deleteDirectory("exports/{$exportId}");

            return null;
        }

        return $export;
    }

    public function ecrire(Export $export, string $chemin, string $contenu): void
    {
        $this->disque()->put($export->dossierDeTravail().'/'.$chemin, $contenu);
    }

    public function avancer(Export $export, int $fait): void
    {
        $export->update(['fait' => $fait]);
    }

    /**
     * Assemble les documents écrits en une archive ZIP, téléchargeable pendant Export::DUREE_HEURES heures.
     *
     * @return int Nombre de documents de l'archive.
     */
    public function terminer(Export $export): int
    {
        $zip = new ZipArchive;
        if ($zip->open($this->disque()->path($export->cheminArchive()), ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Impossible de préparer l’archive.');
        }

        $racine = $export->dossierDeTravail().'/';
        $fichiers = $this->disque()->allFiles($export->dossierDeTravail());
        foreach ($fichiers as $fichier) {
            $zip->addFile($this->disque()->path($fichier), Str::after($fichier, $racine));
        }
        $zip->close();
        $this->disque()->deleteDirectory($export->dossierDeTravail());

        $export->update([
            'statut' => StatutExport::Prete,
            'fait' => count($fichiers),
            'total' => count($fichiers),
            'taille' => $this->disque()->size($export->cheminArchive()),
            'expire_le' => now()->addHours(Export::DUREE_HEURES),
        ]);

        return count($fichiers);
    }

    /**
     * La tâche a échoué : l'écran le signale, les fichiers partiels sont supprimés.
     */
    public function echouer(int $exportId): void
    {
        $this->disque()->deleteDirectory("exports/{$exportId}");
        Export::whereKey($exportId)->where('statut', StatutExport::EnCours->value)->update(['statut' => StatutExport::Echec->value]);
    }

    /**
     * Retire une archive de « Mes exports » : sa ligne et ses fichiers.
     */
    public function retirer(Export $export): void
    {
        $this->disque()->delete($export->cheminArchive());
        $this->disque()->deleteDirectory($export->dossierDeTravail());
        $export->delete();
    }

    /**
     * Supprime les fichiers des archives expirées, les préparations abandonnées depuis le même délai, et les lignes de
     * plus de CONSERVATION_JOURS jours.
     *
     * @return int Nombre de fichiers ou dossiers supprimés.
     */
    public function purger(): int
    {
        $limite = now()->subHours(Export::DUREE_HEURES);
        $supprimes = 0;

        foreach (Export::where('statut', StatutExport::Prete->value)->where('expire_le', '<=', now())->get() as $export) {
            if ($this->disque()->exists($export->cheminArchive())) {
                $this->disque()->delete($export->cheminArchive());
                $supprimes++;
            }
        }

        foreach (Export::where('statut', StatutExport::EnCours->value)->where('updated_at', '<', $limite)->get() as $export) {
            $this->disque()->deleteDirectory($export->dossierDeTravail());
            $export->update(['statut' => StatutExport::Echec]);
            $supprimes++;
        }

        foreach (Export::where('created_at', '<', now()->subDays(self::CONSERVATION_JOURS))->get() as $export) {
            $this->retirer($export);
        }

        return $supprimes;
    }

    private function disque(): Filesystem
    {
        return Storage::disk('local');
    }
}
