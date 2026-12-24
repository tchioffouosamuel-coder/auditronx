<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Spécialité de formation (SH, F2, MVT, F6-MIPE…) : unité de regroupement
 * pédagogique autour de laquelle s'organisent matières, classes et périmètres.
 */
class Specialite extends Model
{
    use HasFactory;

    protected $fillable = ['code', 'nom', 'section_id', 'cycle', 'actif', 'ordre'];

    protected $casts = ['section_id' => 'integer', 'actif' => 'boolean', 'ordre' => 'integer'];

    /** Section (d'un système d'enseignement) à laquelle la spécialité se rattache. */
    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    public function modules(): HasMany
    {
        return $this->hasMany(Module::class);
    }

    /** Matières (disciplines) enseignées dans cette spécialité. */
    public function disciplines(): BelongsToMany
    {
        return $this->belongsToMany(Discipline::class, 'discipline_specialite')->withTimestamps();
    }

    /** Classes de cette spécialité (porte la portée pédagogique/disciplinaire). */
    public function classes(): HasMany
    {
        return $this->hasMany(Classe::class);
    }

    /**
     * Niveaux pour lesquels un référentiel a été importé. Sert aux filtres des
     * écrans : proposer « Première » à un établissement qui n'a saisi que la
     * Seconde n'aide personne.
     *
     * @return array<int, string>
     */
    public function niveaux(): array
    {
        return $this->modules()->distinct()->orderBy('niveau')->pluck('niveau')->all();
    }
}
