<?php

namespace App\Jobs\Suivi;

use App\Models\Inscription;
use App\Models\Scrutin;
use App\Notifications\AnnonceScrutin;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;

/**
 * Envoie une annonce aux inscrits d'un scrutin qui ont une adresse e-mail (celle du compte, sinon celle de la fiche agent).
 * Les agents sans contact voient l'annonce sur la plateforme. L'annonce de publication n'est pas envoyée quand le
 * comité masque les résultats de l'édition aux électeurs (R54).
 */
class EnvoyerAnnonceScrutin implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $scrutinId, public string $type)
    {
        $this->onQueue(AnnonceScrutin::FILE);
    }

    public function handle(): void
    {
        $scrutin = Scrutin::with('phase.edition')->findOrFail($this->scrutinId);
        if ($this->type === AnnonceScrutin::PUBLICATION && ! $scrutin->phase->edition->resultats_visibles) {
            return;
        }

        Inscription::query()
            ->where('scrutin_id', $scrutin->id)
            ->with(['agent:id,email', 'agent.compte:id,agent_id,email,actif'])
            ->chunkById(500, function ($inscriptions) use ($scrutin): void {
                foreach ($inscriptions as $inscription) {
                    $email = $inscription->agent?->adresseDeNotification();
                    if ($email !== null) {
                        Notification::route('mail', $email)->notify(new AnnonceScrutin($scrutin, $this->type));
                    }
                }
            });
    }
}
