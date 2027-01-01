<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Traits\AccessiblesClasses;
use App\Models\Classe;
use App\Models\ClasseDiscipline;
use App\Models\Enseignant;
use App\Models\Inscription;
use App\Models\NoteDiscipline;
use App\Models\User;
use App\Services\AnneeScolaire;
use App\Services\BaremeClassique;
use App\Services\SaisieNotesClassique;
use App\Services\TrimestresOuverts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Saisie des notes de l'ancien système (classique, §second système).
 *
 * Une grille = une classe, une matière, un trimestre, une séquence : une note
 * /20 par élève. Pendant classique de NoteModuleController.
 *
 * Périmètre : le backoffice (compte User) voit et saisit tout ; un enseignant
 * ne voit et ne saisit que les matières qui lui sont attribuées
 * (`classe_discipline.enseignant_id`). Le verrou de trimestre (TrimestresOuverts,
 * partagé avec l'APC) interdit la saisie à l'enseignant dans un trimestre fermé,
 * jamais à la Direction.
 */
class NoteDisciplineController extends Controller
{
    use AccessiblesClasses;

    /**
     * GET /api/notes-classiques?classe_id=&trimestre=&sequence=&classe_discipline_id=&annee=
     *
     * Sans `classe_discipline_id`, rend l'avancement de la classe pour le
     * trimestre. Avec, rend la grille d'une matière pour une séquence.
     */
    public function index(Request $request)
    {
        [$classe, $trimestre, $annee] = $this->contexte($request);

        if (! $request->filled('classe_discipline_id')) {
            return response()->json([
                ...SaisieNotesClassique::avancement($classe, $trimestre, $annee, $this->perimetre($request->user())),
                'trimestre_ouvert' => TrimestresOuverts::estOuvert($annee, $trimestre),
            ]);
        }

        $sequence = $this->sequence($request);
        $matiere = $this->matiereSaisissable($classe, $request->integer('classe_discipline_id'));
        $this->autorise($request, $matiere);

        return response()->json(SaisieNotesClassique::grille($classe, $matiere, $trimestre, $sequence, $annee));
    }

    /**
     * PUT /api/notes-classiques/bulk
     *
     * Enregistre la grille d'une matière pour une séquence. Une note dont la
     * valeur et l'appréciation sont vides est supprimée (comme en APC).
     */
    public function bulk(Request $request)
    {
        [$classe, $trimestre, $annee] = $this->contexte($request);
        $sequence = $this->sequence($request);

        $data = $request->validate([
            'classe_discipline_id' => ['required', 'integer'],
            'notes' => ['required', 'array'],
            'notes.*.inscription_id' => ['required', 'integer', 'distinct'],
            'notes.*.note' => ['nullable', 'numeric', 'min:0', 'max:'.BaremeClassique::NOTE_MAXIMALE],
            'notes.*.appreciation' => ['nullable', 'string', 'max:255'],
        ]);

        $matiere = $this->matiereSaisissable($classe, $data['classe_discipline_id']);
        $this->autorise($request, $matiere);

        if ($request->user() instanceof Enseignant
            && ! TrimestresOuverts::estOuvert($annee, $trimestre)) {
            throw ValidationException::withMessages([
                'trimestre' => "Le trimestre {$trimestre} est fermé : la saisie des notes n'y est pas autorisée.",
            ]);
        }

        $recevables = Inscription::activesDe($classe->id, $annee)->pluck('id')->all();
        $intrus = array_values(array_diff(array_column($data['notes'], 'inscription_id'), $recevables));
        if ($intrus !== []) {
            throw ValidationException::withMessages([
                'notes' => 'Élèves hors de la classe pour cette année : '.implode(', ', $intrus).'.',
            ]);
        }

        $verrouillees = NoteDiscipline::where('classe_discipline_id', $matiere->id)
            ->where('trimestre', $trimestre)
            ->where('sequence', $sequence)
            ->whereNotNull('verrouillee_at')
            ->whereIn('inscription_id', array_column($data['notes'], 'inscription_id'))
            ->pluck('inscription_id')
            ->all();
        if ($verrouillees !== []) {
            throw ValidationException::withMessages([
                'notes' => count($verrouillees).' note(s) ont servi à un bulletin validé et sont verrouillées. '
                    .'Déverrouillez le bulletin avant de les modifier.',
            ]);
        }

        $utilisateur = $request->user();
        $auteur = [
            'saisie_par' => $utilisateur instanceof User ? $utilisateur->id : null,
            'saisie_par_enseignant_id' => $utilisateur instanceof Enseignant ? $utilisateur->id : null,
        ];

        $bilan = DB::transaction(function () use ($data, $matiere, $trimestre, $sequence, $auteur) {
            $enregistrees = 0;
            $effacees = 0;

            foreach ($data['notes'] as $saisie) {
                $cle = [
                    'inscription_id' => $saisie['inscription_id'],
                    'classe_discipline_id' => $matiere->id,
                    'trimestre' => $trimestre,
                    'sequence' => $sequence,
                ];

                $appreciation = trim((string) ($saisie['appreciation'] ?? ''));
                if (($saisie['note'] ?? null) === null && $appreciation === '') {
                    $effacees += NoteDiscipline::where($cle)->delete();

                    continue;
                }

                NoteDiscipline::updateOrCreate($cle, [
                    'note' => $saisie['note'] ?? null,
                    'appreciation' => $appreciation === '' ? null : $appreciation,
                    ...$auteur,
                ]);
                $enregistrees++;
            }

            return ['enregistrees' => $enregistrees, 'effacees' => $effacees];
        });

        return response()->json([
            ...SaisieNotesClassique::grille($classe, $matiere, $trimestre, $sequence, $annee),
            'bilan' => $bilan,
        ]);
    }

    /** GET /api/notes-classiques/avancement?classe_id=&trimestre=&annee= */
    public function avancement(Request $request)
    {
        [$classe, $trimestre, $annee] = $this->contexte($request);

        return response()->json([
            ...SaisieNotesClassique::avancement($classe, $trimestre, $annee, $this->perimetre($request->user())),
            'trimestre_ouvert' => TrimestresOuverts::estOuvert($annee, $trimestre),
        ]);
    }

    /**
     * GET /api/notes-classiques/sequences?classe_id=&trimestre=&inscription_id=&annee=
     *
     * Moyennes et rangs par séquence. Réservé au backoffice (route) : elles
     * mêlent toutes les matières, y compris celles d'autres enseignants.
     */
    public function sequences(Request $request)
    {
        [$classe, $trimestre, $annee] = $this->contexte($request);
        $request->validate(['inscription_id' => ['nullable', 'integer']]);

        abort_unless(
            $classe->systeme_notation === Classe::SYSTEME_CLASSIQUE,
            422,
            "La classe {$classe->code} est en système APC : ses notes sont trimestrielles, sans séquences.",
        );

        $donnees = SaisieNotesClassique::moyennesSequences(
            $classe, $trimestre, $annee, $request->filled('inscription_id') ? $request->integer('inscription_id') : null,
        );
        abort_if($request->filled('inscription_id') && $donnees['eleves'] === [], 404, "Cet élève n'est pas inscrit dans cette classe.");

        return response()->json($donnees);
    }

    /**
     * Un enseignant ne lit ni ne saisit que ses matières. 403 plutôt que 404 :
     * la matière existe, elle est attribuée à quelqu'un d'autre.
     */
    private function autorise(Request $request, ClasseDiscipline $matiere): void
    {
        $user = $request->user();
        $autorise = $user instanceof User
            || ($user instanceof Enseignant && $matiere->enseignant_id === $user->id);

        abort_unless(
            $autorise,
            403,
            "Cette matière ne vous est pas attribuée : seuls l'enseignant chargé et l'administration en saisissent les notes.",
        );
    }

    /**
     * Filtre d'avancement selon le périmètre : `null` pour le backoffice (tout),
     * sinon un test « cette matière est-elle à moi ? ».
     */
    private function perimetre(mixed $user): ?callable
    {
        if ($user instanceof Enseignant) {
            return fn (ClasseDiscipline $matiere) => $matiere->enseignant_id === $user->id;
        }

        return null;
    }

    /** La matière visée, si elle est bien de cette classe. */
    private function matiereSaisissable(Classe $classe, int $classeDisciplineId): ClasseDiscipline
    {
        $matiere = ClasseDiscipline::with(['discipline:id,code,nom', 'enseignant:id,nom'])
            ->where('classe_id', $classe->id)
            ->find($classeDisciplineId);

        if ($matiere === null) {
            throw ValidationException::withMessages([
                'classe_discipline_id' => "Cette matière n'est pas attribuée à la classe {$classe->code}.",
            ]);
        }

        return $matiere;
    }

    /**
     * Classe, trimestre et année de la requête.
     *
     * @return array{0: Classe, 1: int, 2: string}
     */
    private function contexte(Request $request): array
    {
        $request->validate([
            'classe_id' => ['required', 'integer', 'exists:classes,id'],
            'trimestre' => ['required', 'integer', 'between:1,'.BaremeClassique::nombreTrimestres()],
            'annee' => ['nullable', 'string', 'max:'.AnneeScolaire::LONGUEUR_MAX],
        ]);

        $classe = Classe::findOrFail($request->integer('classe_id'));

        // Périmètre d'accréditation : un rôle restreint ne lit ni ne saisit les
        // notes d'une classe hors de son périmètre (voir NoteModuleController).
        $this->assertPeutAccederClasse($request->user(), $classe->id);

        return [
            $classe,
            $request->integer('trimestre'),
            AnneeScolaire::normalise($request->string('annee')->toString()) ?? AnneeScolaire::courante(),
        ];
    }

    private function sequence(Request $request): int
    {
        $request->validate([
            'sequence' => ['required', 'integer', 'between:1,'.BaremeClassique::nombreSequences()],
        ]);

        return $request->integer('sequence');
    }
}
