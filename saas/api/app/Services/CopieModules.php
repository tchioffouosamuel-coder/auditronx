<?php

namespace App\Services;

use App\Models\Central\Etablissement;
use App\Models\Module;
use App\Models\Specialite;
use App\Tenancy\TenantManager;
use Illuminate\Support\Facades\DB;

/**
 * Copie les modules d'une spécialité du tenant courant vers d'autres
 * établissements.
 *
 * Fusion sans écrasement : chaque établissement cible reçoit la spécialité (si
 * absente) et ses modules ; un module de même code et niveau est mis à jour,
 * un module que la cible avait en plus n'est jamais supprimé. Les liens propres
 * à la base source — département de la spécialité, discipline d'un module — ne
 * sont pas copiés : ils pointeraient dans le vide chez la cible.
 */
class CopieModules
{
    public function __construct(private readonly TenantManager $tenants) {}

    /**
     * @param  array<int, string>  $codes  codes des établissements cibles
     * @return array<int, array<string, mixed>>  un compte rendu par établissement
     */
    public function copier(Specialite $source, array $codes): array
    {
        // Lu dans le tenant courant AVANT toute bascule de base.
        $spe = $source->only(['code', 'nom', 'cycle', 'ordre']);
        $modules = $source->modules()->get()
            ->map(fn (Module $m) => $m->only(['niveau', 'code', 'intitule', 'bloc', 'volume_horaire', 'credit', 'ordre']))
            ->all();

        $codeSource = strtoupper((string) $this->tenants->courant()?->code);

        $resultats = [];
        foreach (array_unique($codes) as $code) {
            $etab = Etablissement::where('code', Etablissement::normaliseCode($code))->first();

            if (! $etab) {
                $resultats[] = ['code' => $code, 'erreur' => 'Établissement inconnu.'];

                continue;
            }
            if (! $etab->estActif()) {
                $resultats[] = ['code' => $etab->code, 'nom' => $etab->nom, 'erreur' => 'Établissement inactif.'];

                continue;
            }
            if (strtoupper((string) $etab->code) === $codeSource) {
                $resultats[] = ['code' => $etab->code, 'nom' => $etab->nom, 'erreur' => 'Même établissement que la source.'];

                continue;
            }

            $resultats[] = $this->tenants->execute(
                $etab,
                fn () => DB::connection('tenant')->transaction(
                    fn () => $this->copierDansCible($spe, $modules, $etab),
                ),
            );
        }

        return $resultats;
    }

    /**
     * @param  array<string, mixed>  $spe
     * @param  array<int, array<string, mixed>>  $modules
     * @return array<string, mixed>
     */
    private function copierDansCible(array $spe, array $modules, Etablissement $etab): array
    {
        $specialite = Specialite::firstOrCreate(
            ['code' => $spe['code']],
            ['nom' => $spe['nom'], 'cycle' => $spe['cycle'] ?? null, 'ordre' => $spe['ordre'] ?? 0, 'actif' => true],
        );

        $crees = 0;
        $majs = 0;

        foreach ($modules as $m) {
            $existant = Module::where('specialite_id', $specialite->id)
                ->where('niveau', $m['niveau'])
                ->where('code', $m['code'])
                ->first();

            if ($existant) {
                $existant->update([
                    'intitule' => $m['intitule'],
                    'bloc' => $m['bloc'],
                    'volume_horaire' => $m['volume_horaire'],
                    'credit' => $m['credit'],
                    'ordre' => $m['ordre'],
                ]);
                $majs++;
            } else {
                Module::create(['specialite_id' => $specialite->id, ...$m]);
                $crees++;
            }
        }

        return ['code' => $etab->code, 'nom' => $etab->nom, 'crees' => $crees, 'mis_a_jour' => $majs];
    }
}
