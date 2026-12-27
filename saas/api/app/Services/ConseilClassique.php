<?php

namespace App\Services;

use App\Models\BulletinClassique;
use App\Models\Classe;
use App\Models\Inscription;
use App\Models\NoteDiscipline;
use App\Support\Audit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Conseil de classe de l'ancien système (classique). Pendant de ConseilClasse
 * (APC) : le calcul propose, le conseil dispose, la validation fige et
 * verrouille les notes.
 */
class ConseilClassique
{
    /** @return array<string, mixed> */
    public static function etat(Classe $classe, string $anneeScolaire, string $periode): array
    {
        ['type' => $type, 'trimestre' => $trimestre] = BulletinClassique::decoderPeriode($periode);

        $inscriptions = SaisieNotes::inscriptions($classe, $anneeScolaire);
        $bulletins = self::courants($classe, $anneeScolaire, $periode)->keyBy('inscription_id');
        $empreinte = $bulletins->isEmpty() ? null : CalculBulletinClassique::empreinte($classe, $anneeScolaire, $periode);

        $eleves = $inscriptions->map(fn (Inscription $i) => [
            'inscription_id' => $i->id,
            'matricule' => $i->eleve?->matricule,
            'matricule_national' => $i->eleve?->matricule_national,
            'nom_complet' => $i->eleve?->nom_complet,
            'statut_inscription' => $i->statut,
            'bulletin' => ($b = $bulletins->get($i->id)) ? self::resume($b) : null,
        ])
            ->sortBy(fn (array $e, int $i) => sprintf('%05d-%05d', $e['bulletin']['rang'] ?? 99999, $i))
            ->values();

        $premier = $bulletins->first();
        $statut = match (true) {
            $bulletins->isEmpty() => 'aucun',
            $bulletins->every(fn (BulletinClassique $b) => $b->estValide()) => BulletinClassique::STATUT_VALIDE,
            default => BulletinClassique::STATUT_BROUILLON,
        };

        return [
            'classe' => $classe->only(['id', 'code', 'nom', 'niveau']),
            'annee_scolaire' => $anneeScolaire,
            'periode' => $periode,
            'type' => $type,
            'trimestre' => $trimestre,
            'statut' => $statut,
            'a_jour' => $bulletins->isEmpty() || $bulletins->every(fn (BulletinClassique $b) => $b->empreinte === $empreinte),
            'genere_at' => $premier?->genere_at?->toIso8601String(),
            'valide_at' => $premier?->valide_at?->toIso8601String(),
            'effectif' => $inscriptions->count(),
            'effectif_classe' => $premier?->effectif_classe,
            'moyenne_classe' => $premier?->moyenne_classe,
            'moyenne_max' => $premier?->moyenne_max,
            'moyenne_min' => $premier?->moyenne_min,
            'obstacles' => $statut === BulletinClassique::STATUT_BROUILLON
                ? self::obstaclesValidation($classe, $anneeScolaire, $bulletins, $empreinte)
                : [],
            'avancement' => array_map(
                fn (int $t) => ['trimestre' => $t, 'prete' => SaisieNotesClassique::avancement($classe, $t, $anneeScolaire)['prete']],
                CalculBulletinClassique::trimestres($periode),
            ),
            'decisions_possibles' => array_map(
                fn (string $d) => ['valeur' => $d, 'libelle' => BaremeClassique::libelleDecision($d)],
                BulletinClassique::decisionsDuType($type),
            ),
            'eleves' => $eleves->all(),
            'versions_remplacees' => BulletinClassique::duConseil($classe->id, $anneeScolaire, $periode)
                ->whereNotNull('remplace_at')->count(),
        ];
    }

    /**
     * Régénère le brouillon des bulletins quand il est absent ou périmé, pour
     * que le conseil affiche TOUJOURS des valeurs à jour sans action manuelle
     * (plus de bouton « Calculer »). Ne touche jamais à un conseil validé (il
     * est figé jusqu'à réouverture) et l'éditorial (décision, observation,
     * conduite) est préservé par `generer`.
     */
    public static function assurerAJour(Classe $classe, string $anneeScolaire, string $periode, ?int $auteurId): void
    {
        $bulletins = self::courants($classe, $anneeScolaire, $periode);

        if ($bulletins->isNotEmpty() && $bulletins->every(fn (BulletinClassique $b) => $b->estValide())) {
            return;
        }

        $empreinte = $bulletins->isEmpty() ? null : CalculBulletinClassique::empreinte($classe, $anneeScolaire, $periode);
        $aJour = $bulletins->isNotEmpty()
            && $bulletins->every(fn (BulletinClassique $b) => $b->empreinte === $empreinte)
            && $bulletins->count() >= SaisieNotes::inscriptions($classe, $anneeScolaire)->count();

        if (! $aJour) {
            CalculBulletinClassique::generer($classe, $anneeScolaire, $periode, $auteurId);
        }
    }

