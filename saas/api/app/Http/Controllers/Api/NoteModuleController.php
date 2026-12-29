<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Traits\AccessiblesClasses;
use App\Models\Classe;
use App\Models\ClasseModule;
use App\Models\Enseignant;
use App\Models\Inscription;
use App\Models\NoteModule;
use App\Models\User;
use App\Services\AnneeScolaire;
use App\Services\BaremeApc;
use App\Services\PerimetreEncadrement;
use App\Services\SaisieNotes;
use App\Services\TrimestresOuverts;
use App\Support\PerimetreNotes;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Saisie des notes (§bulletins APC).
 *
 * Une grille = une classe, un trimestre, un module. Les 40 lignes d'une classe
 * s'enregistrent en un envoi : une requête par case saisie rendrait l'écran
 * inutilisable sur les connexions qu'on trouve dans les établissements.
 *
 * Périmètre (voir PerimetreNotes) : le backoffice voit tout ; un enseignant
 * ne voit et ne saisit que les modules qui lui sont attribués.
 *
 * Un trimestre porte **deux évaluations** : la moyenne des UEA
 * (`moyenne_uea`, /60) et l'épreuve intégratrice (`note_integratrice`, /40).
 * Leur somme est la note sur 100, posée par le modèle à l'enregistrement.
 */
class NoteModuleController extends Controller
{
    use AccessiblesClasses;

    /**
     * GET /api/notes?classe_id=&trimestre=&classe_module_id=&annee=
     *
     * Sans `classe_module_id`, rend l'avancement de la classe : c'est l'écran
     * d'entrée, celui qui dit ce qu'il reste à remplir.
     */
    public function index(Request $request)
    {
        [$classe, $trimestre, $annee] = $this->contexte($request);

        if (! $request->filled('classe_module_id')) {
            return response()->json([
                ...SaisieNotes::avancement($classe, $trimestre, $annee, $request->user()),
                'trimestre_ouvert' => TrimestresOuverts::estOuvert($annee, $trimestre),
            ]);
        }

        $ligne = $this->ligneSaisissable($classe, $trimestre, $request->integer('classe_module_id'));
        $this->autorise($request, $ligne);

        return response()->json(SaisieNotes::grille($classe, $ligne, $trimestre, $annee));
    }

