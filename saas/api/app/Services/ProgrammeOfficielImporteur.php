<?php

namespace App\Services;

use App\Models\Discipline;
use App\Models\LeconOfficielle;
use App\Models\Programme;
use App\Models\ProgrammeOfficiel;
use App\Models\ProgressionLecon;
use App\Models\Specialite;
use Illuminate\Support\Facades\DB;

/**
 * Construit et persiste le référentiel « programme officiel » pour le tenant
 * courant, depuis un JSON de référentiels et/ou par dérivation des
 * ProgressionLecon déjà injectées par classe. Logique isolée du pilotage
 * multi-tenant (commande artisan) pour rester testable directement.
 */
class ProgrammeOfficielImporteur
{
    /** @var array<int, string> avertissements accumulés lors de la préparation */
    private array $avertissements = [];

    /**
     * Prépare les référentiels (sans écrire) depuis le JSON et/ou la dérivation.
     *
     * @param  array<int, array<string, mixed>>  $lignesJson
     * @return array<string, array{discipline_id:int, specialite_id:?int, niveau:string, annee_scolaire:string, lecons:array<int, array{ordre:int, data:array<string, mixed>}>}>
     */
    public function preparer(array $lignesJson, bool $depuisProgressions, string $annee): array
    {
        $this->avertissements = [];

        $referentiels = $lignesJson !== [] ? $this->depuisJson($lignesJson, $annee) : [];
        if ($depuisProgressions) {
            // Le JSON prime : ne pas écraser une clé déjà fournie par le fichier.
            foreach ($this->depuisProgressions($annee) as $cle => $ref) {
                $referentiels[$cle] ??= $ref;
            }
        }

        return $referentiels;
    }

    /**
     * Persiste les référentiels préparés (idempotent). Renvoie les compteurs.
     *
     * @param  array<string, array{discipline_id:int, specialite_id:?int, niveau:string, annee_scolaire:string, lecons:array<int, array{ordre:int, data:array<string, mixed>}>}>  $referentiels
     * @return array{referentiels:int, lecons:int}
     */
    public function persister(array $referentiels): array
    {
        $lecons = 0;
        foreach ($referentiels as $ref) {
            $lecons += count($ref['lecons']);
            DB::transaction(function () use ($ref) {
                $officiel = ProgrammeOfficiel::updateOrCreate(
                    [
                        'discipline_id' => $ref['discipline_id'],
                        'specialite_id' => $ref['specialite_id'],
                        'niveau' => $ref['niveau'],
                        'annee_scolaire' => $ref['annee_scolaire'],
                    ],
                    ['nb_seances_prevues' => count($ref['lecons'])]
                );

                $ordres = [];
                foreach ($ref['lecons'] as $lecon) {
                    LeconOfficielle::updateOrCreate(
                        ['programme_officiel_id' => $officiel->id, 'ordre' => $lecon['ordre']],
                        $lecon['data']
                    );
                    $ordres[] = $lecon['ordre'];
                }
                // Retire les leçons officielles qui ne sont plus dans la source.
                LeconOfficielle::where('programme_officiel_id', $officiel->id)
                    ->whereNotIn('ordre', $ordres ?: [0])
                    ->delete();

                $officiel->update(['nb_seances_prevues' => $officiel->lecons()->count()]);
            });
        }

        return ['referentiels' => count($referentiels), 'lecons' => $lecons];
    }

    /** @return array<int, string> */
    public function avertissements(): array
    {
        return $this->avertissements;
    }

    /**
     * Normalise les entrées JSON en référentiels indexés par clé.
     *
     * @param  array<int, array<string, mixed>>  $lignes
     * @return array<string, array<string, mixed>>
     */
    private function depuisJson(array $lignes, string $anneeDefaut): array
    {
        $disciplines = $this->indexDisciplines();
        $specialites = $this->indexSpecialites();
        $out = [];

        foreach ($lignes as $ligne) {
            $disciplineId = $disciplines[$this->norm((string) ($ligne['discipline'] ?? ''))] ?? null;
            if (! $disciplineId) {
                $this->avertissements[] = 'Discipline inconnue : '.trim((string) ($ligne['discipline'] ?? ''));
                continue;
            }
            $niveau = trim((string) ($ligne['niveau'] ?? ''));
            if ($niveau === '') {
                $this->avertissements[] = 'Niveau manquant (discipline '.trim((string) ($ligne['discipline'] ?? '')).')';
                continue;
            }
            $specCode = trim((string) ($ligne['specialite'] ?? ''));
            $specialiteId = $specCode !== '' ? ($specialites[$this->norm($specCode)] ?? null) : null;
            if ($specCode !== '' && ! $specialiteId) {
                $this->avertissements[] = 'Spécialité inconnue (traitée comme transversale) : '.$specCode;
            }
            $annee = AnneeScolaire::normalise((string) ($ligne['annee_scolaire'] ?? '')) ?? $anneeDefaut;

            $lecons = [];
            foreach ((array) ($ligne['lecons'] ?? []) as $i => $l) {
                $titre = trim((string) ($l['titre'] ?? $l['unite_enseignement'] ?? ''));
                if ($titre === '') {
                    continue;
                }
                $ordre = isset($l['ordre']) && is_numeric($l['ordre']) ? (int) $l['ordre'] : $i + 1;
                $lecons[$ordre] = [
                    'ordre' => $ordre,
                    'data' => [
                        'trimestre' => $this->intOuNull($l['trimestre'] ?? null),
                        'semaine_numero' => $this->intOuNull($l['semaine_numero'] ?? null),
                        'periode' => $this->texteOuNull($l['periode'] ?? null),
                        'unite_apprentissage' => $this->texteOuNull($l['chapitre'] ?? $l['unite_apprentissage'] ?? null),
                        'unite_enseignement' => $titre,
                        'theorique' => $this->bool($l['theorique'] ?? false),
                        'pratique' => $this->bool($l['pratique'] ?? false),
                        'duree' => $this->texteOuNull($l['duree'] ?? null),
                        'digitalisee' => $this->bool($l['digitalisee'] ?? false),
                    ],
                ];
            }
            if ($lecons === []) {
                continue;
            }
            ksort($lecons);

            $cle = $disciplineId.':'.($specialiteId ?? 'T').':'.$this->norm($niveau).':'.$annee;
            $out[$cle] = [
                'discipline_id' => $disciplineId,
                'specialite_id' => $specialiteId,
                'niveau' => $niveau,
                'annee_scolaire' => $annee,
                'lecons' => array_values($lecons),
            ];
        }

        return $out;
    }

