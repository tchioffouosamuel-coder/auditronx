<?php

namespace App\Services\Assistant;

use App\Models\Classe;
use App\Models\Enseignant;
use App\Models\User;
use App\Services\AnneeScolaire;
use App\Services\PerimetreEncadrement;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Transforme une demande de document en lien vers une route PDF existante.
 *
 * Le fichier n'est pas produit ici : l'interface le télécharge avec le jeton
 * de l'utilisateur, et la route vérifie ses droits comme d'habitude.
 */
class PreparateurDocument
{
    /** Type → ce qu'il exige. */
    public const TYPES = [
        'bulletins_classe' => ['classe_id', 'periode'],
        'emploi_classe' => ['classe_id'],
        'emploi_enseignant' => ['enseignant_id'],
        'retards_enseignant' => ['enseignant_id'],
        'resultats_pdf' => ['periode'],
        'palmares_pdf' => ['periode'],
    ];

    /**
     * @param  array<string, mixed>  $a
     * @return array{libelle: string, url: string, fichier: string}
     *
     * @throws InvalidArgumentException message destiné au modèle
     */
    public function preparer(User $user, array $a): array
    {
        $type = $a['type'] ?? '';
        foreach (self::TYPES[$type] ?? throw new InvalidArgumentException('Type de document inconnu.') as $champ) {
            if (blank($a[$champ] ?? null)) {
                throw new InvalidArgumentException("Le paramètre $champ est requis pour ce document.");
            }
        }

        $periode = (string) ($a['periode'] ?? '');
        $libellePeriode = $periode === 'annuel' ? 'année' : "trimestre $periode";
        $annee = array_filter(['annee' => AnneeScolaire::normalise($a['annee'] ?? null)]);

        if (in_array($type, ['resultats_pdf', 'palmares_pdf'], true)) {
            if ($periode === 'annuel') {
                throw new InvalidArgumentException('Ce document existe par trimestre seulement (1, 2 ou 3).');
            }
            [$chemin, $nom] = $type === 'resultats_pdf' ? ['/stats/resultats/export', 'Résultats'] : ['/stats/palmares/export', 'Palmarès'];

            return $this->lien("$nom — $libellePeriode", $chemin, ['format' => 'pdf', 'trimestre' => $periode, ...$annee]);
        }

        if (isset(array_flip(self::TYPES[$type])['classe_id'])) {
            $classe = PerimetreEncadrement::peutAccederClasse($user, (int) $a['classe_id']) ? Classe::find((int) $a['classe_id']) : null;
            $nom = $classe?->nom ?: $classe?->code;
            if (! $classe) {
                throw new InvalidArgumentException('Classe introuvable ou hors du périmètre de l’utilisateur.');
            }
            if ($type === 'emploi_classe') {
                return $this->lien("Emploi du temps — $nom", "/emplois/classe/{$classe->id}/pdf");
            }
            $base = $classe->systeme_notation === Classe::SYSTEME_CLASSIQUE ? '/bulletins-classiques' : '/bulletins';

            return $this->lien("Bulletins — $nom — $libellePeriode", "$base/classe/{$classe->id}/pdf", ['periode' => $periode, ...$annee]);
        }

        $accessibles = PerimetreEncadrement::enseignantIds($user);
        $id = (int) $a['enseignant_id'];
        $enseignant = $accessibles === null || in_array($id, $accessibles, true) ? Enseignant::find($id) : null;
        if (! $enseignant) {
            throw new InvalidArgumentException('Membre du personnel introuvable ou hors du périmètre de l’utilisateur.');
        }

        return $type === 'emploi_enseignant'
            ? $this->lien("Emploi du temps — {$enseignant->nom}", "/emplois/enseignant/$id/pdf")
            : $this->lien("Bilan des retards — {$enseignant->nom}", "/retards/bilan/$id", array_filter(['debut' => $a['debut'] ?? null, 'fin' => $a['fin'] ?? null]));
    }

    /**
     * @param  array<string, string>  $parametres
     * @return array{libelle: string, url: string, fichier: string}
     */
    private function lien(string $libelle, string $chemin, array $parametres = []): array
    {
        return [
            'libelle' => $libelle,
            'url' => $chemin.($parametres ? '?'.http_build_query($parametres) : ''),
            'fichier' => Str::slug($libelle).'.pdf',
        ];
    }
}