    /**
     * Décision, observation et conduite du conseil sur un bulletin.
     *
     * @param  array<string, mixed>  $valeurs
     */
    public static function modifier(BulletinClassique $bulletin, array $valeurs, ?int $auteurId): BulletinClassique
    {
        if ($bulletin->remplace_at !== null || $bulletin->estValide()) {
            throw ValidationException::withMessages([
                'bulletin' => 'Ce bulletin est validé ou remplacé : rouvrez le conseil pour le modifier.',
            ]);
        }

        if (array_key_exists('decision', $valeurs)) {
            $decision = $valeurs['decision'];
            if ($decision !== null && ! in_array($decision, $bulletin->decisionsPossibles(), true)) {
                throw ValidationException::withMessages([
                    'decision' => 'Décision inconnue pour un bulletin '.($bulletin->estAnnuel() ? 'annuel' : 'trimestriel').'.',
                ]);
            }
            $choix = $decision === $bulletin->decision_proposee ? null : $decision;
            if ($choix !== $bulletin->decision_conseil) {
                $bulletin->fill([
                    'decision_conseil' => $choix,
                    'decision_conseil_par' => $choix === null ? null : $auteurId,
                    'decision_conseil_at' => $choix === null ? null : now(),
                ]);
            }
        }

        if (array_key_exists('observation', $valeurs)) {
            $observation = trim((string) $valeurs['observation']);
            $bulletin->observation = $observation === '' ? null : $observation;
        }

        foreach (['absences_non_justifiees', 'absences_justifiees'] as $champ) {
            if (array_key_exists($champ, $valeurs)) {
                $valeur = $valeurs[$champ];
                $bulletin->{$champ} = ($valeur === null || $valeur === '') ? null : max(0, (int) $valeur);
            }
        }

        if (array_key_exists('sanctions', $valeurs)) {
            $sanctions = trim((string) $valeurs['sanctions']);
            $bulletin->sanctions = $sanctions === '' ? null : $sanctions;
        }

        $bulletin->save();

        return $bulletin;
    }

    /** @return Collection<int, BulletinClassique> */
    public static function valider(Classe $classe, string $anneeScolaire, string $periode, ?int $auteurId): Collection
    {
        // La saisie pouvant avoir évolué depuis l'ouverture de l'écran, on fige
        // toujours un instantané à jour (il n'y a plus de « Recalculer »).
        self::assurerAJour($classe, $anneeScolaire, $periode, $auteurId);

        $bulletins = self::courants($classe, $anneeScolaire, $periode);

        if ($bulletins->isNotEmpty() && $bulletins->every(fn (BulletinClassique $b) => $b->estValide())) {
            throw ValidationException::withMessages(['periode' => 'Ces bulletins sont déjà validés.']);
        }

        $empreinte = $bulletins->isEmpty() ? null : CalculBulletinClassique::empreinte($classe, $anneeScolaire, $periode);
        $obstacles = self::obstaclesValidation($classe, $anneeScolaire, $bulletins, $empreinte);
        if ($obstacles !== []) {
            throw ValidationException::withMessages(['periode' => $obstacles]);
        }

        return DB::transaction(function () use ($classe, $anneeScolaire, $periode, $bulletins, $auteurId) {
            $maintenant = now();
            foreach ($bulletins as $bulletin) {
                $bulletin->update([
                    'statut' => BulletinClassique::STATUT_VALIDE,
                    'valide_at' => $maintenant,
                    'valide_par' => $auteurId,
                ]);
            }

            self::synchroniserVerrous($classe, $anneeScolaire);

            Audit::enregistrer('conseil_classique.valide', $classe, [], [
                'annee_scolaire' => $anneeScolaire, 'periode' => $periode, 'bulletins' => $bulletins->count(),
            ]);

            return $bulletins;
        });
    }

    public static function rouvrir(Classe $classe, string $anneeScolaire, string $periode, string $motif, ?int $auteurId): int
    {
        $bulletins = self::courants($classe, $anneeScolaire, $periode)->filter(fn (BulletinClassique $b) => $b->estValide());

        if ($bulletins->isEmpty()) {
            throw ValidationException::withMessages(['periode' => 'Aucun bulletin validé à rouvrir pour cette période.']);
        }

        if ($periode !== BulletinClassique::PERIODE_ANNUELLE && self::annuelValide($classe, $anneeScolaire)) {
            throw ValidationException::withMessages([
                'periode' => "Le bulletin annuel de la classe est validé et repose sur ces notes : rouvrez-le d'abord.",
            ]);
        }

        DB::transaction(function () use ($classe, $anneeScolaire, $periode, $bulletins, $motif, $auteurId) {
            $maintenant = now();
            foreach ($bulletins as $bulletin) {
                $bulletin->update([
                    'remplace_at' => $maintenant, 'remplace_par' => $auteurId, 'motif_reouverture' => $motif,
                ]);
            }

            self::synchroniserVerrous($classe, $anneeScolaire);

            Audit::enregistrer('conseil_classique.rouvert', $classe, [], [
                'annee_scolaire' => $anneeScolaire, 'periode' => $periode,
                'bulletins' => $bulletins->count(), 'motif' => $motif,
            ]);
        });

        return $bulletins->count();
    }

