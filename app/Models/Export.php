<?php

namespace App\Models;

use App\Enums\Suivi\StatutExport;
use Database\Factories\ExportFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * Archive ZIP préparée en file d'attente pour son auteur (« Mes exports ») : coupons d'accès, ou documents d'une
 * phase. Prête, elle se télécharge jusqu'à expire_le ; son fichier est ensuite supprimé (PurgerExports).
 */
#[Table('exports')]
#[Fillable(['user_id', 'type', 'phase_id', 'libelle', 'nom_fichier', 'statut', 'fait', 'total', 'taille', 'expire_le', 'vu_le'])]
class Export extends Model
{
    /** @use HasFactory<ExportFactory> */
    use HasFactory;

    public const COUPONS = 'coupons';

    public const LISTES = 'listes';

    public const CANDIDATES = 'candidates';

    public const PROCES_VERBAUX = 'proces-verbaux';

    public const RESULTATS = 'resultats';

    public const RESULTATS_PROVISOIRES = 'resultats-provisoires';

    /**
     * Délai de téléchargement d'une archive prête.
     */
    public const DUREE_HEURES = 2;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'statut' => 'EN_COURS',
        'fait' => 0,
        'total' => 0,
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return BelongsTo<Phase, $this>
     */
    public function phase(): BelongsTo
    {
        return $this->belongsTo(Phase::class);
    }

    public function enCours(): bool
    {
        return $this->statut === StatutExport::EnCours;
    }

    public function estExpiree(): bool
    {
        return $this->statut === StatutExport::Prete && ($this->expire_le === null || $this->expire_le->isPast());
    }

    public function telechargeable(): bool
    {
        return $this->statut === StatutExport::Prete && ! $this->estExpiree() && Storage::disk('local')->exists($this->cheminArchive());
    }

    /**
     * Libellé du statut affiché, « Expirée » pour une archive prête dont le délai est passé.
     */
    public function libelleStatut(): string
    {
        return $this->estExpiree() ? 'Expirée' : $this->statut->libelle();
    }

    public function badgeStatut(): string
    {
        return $this->estExpiree() ? '' : $this->statut->badge();
    }

    /**
     * Date et heure limites de téléchargement, dans le fuseau de Porto-Novo.
     */
    public function disponibleJusqua(): string
    {
        return $this->expire_le?->copy()->setTimezone(Scrutin::FUSEAU)->format('d/m/Y à H\hi') ?? '';
    }

    public function tailleLisible(): ?string
    {
        if ($this->taille === null) {
            return null;
        }

        return $this->taille >= 1_048_576
            ? number_format($this->taille / 1_048_576, 1, ',', ' ').' Mo'
            : number_format(max(1, intdiv($this->taille, 1024)), 0, ',', ' ').' Ko';
    }

    /**
     * Dossier de travail (un fichier par document) pendant la préparation, sur le disque local.
     */
    public function dossierDeTravail(): string
    {
        return "exports/{$this->id}";
    }

    public function cheminArchive(): string
    {
        return "exports/{$this->id}.zip";
    }

    /**
     * @param  Builder<Export>  $query
     */
    #[Scope]
    protected function de(Builder $query, User $utilisateur): Builder
    {
        return $query->where('user_id', $utilisateur->id);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'statut' => StatutExport::class,
            'expire_le' => 'datetime',
            'vu_le' => 'datetime',
        ];
    }
}