    /**
     * Dérive les référentiels des ProgressionLecon déjà injectées par classe :
     * pour chaque clé (discipline, spécialité|transversal, niveau, année), on
     * retient la classe la mieux renseignée comme modèle officiel.
     *
     * @return array<string, array<string, mixed>>
     */
    private function depuisProgressions(string $annee): array
    {
        $programmes = Programme::with(['classe', 'lecons' => fn ($q) => $q->orderBy('ordre')])
            ->where('annee_scolaire', $annee)
            ->get();

        $candidats = [];
        foreach ($programmes as $programme) {
            $classe = $programme->classe;
            if (! $classe || $classe->niveau === null || $programme->lecons->isEmpty()) {
                continue;
            }
            $specialiteId = $classe->specialite_id ?: null;
            $cle = $programme->discipline_id.':'.($specialiteId ?? 'T').':'.$this->norm((string) $classe->niveau).':'.$programme->annee_scolaire;

            if (! isset($candidats[$cle]) || $programme->lecons->count() > $candidats[$cle]['count']) {
                $candidats[$cle] = [
                    'count' => $programme->lecons->count(),
                    'ref' => [
                        'discipline_id' => $programme->discipline_id,
                        'specialite_id' => $specialiteId,
                        'niveau' => (string) $classe->niveau,
                        'annee_scolaire' => $programme->annee_scolaire,
                        'lecons' => $programme->lecons->map(fn (ProgressionLecon $l) => [
                            'ordre' => $l->ordre,
                            'data' => [
                                'trimestre' => $l->trimestre,
                                'semaine_numero' => $l->semaine_numero,
                                'periode' => $l->periode,
                                'unite_apprentissage' => $l->unite_apprentissage,
                                'unite_enseignement' => $l->unite_enseignement,
                                'theorique' => $l->theorique,
                                'pratique' => $l->pratique,
                                'duree' => $l->duree,
                                'digitalisee' => $l->digitalisee,
                            ],
                        ])->all(),
                    ],
                ];
            }
        }

        return array_map(fn ($c) => $c['ref'], $candidats);
    }

    /** @return array<string, int> nom/code normalisé → id */
    private function indexDisciplines(): array
    {
        $index = [];
        foreach (Discipline::all() as $d) {
            $index[$this->norm((string) $d->nom)] = $d->id;
            if ($d->code) {
                $index[$this->norm((string) $d->code)] = $d->id;
            }
        }

        return $index;
    }

    /** @return array<string, int> nom/code normalisé → id */
    private function indexSpecialites(): array
    {
        $index = [];
        foreach (Specialite::all() as $s) {
            $index[$this->norm((string) $s->nom)] = $s->id;
            if ($s->code) {
                $index[$this->norm((string) $s->code)] = $s->id;
            }
        }

        return $index;
    }

    private function norm(string $s): string
    {
        $s = trim($s);
        $accents = ['À','Á','Â','Ã','Ä','Å','à','á','â','ã','ä','å','É','È','Ê','Ë','é','è','ê','ë','Î','Ï','Í','Ì','î','ï','í','ì','Ô','Ö','Ò','Ó','ô','ö','ò','ó','Û','Ü','Ù','Ú','û','ü','ù','ú','Ç','ç','Ñ','ñ'];
        $sans = ['A','A','A','A','A','A','A','A','A','A','A','A','E','E','E','E','E','E','E','E','I','I','I','I','I','I','I','I','O','O','O','O','O','O','O','O','U','U','U','U','U','U','U','U','C','C','N','N'];
        $s = str_replace($accents, $sans, $s);
        $s = mb_strtoupper($s, 'UTF-8');
        $s = preg_replace('/[^A-Z0-9]+/', ' ', $s) ?? '';

        return trim(preg_replace('/\s+/', ' ', $s) ?? '');
    }

    private function intOuNull(mixed $v): ?int
    {
        return is_numeric($v) ? (int) $v : null;
    }

    private function texteOuNull(mixed $v): ?string
    {
        $v = is_string($v) ? trim($v) : $v;

        return $v === '' || $v === null ? null : (string) $v;
    }

    private function bool(mixed $v): bool
    {
        return in_array($v, [true, 1, '1', 'oui', 'OUI', 'x', 'X', 'vrai'], true);
    }
}
