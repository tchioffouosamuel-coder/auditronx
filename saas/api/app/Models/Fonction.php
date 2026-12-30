<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Fonction du personnel : un titre (Proviseur, Censeur, Enseignant…), propre à
 * l'établissement. Elle ne donne aucun droit : les accès relèvent des
 * accréditations.
 */
class Fonction extends Model
{
    public const FAMILLES = [
        'Direction', 'Enseignement', 'Vie scolaire', 'Orientation', 'Services financiers', 'Appui', 'Autre',
    ];

    protected $fillable = ['code', 'nom', 'nom_en', 'famille', 'niveau', 'administrative', 'est_chef'];

    protected $casts = ['niveau' => 'integer', 'administrative' => 'boolean', 'est_chef' => 'boolean'];

    protected static function booted(): void
    {
        static::creating(function (Fonction $fonction) {
            $fonction->code ??= self::prochainCode();
        });

        // Les fiches portent une copie du titre (documents, filtres, règle du
        // chef d'établissement) : elle suit le renommage.
        static::updated(function (Fonction $fonction) {
            if ($fonction->wasChanged('nom')) {
                Enseignant::withTrashed()->where('fonction_id', $fonction->id)->update(['fonction' => $fonction->nom]);
            }
        });
    }

    public function enseignants(): HasMany
    {
        return $this->hasMany(Enseignant::class);
    }

    /** F1, F2, F3… */
    private static function prochainCode(): string
    {
        $dernier = self::pluck('code')->map(fn ($code) => (int) preg_replace('/\D/', '', $code))->max() ?? 0;

        return 'F'.($dernier + 1);
    }
}
