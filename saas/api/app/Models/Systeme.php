<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Système d'enseignement (EGF, ETF, EGA, ETA) : racine de la structure
 * pédagogique (Système → Section → Spécialité → Classe).
 *
 * Catalogue commun posé par StructureCatalogueSeeder ; `actif` est propre à
 * l'établissement — il n'active que les systèmes qu'il utilise.
 */
class Systeme extends Model
{
    use HasFactory;

    protected $fillable = ['code', 'abbreviation', 'nom', 'nb_cycles', 'nb_niveaux', 'actif', 'ordre'];

    protected $casts = [
        'nb_cycles' => 'integer',
        'nb_niveaux' => 'integer',
        'actif' => 'boolean',
        'ordre' => 'integer',
    ];

    public function sections(): HasMany
    {
        return $this->hasMany(Section::class);
    }

    public function scopeActifs(Builder $query): Builder
    {
        return $query->where('actif', true);
    }
}
