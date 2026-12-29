<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Traits\AccessiblesClasses;
use App\Models\Classe;
use App\Models\ClasseModule;
use App\Services\AnneeScolaire;
use App\Services\BaremeApc;
use App\Services\ReleveNotes;
use App\Services\SaisieNotes;
use App\Support\PerimetreNotes;
use Illuminate\Http\Request;

/**
 * Relevé de notes annuel en PDF, vierge ou rempli (voir ReleveNotes).
 *
 * GET /api/notes/releve?classe_id=&annee=&classe_module_id=&vierge=1
 *
 * Avec `classe_module_id`, un module ; sans, tous les modules programmés dans
 * l'année que le demandeur peut voir — pour un enseignant, ses modules de la
 * classe, une page chacun.
 */
class ReleveNotesController extends Controller
{
    use AccessiblesClasses;

    public function __invoke(Request $request)
    {
        $request->validate([
            'classe_id' => ['required', 'integer', 'exists:classes,id'],
            'annee' => ['nullable', 'string', 'max:'.AnneeScolaire::LONGUEUR_MAX],
            'classe_module_id' => ['nullable', 'integer'],
            'vierge' => ['nullable', 'boolean'],
            'sans_module' => ['nullable', 'boolean'],
        ]);

        $classe = Classe::findOrFail($request->integer('classe_id'));

        // Périmètre d'accréditation : un rôle restreint n'édite les relevés que
        // des classes de son périmètre (voir NoteModuleController).
        $this->assertPeutAccederClasse($request->user(), $classe->id);

        $annee = AnneeScolaire::normalise($request->string('annee')->toString()) ?? AnneeScolaire::courante();
        $vierge = $request->boolean('vierge');
        $principal = $request->user();

        // Modèle à compléter : une page vierge (module et enseignant à remplir
        // au stylo) avec la seule liste des élèves. Pas de module à désigner,
        // donc le périmètre se vérifie au niveau de la classe : backoffice, ou
        // enseignant qui y intervient sur au moins un module.
        if ($request->boolean('sans_module')) {
            abort_unless($this->intervientDansLaClasse($principal, $classe), 403,
                "Vous n'intervenez pas dans la classe {$classe->code}.");

            return ReleveNotes::pdf($classe, collect(), $annee, true, true)
                ->download(ReleveNotes::nomFichier($classe, null, $annee, true, true));
        }

        $ligne = null;

        if ($request->filled('classe_module_id')) {
            $ligne = ClasseModule::with(['module', 'enseignant:id,nom'])
                ->where('classe_id', $classe->id)
                ->find($request->integer('classe_module_id'));

            abort_if($ligne === null, 404, "Ce module n'est pas dans la maquette de la classe {$classe->code}.");
            abort_unless(PerimetreNotes::autorise($principal, $ligne), 403, 'Ce module ne vous est pas attribué.');

            $lignes = collect([$ligne]);
        } else {
            $lignes = collect(range(1, BaremeApc::nombreTrimestres()))
                ->flatMap(fn (int $trimestre) => SaisieNotes::modulesSaisissables($classe, $trimestre))
                ->unique('id')
                ->values();
            $lignes = PerimetreNotes::filtre($principal, $lignes);
        }

        if ($lignes->isEmpty()) {
            return response()->json([
                'message' => "Aucun module à imprimer pour la classe {$classe->code} durant cette année scolaire.",
            ], 422);
        }

        return ReleveNotes::pdf($classe, $lignes, $annee, $vierge)
            ->download(ReleveNotes::nomFichier($classe, $ligne, $annee, $vierge));
    }

    /**
     * Le demandeur a-t-il un stake sur la classe : backoffice (voit tout) ou
     * enseignant à qui au moins un module de la classe est attribué, un
     * trimestre quelconque.
     */
    private function intervientDansLaClasse(mixed $principal, Classe $classe): bool
    {
        if (PerimetreNotes::voitTout($principal)) {
            return true;
        }

        $modules = collect(range(1, BaremeApc::nombreTrimestres()))
            ->flatMap(fn (int $trimestre) => SaisieNotes::modulesSaisissables($classe, $trimestre))
            ->unique('id')
            ->values();

        return PerimetreNotes::filtre($principal, $modules)->isNotEmpty();
    }
}
