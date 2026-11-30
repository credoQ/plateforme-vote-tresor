<?php

namespace Database\Factories;

use App\Enums\Suivi\StatutExport;
use App\Models\Export;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Export>
 */
class ExportFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'type' => Export::COUPONS,
            'libelle' => 'Coupons d’accès, un fichier par personne',
            'nom_fichier' => 'coupons-par-structure.zip',
            'statut' => StatutExport::EnCours,
            'total' => 10,
        ];
    }

    public function prete(): static
    {
        return $this->state(fn (): array => ['statut' => StatutExport::Prete, 'fait' => 10, 'expire_le' => now()->addHours(Export::DUREE_HEURES), 'taille' => 2048]);
    }
}