    /**
     * PUT /api/notes/bulk
     *
     * Enregistre la grille d'un module.
     *
     * Une note absente du corps n'est pas touchée ; une note dont les deux
     * évaluations sont vides est **supprimée** plutôt que laissée à null —
     * autrement une saisie effacée par erreur resterait indistinguable d'une
     * case jamais remplie dans les décomptes d'avancement.
     */
    public function bulk(Request $request)
    {
        [$classe, $trimestre, $annee] = $this->contexte($request);

        $repartition = BaremeApc::repartition();

        $data = $request->validate([
            'classe_module_id' => ['required', 'integer'],
            'notes' => ['required', 'array'],
            'notes.*.inscription_id' => ['required', 'integer', 'distinct'],
            'notes.*.moyenne_uea' => ['nullable', 'numeric', 'min:0', 'max:'.$repartition['uea']],
            'notes.*.note_integratrice' => ['nullable', 'numeric', 'min:0', 'max:'.$repartition['integratrice']],
            'notes.*.appreciation' => ['nullable', 'string', 'max:255'],
        ]);

        $ligne = $this->ligneSaisissable($classe, $trimestre, $data['classe_module_id']);
        $this->autorise($request, $ligne);

        // Trimestre fermé : la saisie est interdite à l'enseignant, pas à la
        // Direction (compte User) qui ouvre, ferme et corrige après coup. Placé
        // après `autorise` : « ce n'est pas votre module » (403) prime sur
        // « le trimestre est fermé ». Le verrou est côté serveur — griser un
        // champ à l'écran n'empêche pas un appel direct à l'API.
        if ($request->user() instanceof Enseignant
            && ! TrimestresOuverts::estOuvert($annee, $trimestre)) {
            throw ValidationException::withMessages([
                'trimestre' => "Le trimestre {$trimestre} est fermé : la saisie des notes n'y est pas autorisée.",
            ]);
        }

        // Les inscriptions recevables sont celles de la classe, pour l'année,
        // et actives : une note posée sur un élève d'une autre classe
        // n'apparaîtrait sur aucun bulletin et ne se retrouverait jamais.
        $recevables = Inscription::activesDe($classe->id, $annee)->pluck('id')->all();
        $intrus = array_values(array_diff(array_column($data['notes'], 'inscription_id'), $recevables));

        if ($intrus !== []) {
            throw ValidationException::withMessages([
                'notes' => 'Élèves hors de la classe pour cette année : '.implode(', ', $intrus).'.',
            ]);
        }

        $verrouillees = NoteModule::where('classe_module_id', $ligne->id)
            ->where('trimestre', $trimestre)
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

        $bilan = DB::transaction(function () use ($data, $ligne, $trimestre, $auteur) {
            $enregistrees = 0;
            $effacees = 0;

            foreach ($data['notes'] as $saisie) {
                $cle = [
                    'inscription_id' => $saisie['inscription_id'],
                    'classe_module_id' => $ligne->id,
                    'trimestre' => $trimestre,
                ];

                $vide = trim((string) ($saisie['appreciation'] ?? '')) === '';
                foreach (NoteModule::CHAMPS_EVALUATIONS as $champ) {
                    $vide = $vide && ($saisie[$champ] ?? null) === null;
                }

                if ($vide) {
                    $effacees += NoteModule::where($cle)->delete();

                    continue;
                }

                NoteModule::updateOrCreate($cle, [
                    'moyenne_uea' => $saisie['moyenne_uea'] ?? null,
                    'note_integratrice' => $saisie['note_integratrice'] ?? null,
                    'appreciation' => $this->appreciationUtile($saisie['appreciation'] ?? null),
                    ...$auteur,
                ]);
                $enregistrees++;
            }

            return ['enregistrees' => $enregistrees, 'effacees' => $effacees];
        });

        return response()->json([
            ...SaisieNotes::grille($classe, $ligne, $trimestre, $annee),
            'bilan' => $bilan,
        ]);
    }

    /** GET /api/notes/avancement?classe_id=&trimestre=&annee= */
    public function avancement(Request $request)
    {
        [$classe, $trimestre, $annee] = $this->contexte($request);

        return response()->json([
            ...SaisieNotes::avancement($classe, $trimestre, $annee, $request->user()),
            'trimestre_ouvert' => TrimestresOuverts::estOuvert($annee, $trimestre),
        ]);
    }

    /**
     * GET /api/notes/non-remplies/pdf?trimestre=&annee=
     *
     * Un tableau des modules **non remplis** au trimestre : enseignant,
     * matière, classe, avancement — pour relancer qui doit encore saisir.
     * Balaye toutes les classes dans le périmètre de l'utilisateur (le
     * backoffice voit tout, un rôle restreint ne voit que ses modules).
     */
    public function nonRempliesPdf(Request $request)
    {
        $request->validate([
            'trimestre' => ['required', 'integer', 'between:1,'.BaremeApc::nombreTrimestres()],
            'annee' => ['nullable', 'string', 'max:'.AnneeScolaire::LONGUEUR_MAX],
        ]);

        $trimestre = $request->integer('trimestre');
        $annee = AnneeScolaire::normalise($request->string('annee')->toString()) ?? AnneeScolaire::courante();

        // Balaye les classes du périmètre de l'utilisateur : `null` (accès
        // total, ancien périmètre texte) = toutes les classes.
        $classeIds = PerimetreEncadrement::classeIds($request->user());

        $lignes = [];
        foreach (Classe::when($classeIds !== null, fn ($q) => $q->whereIn('id', $classeIds))
            ->orderBy('code')->get() as $classe) {
            $avancement = SaisieNotes::avancement($classe, $trimestre, $annee, $request->user());
            foreach ($avancement['modules'] as $module) {
                if ($module['complet']) {
                    continue;
                }
                $lignes[] = [
                    'enseignant' => $module['enseignant'] ?: 'Non attribué',
                    'matiere' => trim(($module['code'] ? $module['code'].' · ' : '').($module['intitule'] ?? '')),
                    'classe' => $classe->code,
                    'saisies' => $module['saisies'],
                    'attendus' => $module['attendus'],
                ];
            }
        }

        // Par enseignant puis par classe : on remet à chacun sa liste.
        usort($lignes, fn (array $a, array $b) => [mb_strtolower($a['enseignant']), $a['classe']] <=> [mb_strtolower($b['enseignant']), $b['classe']]);

        $pdf = Pdf::loadView('pdf.notes-non-remplies', [
            'trimestre' => $trimestre,
            'annee' => AnneeScolaire::affichage($annee),
            'lignes' => $lignes,
        ])->setPaper('a4', 'portrait');

        return $pdf->download('notes-non-remplies-T'.$trimestre.'-'.str_replace('/', '-', $annee).'.pdf');
    }

