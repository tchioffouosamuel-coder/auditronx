<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Traits\AccessiblesClasses;
use App\Models\Classe;
use App\Models\Inscription;
use App\Services\AnneeScolaire;
use App\Services\BaremeClassique;
use App\Services\CalculBulletinClassique;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Bulletins de l'ancien système (classique), sur 20.
 *
 * Calcul à la volée (voir CalculBulletinClassique) : un aperçu JSON pour les
 * écrans, et le PDF — toute la classe, ou un élève. Pendant classique de
 * BulletinPdfController, en plus léger (pas de gel ni de conseil de classe pour
 * cette première livraison).
 */
class BulletinClassiqueController extends Controller
{
    use AccessiblesClasses;

    /** GET /api/bulletins-classiques/classe/{classe}/apercu?periode=&annee= */
    public function apercu(Request $request, Classe $classe)
    {
        [$periode, $annee] = $this->contexte($request, $classe);

        $donnees = CalculBulletinClassique::bulletinsClasse($classe, $annee, $periode);
        $trimestreCourant = $periode === CalculBulletinClassique::PERIODE_ANNUEL
            ? BaremeClassique::nombreTrimestres()
            : (int) $periode - 1;
        $donnees['historique'] = [];

        for ($trimestre = 1; $trimestre <= $trimestreCourant; $trimestre++) {
            $donnees['historique'][(string) $trimestre] = CalculBulletinClassique::bulletinsClasse(
                $classe,
                $annee,
                (string) $trimestre,
            )['bulletins'];
        }

        return response()->json($donnees);
    }

    /** GET /api/bulletins-classiques/classe/{classe}/pdf?periode=&annee= */
    public function pdfClasse(Request $request, Classe $classe)
    {
        [$periode, $annee] = $this->contexte($request, $classe);

        $donnees = CalculBulletinClassique::bulletinsClasse($classe, $annee, $periode);

        return $this->pdf($donnees, "bulletins-{$classe->code}-{$periode}-".str_replace('/', '-', $annee));
    }

    /** GET /api/bulletins-classiques/eleve/{inscription}/pdf?periode=&annee= */
    public function pdfEleve(Request $request, Inscription $inscription)
    {
        $classe = $inscription->classe;
        abort_unless($classe !== null, 404);
        [$periode, $annee] = $this->contexte($request, $classe);

        $donnees = CalculBulletinClassique::bulletinEleve($classe, $inscription->id, $annee, $periode);
        if ($donnees === null) {
            throw ValidationException::withMessages([
                'inscription' => "Cet élève n'a pas de bulletin pour cette période.",
            ]);
        }

        $nom = str_replace([' ', '/'], '-', (string) ($inscription->eleve?->nom_complet ?? $inscription->id));

        return $this->pdf($donnees, "bulletin-{$nom}-{$periode}");
    }

    /** @param array<string, mixed> $donnees */
    private function pdf(array $donnees, string $fichier)
    {
        return Pdf::loadView('pdf.bulletin-classique', ['donnees' => $donnees])
            ->setPaper('a4', 'portrait')
            ->download($fichier.'.pdf');
    }

    /**
     * Période et année de la requête, après avoir vérifié que la classe relève
     * bien du système classique.
     *
     * @return array{0: string, 1: string}
     */
    private function contexte(Request $request, Classe $classe): array
    {
        // Périmètre d'accréditation : un rôle restreint n'imprime les bulletins
        // que des classes de son périmètre (voir NoteModuleController).
        $this->assertPeutAccederClasse($request->user(), $classe->id);

        abort_unless(
            $classe->systeme_notation === Classe::SYSTEME_CLASSIQUE,
            422,
            "La classe {$classe->code} n'est pas en système de notation classique.",
        );

        $periodes = array_map('strval', range(1, BaremeClassique::nombreTrimestres()));
        $periodes[] = CalculBulletinClassique::PERIODE_ANNUEL;

        $request->validate([
            'periode' => ['required', Rule::in($periodes)],
            'annee' => ['nullable', 'string', 'max:'.AnneeScolaire::LONGUEUR_MAX],
        ]);

        return [
            (string) $request->string('periode'),
            AnneeScolaire::normalise($request->string('annee')->toString()) ?? AnneeScolaire::courante(),
        ];
    }
}
