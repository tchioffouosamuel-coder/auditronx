<?php

namespace App\Services\Assistant;

/** Modèles utilisables : ceux dont la clé du fournisseur est configurée. */
class CatalogueModeles
{
    /** @return array<string, array<string, mixed>> */
    public function disponibles(): array
    {
        return array_filter(
            config('assistant.modeles'),
            fn (array $m) => filled(config("assistant.fournisseurs.{$m['fournisseur']}.cle")),
        );
    }

    /** Le modèle par défaut, ou le premier disponible si sa clé manque. */
    public function defaut(): ?string
    {
        $disponibles = $this->disponibles();
        $souhaite = config('assistant.modele_defaut');

        return isset($disponibles[$souhaite]) ? $souhaite : array_key_first($disponibles);
    }

    /**
     * Le modèle demandé, suivi des replis autorisés et disponibles.
     *
     * @return array<int, string>
     */
    public function aEssayer(string $code): array
    {
        $replis = array_filter(config('assistant.repli'), fn (string $r) => isset($this->disponibles()[$r]));

        return array_values(array_unique([$code, ...$replis]));
    }

    /**
     * @param  array{stable: string, contexte: string}  $consignes
     * @param  array<int, array<string, mixed>>  $outils
     * @param  array<int, array{role: string, texte: string}>  $historique
     */
    public function ouvrir(string $code, array $consignes, array $outils, array $historique): Echange
    {
        $modele = config("assistant.modeles.$code");
        $fournisseur = config("assistant.fournisseurs.{$modele['fournisseur']}");
        $jetons = config('assistant.limites.jetons_sortie');
        $delai = config('assistant.limites.delai_appel_secondes');

        return $fournisseur['pilote'] === 'anthropic'
            ? new EchangeAnthropic($fournisseur['cle'], $modele, $consignes, $outils, $historique, $jetons, $delai)
            : new EchangeCompatibleOpenAI($fournisseur, $modele, $consignes, $outils, $historique, $jetons, $delai);
    }

    /** @param array{entree: int, cache_lu: int, cache_ecrit: int, sortie: int} $usage */
    public function cout(string $code, array $usage): float
    {
        $prix = config("assistant.modeles.$code.prix");

        return ($usage['entree'] * $prix['entree']
            + $usage['cache_lu'] * $prix['cache_lu']
            + $usage['cache_ecrit'] * ($prix['cache_ecrit'] ?? $prix['entree'])
            + $usage['sortie'] * $prix['sortie']) / 1_000_000;
    }
}
