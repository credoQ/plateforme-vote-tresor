<?php

namespace App\Enums\Suivi;

/**
 * Statut d'une archive de « Mes exports ». Une archive prête dont le délai est passé s'affiche « Expirée ».
 */
enum StatutExport: string
{
    case EnCours = 'EN_COURS';
    case Prete = 'PRETE';
    case Echec = 'ECHEC';

    public function libelle(): string
    {
        return match ($this) {
            self::EnCours => 'En préparation',
            self::Prete => 'Prête',
            self::Echec => 'En échec',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::EnCours => 'badge--info',
            self::Prete => 'badge--succes',
            self::Echec => 'badge--erreur',
        };
    }
}
