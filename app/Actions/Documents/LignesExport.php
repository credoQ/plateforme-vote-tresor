<?php

namespace App\Actions\Documents;

use App\Models\Affectation;
use App\Models\Agent;
use App\Models\Scrutin;
use Carbon\CarbonInterface;

/**
 * Contenu des exports (liste électorale, candidates, résultats) et son empreinte, recalculable pour la vérification
 * en ligne.
 */
class LignesExport
{
    /**
     * Liste électorale d'un scrutin, limitée au périmètre d'un point focal le cas échéant. Sans l'émargement.
     *
     * @param  list<int>|null  $perimetre
     * @return array{entete: list<string>, lignes: list<list<string|int|float>>}
     */
    public function listeElectorale(Scrutin $scrutin, ?array $perimetre = null): array
    {
        $lignes = $scrutin->inscriptions()
            ->with(['agent', 'structure'])
            ->when($perimetre !== null, fn ($q) => $q->whereIn('inscriptions.structure_id', $perimetre))
            ->join('agents', 'agents.id', '=', 'inscriptions.agent_id')
            ->orderBy('agents.nom')->orderBy('agents.prenoms')->orderBy('agents.matricule')
            ->select('inscriptions.*')
            ->get()
            ->map(fn ($inscription): array => [
                $inscription->agent->matricule, $inscription->agent->nom, $inscription->agent->prenoms,
                $inscription->agent->sexe->value, $inscription->structure->code,
            ])
            ->all();

        return ['entete' => ['Matricule', 'Nom', 'Prénoms', 'Sexe', 'Structure'], 'lignes' => $lignes];
    }

    /**
     * Liste d'émargement d'un scrutin (R46) : chaque inscrit du périmètre, s'il a voté ou non, et le créneau de son
     * vote à l'heure près (R43). Le choix de l'électeur n'y figure jamais : l'émargement n'a aucun lien avec le bulletin.
     *
     * @param  list<int>|null  $perimetre
     * @param  bool|null  $aVote  true : les votants ; false : ceux qui n'ont pas voté ; null : tous
     * @return array{entete: list<string>, lignes: list<list<string|int|float>>}
     */
    public function emargement(Scrutin $scrutin, ?array $perimetre = null, ?bool $aVote = null): array
    {
        $lignes = $scrutin->inscriptions()
            ->with(['agent', 'structure'])
            ->when($perimetre !== null, fn ($q) => $q->whereIn('inscriptions.structure_id', $perimetre))
            ->when($aVote !== null, fn ($q) => $q->where('inscriptions.a_vote', $aVote))
            ->join('agents', 'agents.id', '=', 'inscriptions.agent_id')
            ->orderBy('agents.nom')->orderBy('agents.prenoms')->orderBy('agents.matricule')
            ->select('inscriptions.*')
            ->get()
            ->map(fn ($inscription): array => [
                $inscription->agent->matricule, $inscription->agent->nom, $inscription->agent->prenoms,
                $inscription->structure->code, $inscription->a_vote ? 'A voté' : 'N’a pas voté', $inscription->creneauDeVote() ?? '',
            ])
            ->all();

        return ['entete' => ['Matricule', 'Nom', 'Prénoms', 'Structure', 'Émargement', 'Créneau du vote'], 'lignes' => $lignes];
    }

    /**
     * Agents d'une zone de vote sans scrutin (aucune femme, ou aucun agent en service) : ceux dont l'affectation à la
     * date de gel est dans l'une des structures de la zone, présentés comme une liste électorale.
     *
     * @param  list<int>  $structureIds
     * @return array{entete: list<string>, lignes: list<list<string|int|float>>}
     */
    public function agentsDeLaZone(array $structureIds, CarbonInterface $gel): array
    {
        $affectations = Affectation::enCoursLe($gel)->whereIn('structure_id', $structureIds)->with('structure')->get()->keyBy('agent_id');

        $lignes = Agent::whereKey($affectations->keys())->orderBy('nom')->orderBy('prenoms')->orderBy('matricule')->get()
            ->map(fn (Agent $agent): array => [
                $agent->matricule, $agent->nom, $agent->prenoms, $agent->sexe->value, $affectations[$agent->id]->structure->code,
            ])
            ->all();

        return ['entete' => ['Matricule', 'Nom', 'Prénoms', 'Sexe', 'Structure'], 'lignes' => $lignes];
    }

    /**
     * Candidates d'un scrutin, actives ou désactivées, avec leur structure d'inscription dans le scrutin.
     *
     * @return array{entete: list<string>, lignes: list<list<string|int|float>>}
     */
    public function candidates(Scrutin $scrutin): array
    {
        $structures = $scrutin->inscriptions()->with('structure')->get()->mapWithKeys(fn ($inscription): array => [$inscription->agent_id => $inscription->structure->code]);

        $lignes = $scrutin->candidates()->with('agent')
            ->join('agents', 'agents.id', '=', 'candidates.agent_id')
            ->orderBy('agents.nom')->orderBy('agents.prenoms')->orderBy('agents.matricule')
            ->select('candidates.*')
            ->get()
            ->map(fn ($candidate): array => [
                $candidate->agent->matricule, $candidate->agent->nom, $candidate->agent->prenoms,
                $structures[$candidate->agent_id] ?? '', $candidate->origine->libelle(), $candidate->statut->libelle(),
            ])
            ->all();

        return ['entete' => ['Matricule', 'Nom', 'Prénoms', 'Structure', 'Origine', 'Statut'], 'lignes' => $lignes];
    }

    /**
     * Résultats d'un scrutin, par rang.
     *
     * @return array{entete: list<string>, lignes: list<list<string|int|float>>}
     */
    public function resultats(Scrutin $scrutin): array
    {
        $lignes = $scrutin->candidates()->with('agent')->orderByRaw('rang nulls last')->orderBy('id')->get()
            ->map(fn ($candidate): array => [
                $candidate->rang ?? '', $candidate->agent->matricule, $candidate->agent->nomComplet(),
                $candidate->nb_voix ?? '', $candidate->pourcentage === null ? '' : (float) $candidate->pourcentage,
                $candidate->est_laureate ? 'Lauréate' : '', $candidate->statut->libelle(),
            ])
            ->all();

        return ['entete' => ['Rang', 'Matricule', 'Candidate', 'Voix', '%', 'Résultat', 'Statut'], 'lignes' => $lignes];
    }

    /**
     * Empreinte du contenu : SHA-256 des lignes, tronqué à 32 caractères.
     *
     * @param  list<list<string|int|float>>  $lignes
     */
    public function empreinte(array $lignes): string
    {
        return substr(hash('sha256', json_encode($lignes, JSON_UNESCAPED_UNICODE)), 0, 32);
    }
}
