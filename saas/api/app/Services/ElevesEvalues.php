<?php

namespace App\Services;

use App\Models\Classe;
use App\Models\Inscription;

/**
 * Élèves évalués et élèves au-dessus du seuil, par classe et par sexe.
 *
 * Chaque élève compte **une seule fois**, sur sa moyenne générale, quel que
 * soit le nombre de matières où il est noté. Un élève n'étant actif que dans
 * une classe, ces comptes s'additionnent par spécialité, cycle ou section.
 * Mêmes règles que les statistiques de résultats.
 */
class ElevesEvalues
{
    /**
     * @param  array<int, int>|null  $classeIds  null = toutes les classes
     * @return array<int, array{classe_id:int, eleves:array{f:int,g:int,t:int}, reussite:array{f:int,g:int,t:int}}>
     */
    public static function parClasse(string $annee, int $trimestre, ?array $classeIds): array
    {
        $moyennes = MoyennesEleves::generales($annee, $trimestre, $classeIds);
        $seuilClassique = BaremeClassique::seuilReussite();
        $seuilApc = BaremeApc::seuilReussite() * MoyennesEleves::APC_VERS_20;

        $out = [];
        Inscription::query()
            ->with(['eleve:id,sexe', 'classe:id,systeme_notation'])
            ->where('annee_scolaire', $annee)
            ->where('actif', true)
            ->when($classeIds !== null, fn ($q) => $q->whereIn('classe_id', $classeIds))
            ->get(['id', 'eleve_id', 'classe_id'])
            ->each(function (Inscription $i) use (&$out, $moyennes, $seuilApc, $seuilClassique) {
                $moyenne = $moyennes[$i->id] ?? null;
                if ($moyenne === null) {
                    return;
                }

                $out[$i->classe_id] ??= [
                    'classe_id' => $i->classe_id,
                    'eleves' => ['f' => 0, 'g' => 0, 't' => 0],
                    'reussite' => ['f' => 0, 'g' => 0, 't' => 0],
                ];
                $seuil = $i->classe?->systeme_notation === Classe::SYSTEME_APC ? $seuilApc : $seuilClassique;
                $blocs = $moyenne >= $seuil ? ['eleves', 'reussite'] : ['eleves'];
                foreach ($blocs as $bloc) {
                    $out[$i->classe_id][$bloc][$i->eleve?->sexe === 'F' ? 'f' : 'g']++;
                    $out[$i->classe_id][$bloc]['t']++;
                }
            });

        return array_values($out);
    }
}
