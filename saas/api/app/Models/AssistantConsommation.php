<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** Consommation mensuelle de l'assistant pour l'établissement courant. */
class AssistantConsommation extends Model
{
    protected $fillable = ['mois', 'demandes', 'jetons_entree', 'jetons_sortie', 'cout_usd'];

    protected $casts = ['demandes' => 'integer', 'cout_usd' => 'float'];

    public static function duMois(): self
    {
        return self::firstOrCreate(
            ['mois' => now()->format('Y-m')],
            ['demandes' => 0, 'jetons_entree' => 0, 'jetons_sortie' => 0, 'cout_usd' => 0],
        );
    }

    /**
     * Réserve une demande si le quota le permet. La condition est dans la
     * requête SQL : deux demandes simultanées ne passent pas à deux sur la
     * dernière place.
     */
    public static function reserver(int $demandesMax, float $coutMax): bool
    {
        return self::whereKey(self::duMois()->id)
            ->where('demandes', '<', $demandesMax)
            ->where('cout_usd', '<', $coutMax)
            ->update(['demandes' => DB::raw('demandes + 1')]) === 1;
    }

    public static function ajouter(int $entree, int $sortie, float $cout): void
    {
        self::whereKey(self::duMois()->id)->update([
            'jetons_entree' => DB::raw('jetons_entree + '.$entree),
            'jetons_sortie' => DB::raw('jetons_sortie + '.$sortie),
            'cout_usd' => DB::raw('cout_usd + '.sprintf('%.6F', $cout)),
        ]);
    }
}