    /**
     * Pose ou retire les verrous des notes de la classe pour une année, d'après
     * les bulletins classiques validés en vigueur (une note tenue par un
     * bulletin validé ne se modifie plus sans réouverture).
     */
    public static function synchroniserVerrous(Classe $classe, string $anneeScolaire): void
    {
        $periodes = BulletinClassique::query()
            ->where('classe_id', $classe->id)
            ->where('annee_scolaire', $anneeScolaire)
            ->courants()
            ->where('statut', '!=', BulletinClassique::STATUT_BROUILLON)
            ->distinct()->pluck('periode');

        $trimestres = $periodes
            ->flatMap(fn (string $p) => CalculBulletinClassique::trimestres($p))
            ->unique()->values()->all();

        $notes = NoteDiscipline::query()
            ->whereIn('classe_discipline_id', $classe->matieres()->select('id'))
            ->whereIn('inscription_id', Inscription::where('annee_scolaire', $anneeScolaire)->select('id'));

        (clone $notes)->whereIn('trimestre', $trimestres)->whereNull('verrouillee_at')->update(['verrouillee_at' => now()]);
        (clone $notes)->whereNotIn('trimestre', $trimestres)->whereNotNull('verrouillee_at')->update(['verrouillee_at' => null]);
    }

    /**
     * @param  Collection<int, BulletinClassique>  $bulletins
     * @return array<int, string>
     */
    private static function obstaclesValidation(Classe $classe, string $anneeScolaire, Collection $bulletins, ?string $empreinte): array
    {
        if ($bulletins->isEmpty()) {
            return ['Les bulletins n\'ont pas encore été calculés.'];
        }

        $obstacles = [];

        if ($bulletins->contains(fn (BulletinClassique $b) => $b->empreinte !== $empreinte)) {
            $obstacles[] = 'Des notes, les coefficients ou le barème ont changé depuis le calcul : recalculez les bulletins.';
        }

        $incomplets = $bulletins->filter(fn (BulletinClassique $b) => ! $b->estComplet());
        if ($incomplets->isNotEmpty()) {
            $noms = $incomplets->take(5)->map(fn (BulletinClassique $b) => $b->inscription?->eleve?->nom_complet ?? "#{$b->inscription_id}");
            $obstacles[] = $incomplets->count().' bulletin(s) incomplet(s) — '.$noms->implode(', ')
                .($incomplets->count() > 5 ? '…' : '').'. Toutes les matières doivent être notées.';
        }

        $sansBulletin = SaisieNotes::inscriptions($classe, $anneeScolaire)->pluck('id')
            ->diff($bulletins->pluck('inscription_id'));
        if ($sansBulletin->isNotEmpty()) {
            $obstacles[] = $sansBulletin->count().' élève(s) sans bulletin : recalculez les bulletins.';
        }

        return $obstacles;
    }

    /** @return Collection<int, BulletinClassique> */
    public static function courants(Classe $classe, string $anneeScolaire, string $periode): Collection
    {
        return BulletinClassique::duConseil($classe->id, $anneeScolaire, $periode)
            ->courants()->with(['inscription.eleve', 'lignes'])->get();
    }

    private static function annuelValide(Classe $classe, string $anneeScolaire): bool
    {
        return BulletinClassique::duConseil($classe->id, $anneeScolaire, BulletinClassique::PERIODE_ANNUELLE)
            ->courants()->where('statut', '!=', BulletinClassique::STATUT_BROUILLON)->exists();
    }

    /** @return array<string, mixed> */
    public static function resume(BulletinClassique $b): array
    {
        return [
            'id' => $b->id,
            'version' => $b->version,
            'statut' => $b->statut,
            'moyenne_generale' => $b->moyenne_generale,
            'total_points' => $b->total_points,
            'total_coefficients' => $b->total_coefficients,
            'mention' => $b->mention,
            'notes_manquantes' => $b->notes_manquantes,
            'rang' => $b->rang,
            'ex_aequo' => $b->ex_aequo,
            'decision_proposee' => $b->decision_proposee,
            'decision_conseil' => $b->decision_conseil,
            'decision' => $b->decisionRetenue(),
            'decision_libelle' => BaremeClassique::libelleDecision($b->decisionRetenue()),
            'decision_conseil_at' => $b->decision_conseil_at?->toIso8601String(),
            'observation' => $b->observation,
            'absences_non_justifiees' => $b->absences_non_justifiees,
            'absences_justifiees' => $b->absences_justifiees,
            'sanctions' => $b->sanctions,
        ];
    }
}