    /**
     * Un enseignant ne lit ni ne saisit que ses modules.
     *
     * 403 plutôt que 404 : le module existe, il est attribué à quelqu'un
     * d'autre, et le message doit le dire.
     */
    private function autorise(Request $request, ClasseModule $ligne): void
    {
        abort_unless(
            PerimetreNotes::autorise($request->user(), $ligne),
            403,
            "Ce module ne vous est pas attribué : seuls l'enseignant du module et l'administration en saisissent les notes."
        );
    }

    /**
     * Une appréciation identique à celle que le barème produirait n'est pas
     * stockée : la garder figerait le texte d'un module dont la note change
     * ensuite, et ferait diverger le bulletin de sa propre mention.
     */
    private function appreciationUtile(?string $appreciation): ?string
    {
        $appreciation = trim((string) $appreciation);

        return $appreciation === '' ? null : $appreciation;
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
            'trimestre' => ['required', 'integer', 'between:1,'.BaremeApc::nombreTrimestres()],
            'annee' => ['nullable', 'string', 'max:'.AnneeScolaire::LONGUEUR_MAX],
        ]);

        $classe = Classe::findOrFail($request->integer('classe_id'));

        // Périmètre d'accréditation : un rôle restreint (censeur/animateur par
        // spécialité, surveillant général par classes) ne lit ni ne saisit les
        // notes d'une classe hors de son périmètre. Sans ce contrôle, le
        // `backoffice` seul laissait n'importe quel compte atteindre n'importe
        // quelle classe par son `classe_id`.
        $this->assertPeutAccederClasse($request->user(), $classe->id);

        return [
            $classe,
            $request->integer('trimestre'),
            AnneeScolaire::normalise($request->string('annee')->toString()) ?? AnneeScolaire::courante(),
        ];
    }

    /**
     * La ligne de maquette visée, si elle est bien de cette classe **et**
     * programmée à ce trimestre.
     *
     * Le second contrôle n'est pas une formalité : une note saisie sur un
     * module non programmé n'entrerait dans aucune moyenne annuelle, et
     * personne ne verrait qu'elle a été perdue.
     */
    private function ligneSaisissable(Classe $classe, int $trimestre, int $classeModuleId): ClasseModule
    {
        $ligne = ClasseModule::with(['module', 'enseignant:id,nom'])
            ->where('classe_id', $classe->id)
            ->find($classeModuleId);

        if ($ligne === null) {
            throw ValidationException::withMessages([
                'classe_module_id' => "Ce module n'est pas dans la maquette de la classe {$classe->code}.",
            ]);
        }

        if (! $ligne->estProgrammeAu($trimestre)) {
            $code = $ligne->module?->code ?? $ligne->module_id;
            throw ValidationException::withMessages([
                'classe_module_id' => "Le module « {$code} » n'est pas programmé au trimestre {$trimestre} : "
                    .'cochez ce trimestre sur la maquette de la classe avant d\'y saisir des notes.',
            ]);
        }

        return $ligne;
    }
}
