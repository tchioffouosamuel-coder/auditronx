<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Traits\AccessibleEnseignants;
use App\Http\Controllers\Traits\AccessiblesDisciplines;
use App\Models\Discipline;
use App\Models\EmploiDuTemps;
use App\Models\Enseignant;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class EmploiDuTempsController extends Controller
{
    use AccessibleEnseignants, AccessiblesDisciplines;

    private const NOMS_JOURS = [
        1 => 'lundi',
        2 => 'mardi',
        3 => 'mercredi',
        4 => 'jeudi',
        5 => 'vendredi',
        6 => 'samedi',
        7 => 'dimanche',
    ];

    /**
     * GET /api/emplois/enseignant/{enseignant}/pdf
     *
     * L'emploi du temps individuel d'un enseignant en PDF : une grille jours ×
     * créneaux. Les créneaux sont ceux que porte réellement l'emploi du temps
     * de l'enseignant (pas la grille théorique de l'établissement), pour que le
     * document reste lisible quels que soient les horaires saisis.
     *
     * Même périmètre que la liste : un censeur n'exporte que les enseignants de
     * sa section.
     */
    public function enseignantPdf(Request $request, Enseignant $enseignant)
    {
        abort_unless(
            $this->enseignantsAccessibles($request->user())->whereKey($enseignant->id)->exists(),
            403,
            'Cet enseignant est hors de votre périmètre.',
        );

        $cours = EmploiDuTemps::with(['classe:id,code,nom', 'discipline:id,code,nom'])
            ->where('enseignant_id', $enseignant->id)
            ->orderBy('jour')->orderBy('heure_debut')->get();

        // Case : la classe (en gras) puis la matière. Le matricule, s'il existe,
        // s'affiche en clair sous le nom (pièce d'identité du document).
        return $this->rendrePdf(
            $enseignant->nom,
            $cours,
            fn (EmploiDuTemps $c) => [$c->classe?->code ?? '—', $c->discipline?->code ?? $c->discipline?->nom ?? ''],
            'emploi-du-temps-'.($enseignant->matricule ?: $enseignant->id),
            $enseignant->matricule ? 'Matricule : '.$enseignant->matricule : null,
        );
    }

    /**
     * GET /api/emplois/classe/{classe}/pdf — l'emploi du temps d'une classe en
     * PDF : chaque case porte la matière et l'enseignant.
     */
    public function classePdf(Request $request, \App\Models\Classe $classe)
    {
        // Périmètre d'accréditation : un rôle restreint n'exporte que l'emploi
        // du temps des classes de son périmètre.
        if ($request->user() instanceof User) {
            abort_unless(
                \App\Services\PerimetreEncadrement::peutAccederClasse($request->user(), $classe->id),
                403,
                'Cette classe est hors de votre périmètre.',
            );
        }

        $cours = EmploiDuTemps::with(['enseignant:id,nom', 'discipline:id,code,nom'])
            ->where('classe_id', $classe->id)
            ->orderBy('jour')->orderBy('heure_debut')->get();

        // Case : la matière (en gras) puis l'enseignant.
        return $this->rendrePdf(
            $classe->code.($classe->nom ? ' · '.$classe->nom : ''),
            $cours,
            fn (EmploiDuTemps $c) => [$c->discipline?->code ?? $c->discipline?->nom ?? '—', $c->enseignant?->nom ?? ''],
            'emploi-du-temps-'.$classe->code,
        );
    }

    /**
     * Grille jours × créneaux commune aux deux exports. `$cellule` rend, pour
     * un cours, la paire [ligne en gras, ligne secondaire] à afficher dans la
     * case — c'est tout ce qui distingue l'emploi du temps d'un enseignant de
     * celui d'une classe.
     *
     * @param  \Illuminate\Support\Collection<int, EmploiDuTemps>  $cours
     * @param  callable(EmploiDuTemps): array{0: string, 1: string}  $cellule
     */
    private function rendrePdf(string $sousTitre, $cours, callable $cellule, string $fichier, ?string $detail = null)
    {
        // Jours réellement occupés, à défaut la semaine lundi-vendredi.
        $jours = $cours->pluck('jour')->unique()->sort()->values();
        if ($jours->isEmpty()) {
            $jours = collect([1, 2, 3, 4, 5]);
        }

        // Créneaux horaires distincts, triés par heure de début.
        $creneaux = $cours
            ->map(fn (EmploiDuTemps $c) => ['debut' => $c->heure_debut, 'fin' => $c->heure_fin])
            ->unique(fn (array $c) => $c['debut'].'-'.$c['fin'])
            ->sortBy('debut')->values();

        // Grille indexée [jour][debut-fin] = séances de la case : plusieurs
        // quand elles se tiennent en parallèle (options, demi-classes).
        $grille = [];
        foreach ($cours as $c) {
            [$ligne1, $ligne2] = $cellule($c);
            $grille[$c->jour][$c->heure_debut.'-'.$c->heure_fin][] = [
                'ligne1' => $ligne1,
                'ligne2' => $ligne2,
                'salle' => $c->salle,
            ];
        }

        $pdf = Pdf::loadView('pdf.emploi-du-temps', [
            'sousTitre' => $sousTitre,
            'detail' => $detail,
            'jours' => $jours->map(fn ($j) => ['num' => $j, 'nom' => ucfirst(self::NOMS_JOURS[$j] ?? "jour {$j}")])->all(),
            'creneaux' => $creneaux,
            'grille' => $grille,
        ])->setPaper('a4', 'landscape');

        return $pdf->download("{$fichier}.pdf");
    }

    public function index(Request $request)
    {
        $query = EmploiDuTemps::with(['enseignant', 'classe', 'discipline'])
            ->when($request->query('enseignant_id'), fn ($q, $v) => $q->where('enseignant_id', $v))
            ->when($request->query('classe_id'), fn ($q, $v) => $q->where('classe_id', $v));

        // Un compte backoffice ne voit que les créneaux de son périmètre. Le
        // token `Enseignant` de l'app mobile n'a pas d'accréditation et lit son
        // propre emploi du temps, filtré en amont par `enseignant_id`.
        $auteur = $request->user();

        if ($auteur instanceof User) {
            $this->restreindreAuPerimetre($query, $auteur);
        }

        $perPage = min(max((int) $request->query('per_page', 50), 1), 500);

        return response()->json($query->orderBy('jour')->orderBy('heure_debut')->paginate($perPage));
    }

    /**
     * GET /api/emplois/conflits
     *
     * Créneaux qui se chevauchent deux à deux, avec les deux séances en
     * présence. `assertPasDeConflit` barre la route aux nouveaux conflits mais
     * reste muet sur les anciens : un import Excel, une modification des
     * horaires ou des données antérieures à ce contrôle laissent des
     * chevauchements en base, qu'aucun écran ne montrait. L'administrateur a
     * besoin de savoir quel cours, de quel enseignant et dans quelle classe
     * entre en collision pour trancher.
     */
    public function conflits(Request $request)
    {
        $query = EmploiDuTemps::with(['enseignant', 'classe', 'discipline']);

        $auteur = $request->user();

        if ($auteur instanceof User) {
            $this->restreindreAuPerimetre($query, $auteur);
        }

        $creneaux = $query->orderBy('jour')->orderBy('heure_debut')->get();
        $conflits = [];

        // Comparaison deux à deux à l'intérieur d'un même jour. L'effectif
        // d'un établissement se compte en milliers de créneaux au plus : une
        // requête SQL d'auto-jointure ne gagnerait rien et rendrait le
        // regroupement par motif (enseignant / classe) illisible.
        foreach ($creneaux->groupBy('jour') as $jour => $duJour) {
            $liste = $duJour->values();

            for ($i = 0; $i < $liste->count(); $i++) {
                for ($j = $i + 1; $j < $liste->count(); $j++) {
                    $a = $liste[$i];
                    $b = $liste[$j];

                    if ($a->heure_debut >= $b->heure_fin || $a->heure_fin <= $b->heure_debut) {
                        continue;
                    }

                    // Tronc commun : le même enseignant assure la même matière,
                    // au même horaire exact, pour plusieurs classes à la fois.
                    // Ce n'est pas un conflit mais un cours partagé.
                    if ($this->estTroncCommun($a, $b)) {
                        continue;
                    }

                    $motifs = [];

                    if ((int) $a->enseignant_id === (int) $b->enseignant_id) {
                        $motifs[] = 'enseignant';
                    }

                    if ((int) $a->classe_id === (int) $b->classe_id) {
                        $motifs[] = 'classe';
                    }

                    if ($motifs === []) {
                        continue;
                    }

                    $conflits[] = [
                        'jour' => (int) $jour,
                        'motifs' => $motifs,
                        'heure_debut' => max((string) $a->heure_debut, (string) $b->heure_debut),
                        'heure_fin' => min((string) $a->heure_fin, (string) $b->heure_fin),
                        'a' => $a,
                        'b' => $b,
                    ];
                }
            }
        }

        return response()->json(['data' => $conflits]);
    }

    /**
     * Restreint une requête de séances au périmètre d'un compte backoffice.
     *
     * Le périmètre d'une accréditation structurée est défini par ses
     * **classes/spécialités** : c'est donc `classe_id` qui tranche. Sans ce
     * filtre, la vue « Par classe » laissait fuiter des classes hors périmètre,
     * car le seul filtre enseignant/discipline laisse passer les matières
     * transversales (visibles par tous) et toutes les séances d'un enseignant
     * dès qu'il touche une seule classe du périmètre.
     *
     * On conserve le filtre enseignant/discipline : en mode texte (historique),
     * les classes n'ont pas de section — `classeIds` vaut alors `null` et seul
     * ce filtre porte le périmètre. En mode structuré il ne sur-restreint pas :
     * tout enseignant/matière d'une classe accessible est déjà « accessible ».
     */
    private function restreindreAuPerimetre($query, User $auteur): void
    {
        $classeIds = \App\Services\PerimetreEncadrement::classeIds($auteur);

        if ($classeIds !== null) {
            $query->whereIn('classe_id', $classeIds);
        }

        $query->whereIn('enseignant_id', $this->enseignantsAccessibles($auteur)->select('id'))
            ->whereIn('discipline_id', $this->disciplinesAccessibles($auteur)->select('id'));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $this->assertPerimetre($request, $data);
        $this->assertPasDeConflit($data);

        return response()->json(EmploiDuTemps::create($data), 201);
    }

    public function show(EmploiDuTemps $emploiDuTemp)
    {
        return response()->json($emploiDuTemp->load('enseignant', 'classe', 'discipline'));
    }

    public function update(Request $request, EmploiDuTemps $emploiDuTemp)
    {
        $data = $this->validated($request, $emploiDuTemp->id);
        $this->assertPerimetre($request, $data + [
            'enseignant_id' => $emploiDuTemp->enseignant_id,
            'discipline_id' => $emploiDuTemp->discipline_id,
        ]);
        $this->assertPasDeConflit($data, $emploiDuTemp->id);

        $emploiDuTemp->update($data);

        return response()->json($emploiDuTemp);
    }

    public function destroy(Request $request, EmploiDuTemps $emploiDuTemp)
    {
        $this->assertPerimetre($request, [
            'enseignant_id' => $emploiDuTemp->enseignant_id,
            'discipline_id' => $emploiDuTemp->discipline_id,
        ]);

        $emploiDuTemp->delete();

        return response()->json(status: 204);
    }

    /**
     * Un créneau rattache une matière à un enseignant : l'accréditation doit
     * couvrir les deux. Sans ce contrôle, un censeur d'une section pouvait
     * attribuer n'importe quelle matière — y compris celles d'une autre
     * section — à n'importe quel enseignant, et ainsi fausser l'assiduité
     * attendue de personnes hors de son périmètre.
     */
    private function assertPerimetre(Request $request, array $data): void
    {
        $auteur = $request->user();

        if (! $auteur instanceof User) {
            abort(403, 'Réservé aux administrateurs.');
        }

        if (isset($data['enseignant_id'])) {
            $enseignant = Enseignant::find($data['enseignant_id']);

            abort_unless(
                $enseignant && $this->peutAccederA($auteur, $enseignant),
                403,
                'Votre accréditation ne couvre pas cet enseignant.',
            );
        }

        if (isset($data['discipline_id'])) {
            $discipline = Discipline::find($data['discipline_id']);

            abort_unless(
                $discipline && $this->peutUtiliserDiscipline($auteur, $discipline),
                403,
                'Votre accréditation ne couvre pas le département de cette matière.',
            );
        }
    }

    private function validated(Request $request, ?int $ignoreId = null): array
    {
        $rule = $ignoreId ? 'sometimes' : 'required';

        return $request->validate([
            'enseignant_id' => [$rule, 'exists:enseignants,id'],
            'classe_id' => [$rule, 'exists:classes,id'],
            'discipline_id' => [$rule, 'exists:disciplines,id'],
            'jour' => [$rule, 'integer', 'between:1,7'],
            'heure_debut' => [$rule, 'date_format:H:i'],
            'heure_fin' => [$rule, 'date_format:H:i', 'after:heure_debut'],
            'salle' => ['nullable', 'string', 'max:100'],
            'type_cours' => ['nullable', 'string', 'max:100'],
        ]);
    }

    /** Détecte les conflits de créneaux pour un même enseignant ou une même classe (§4.2). */
    /**
     * Deux séances forment-elles un tronc commun ? Même enseignant, même
     * matière, même horaire exact, mais des classes différentes — le même cours
     * donné simultanément à plusieurs classes réunies.
     */
    private function estTroncCommun(EmploiDuTemps $a, EmploiDuTemps $b): bool
    {
        return (int) $a->enseignant_id === (int) $b->enseignant_id
            && (int) $a->discipline_id === (int) $b->discipline_id
            && (int) $a->classe_id !== (int) $b->classe_id
            && (string) $a->heure_debut === (string) $b->heure_debut
            && (string) $a->heure_fin === (string) $b->heure_fin;
    }

    /** Variante tronc commun entre une séance existante et des données entrantes. */
    private function estTroncCommunData(EmploiDuTemps $c, array $data): bool
    {
        return (int) $c->enseignant_id === (int) $data['enseignant_id']
            && (int) $c->discipline_id === (int) ($data['discipline_id'] ?? 0)
            && (int) $c->classe_id !== (int) ($data['classe_id'] ?? 0)
            && (string) $c->heure_debut === (string) $data['heure_debut']
            && (string) $c->heure_fin === (string) $data['heure_fin'];
    }

    private function assertPasDeConflit(array $data, ?int $ignoreId = null): void
    {
        if (! isset($data['enseignant_id'], $data['jour'], $data['heure_debut'], $data['heure_fin'])) {
            return;
        }

        $chevauchements = EmploiDuTemps::with(['enseignant', 'classe', 'discipline'])
            ->where('jour', $data['jour'])
            ->where(function ($q) use ($data) {
                $q->where('enseignant_id', $data['enseignant_id'])
                    ->orWhere('classe_id', $data['classe_id'] ?? null);
            })
            ->where('heure_debut', '<', $data['heure_fin'])
            ->where('heure_fin', '>', $data['heure_debut'])
            ->when($ignoreId, fn ($q, $id) => $q->where('id', '!=', $id))
            ->get();

        // On ignore les chevauchements qui forment un tronc commun (même
        // enseignant, même matière, même horaire exact, classe différente) :
        // c'est un cours partagé légitime, pas un conflit.
        $conflit = $chevauchements->first(fn ($c) => ! $this->estTroncCommunData($c, $data));

        if ($conflit) {
            // Le message nomme la séance en cause : « déjà un cours sur ce
            // créneau » obligeait à parcourir la grille à la main pour savoir
            // quoi déplacer.
            $quoi = trim(sprintf(
                '%s — %s (%s)',
                $conflit->classe?->nom ?? 'classe #'.$conflit->classe_id,
                $conflit->discipline?->nom ?? 'matière #'.$conflit->discipline_id,
                $conflit->enseignant?->nom ?? 'enseignant #'.$conflit->enseignant_id,
            ));

            throw ValidationException::withMessages([
                'heure_debut' => [sprintf(
                    'Conflit de créneau avec %s, %s de %s à %s.',
                    $quoi,
                    self::NOMS_JOURS[(int) $conflit->jour] ?? 'ce jour',
                    substr((string) $conflit->heure_debut, 0, 5),
                    substr((string) $conflit->heure_fin, 0, 5),
                )],
            ]);
        }
    }
}
