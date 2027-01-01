<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Traits\AccessiblesClasses;
use App\Models\BulletinClassique;
use App\Models\Classe;
use App\Models\User;
use App\Services\AnneeScolaire;
use App\Services\BaremeClassique;
use App\Services\CalculBulletinClassique;
use App\Services\ConseilClassique;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Conseil de classe de l'ancien système (classique) : état, génération (gel),
 * décision/observation par bulletin, validation, réouverture, et PDF figé.
 * Pendant de ConseilClasseController (APC).
 */
class ConseilClassiqueController extends Controller
{
    use AccessiblesClasses;

    /** GET /api/conseil-classique?classe_id=&periode=&annee= */
    public function index(Request $request)
    {
        [$classe, $periode, $annee] = $this->contexte($request);

        // Calcul automatique : le brouillon est régénéré s'il est périmé, pour
        // que l'écran soit toujours à jour sans bouton « Calculer ». Réservé aux
        // administrateurs (qui conduisent le conseil) : un enseignant en lecture
        // ne doit rien générer, comme pour l'action `generer` (backoffice).
        if ($request->user() instanceof User) {
            ConseilClassique::assurerAJour($classe, $annee, $periode, $request->user()->id);
        }

        return response()->json(ConseilClassique::etat($classe, $annee, $periode));
    }

    /** POST /api/conseil-classique/generer */
    public function generer(Request $request)
    {
        [$classe, $periode, $annee] = $this->contexte($request);

        CalculBulletinClassique::generer($classe, $annee, $periode, $request->user()?->id);

        return response()->json(ConseilClassique::etat($classe, $annee, $periode));
    }

    /** POST /api/conseil-classique/valider */
    public function valider(Request $request)
    {
        [$classe, $periode, $annee] = $this->contexte($request);

        ConseilClassique::valider($classe, $annee, $periode, $request->user()?->id);

        return response()->json(ConseilClassique::etat($classe, $annee, $periode));
    }

    /** POST /api/conseil-classique/rouvrir */
    public function rouvrir(Request $request)
    {
        [$classe, $periode, $annee] = $this->contexte($request);
        $motif = $request->validate(['motif' => ['required', 'string', 'min:3', 'max:255']])['motif'];

        ConseilClassique::rouvrir($classe, $annee, $periode, $motif, $request->user()?->id);

        return response()->json(ConseilClassique::etat($classe, $annee, $periode));
    }

    /** GET /api/conseil-classique/donnees?classe_id=&periode=&annee= — données des bulletins figés. */
    public function donnees(Request $request)
    {
        return response()->json($this->donneesImpression($request));
    }

    /** GET /api/conseil-classique/pdf?classe_id=&periode=&annee= — bulletins figés. */
    public function pdf(Request $request)
    {
        $donnees = $this->donneesImpression($request);

        return Pdf::loadView('pdf.bulletin-classique', ['donnees' => $donnees])
            ->setPaper('a4', 'portrait')
            ->download("bulletins-{$donnees['classe']['code']}-{$donnees['periode']}-".str_replace('/', '-', $donnees['annee_scolaire']).'.pdf');
    }

    /** @return array<string, mixed> */
    private function donneesImpression(Request $request): array
    {
        [$classe, $periode, $annee] = $this->contexte($request);

        $bulletins = ConseilClassique::courants($classe, $annee, $periode)
            ->sortBy(fn (BulletinClassique $b) => sprintf('%05d', $b->rang ?? 99999))->values();

        if ($bulletins->isEmpty()) {
            throw ValidationException::withMessages([
                'periode' => 'Aucun bulletin figé pour cette période : générez-les d\'abord depuis le conseil.',
            ]);
        }

        $donnees = CalculBulletinClassique::donneesImpressionFigee($classe, $periode, $annee, $bulletins);
        $trimestreCourant = $periode === CalculBulletinClassique::PERIODE_ANNUEL
            ? BaremeClassique::nombreTrimestres()
            : (int) $periode - 1;
        $donnees['historique'] = [];

        for ($trimestre = 1; $trimestre <= $trimestreCourant; $trimestre++) {
            $precedents = ConseilClassique::courants($classe, $annee, (string) $trimestre)
                ->sortBy(fn (BulletinClassique $b) => sprintf('%05d', $b->rang ?? 99999))
                ->values();

            if ($precedents->isNotEmpty()) {
                $donnees['historique'][(string) $trimestre] = CalculBulletinClassique::donneesImpressionFigee(
                    $classe,
                    (string) $trimestre,
                    $annee,
                    $precedents,
                )['bulletins'];
            }
        }

        return $donnees;
    }

    /** GET /api/bulletins-classiques/{bulletin} */
    public function show(Request $request, BulletinClassique $bulletin)
    {
        $this->assertPeutAccederClasse($request->user(), (int) $bulletin->classe_id);

        $bulletin->load('lignes');

        return response()->json([
            ...ConseilClassique::resume($bulletin),
            'lignes' => $bulletin->lignes,
        ]);
    }

    /** PUT /api/bulletins-classiques/{bulletin} — décision / observation / conduite. */
    public function update(Request $request, BulletinClassique $bulletin)
    {
        $this->assertPeutAccederClasse($request->user(), (int) $bulletin->classe_id);

        $data = $request->validate([
            'decision' => ['sometimes', 'nullable', 'string', 'max:50'],
            'observation' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'absences_non_justifiees' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:9999'],
            'absences_justifiees' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:9999'],
            'sanctions' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        $bulletin = ConseilClassique::modifier($bulletin, $data, $request->user()?->id);

        return response()->json(ConseilClassique::resume($bulletin));
    }

    /**
     * Classe, période et année de la requête (la classe doit être en classique).
     *
     * @return array{0: Classe, 1: string, 2: string}
     */
    private function contexte(Request $request): array
    {
        $periodes = array_map('strval', range(1, BaremeClassique::nombreTrimestres()));
        $periodes[] = CalculBulletinClassique::PERIODE_ANNUEL;

        $request->validate([
            'classe_id' => ['required', 'integer', 'exists:classes,id'],
            'periode' => ['required', Rule::in($periodes)],
            'annee' => ['nullable', 'string', 'max:'.AnneeScolaire::LONGUEUR_MAX],
        ]);

        $classe = Classe::findOrFail($request->integer('classe_id'));

        // Périmètre d'accréditation : un rôle restreint ne conduit le conseil
        // que des classes de son périmètre (voir NoteModuleController).
        $this->assertPeutAccederClasse($request->user(), $classe->id);

        abort_unless(
            $classe->systeme_notation === Classe::SYSTEME_CLASSIQUE,
            422,
            "La classe {$classe->code} n'est pas en système de notation classique.",
        );

        return [
            $classe,
            (string) $request->string('periode'),
            AnneeScolaire::normalise($request->string('annee')->toString()) ?? AnneeScolaire::courante(),
        ];
    }
}
