<?php

namespace App\Services\Assistant;

/** Réponse d'un modèle, ramenée à une forme commune à tous les fournisseurs. */
final readonly class ReponseModele
{
    public const TERMINE = 'termine';

    public const OUTILS = 'outils';

    public const TRONQUE = 'tronque';

    public const REFUS = 'refus';

    /**
     * @param  array<int, array{id: string, nom: string, arguments: ?array<string, mixed>}>  $appels
     *         `arguments` vaut null quand le modèle a produit un JSON illisible.
     * @param  array{entree: int, cache_lu: int, cache_ecrit: int, sortie: int}  $usage
     */
    public function __construct(
        public string $fin,
        public string $texte,
        public array $appels,
        public array $usage,
    ) {}
}
