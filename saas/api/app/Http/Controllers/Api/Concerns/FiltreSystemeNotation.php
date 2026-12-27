<?php

namespace App\Http\Controllers\Api\Concerns;

use App\Models\Classe;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Filtre « système de notation » (APC / classique) partagé par les écrans de
 * statistiques, de classement et de palmarès : les deux systèmes ne se
 * comparent pas (seuils et échelles distincts), on doit pouvoir les isoler.
 */
trait FiltreSystemeNotation
{
    /** Règle de validation du paramètre `systeme`. */
    protected function reglesSysteme(): array
    {
        return ['systeme' => ['nullable', Rule::in(['apc', 'classique'])]];
    }

    /**
     * Restreint le périmètre aux classes du système choisi (`apc`|`classique`).
     * Sans filtre (paramètre absent), le périmètre est renvoyé inchangé.
     *
     * @param  array<int, int>|null  $classeIds
     * @return array<int, int>|null
     */
    protected function filtrerParSysteme(Request $request, ?array $classeIds): ?array
    {
        $systeme = $request->input('systeme');
        if (! in_array($systeme, ['apc', 'classique'], true)) {
            return $classeIds;
        }

        $ids = Classe::where('systeme_notation', $systeme)->pluck('id')->all();

        return $classeIds === null ? $ids : array_values(array_intersect($classeIds, $ids));
    }
}
