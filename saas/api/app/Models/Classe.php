<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Classe extends Model
{
    use HasFactory;

    /**
     * `specialite_id` et `niveau` désignent ensemble les modules du
     * référentiel enseignés dans la classe (MaquetteClasse::modulesDuReferentiel).
     * `specialite` est le miroir texte du code, gardé pour les écrans et
     * exports antérieurs au référentiel APC.
     */
    protected $fillable = ['nom', 'code', 'niveau', 'option', 'specialite', 'specialite_id', 'effectif'];

    protected $casts = ['specialite_id' => 'integer', 'effectif' => 'integer'];

    public function emploiDuTemps(): HasMany
    {
        return $this->hasMany(EmploiDuTemps::class);
    }

    public function programmes(): HasMany
    {
        return $this->hasMany(Programme::class);
    }

    /** Spécialité du référentiel APC suivie par la classe. */
    public function specialiteApc(): BelongsTo
    {
        return $this->belongsTo(Specialite::class, 'specialite_id');
    }

    /**
     * Maquette de la classe : les modules qu'elle suit, avec leurs crédits,
     * leurs heures et les trimestres où ils sont programmés. C'est elle que
     * parcourt un bulletin, et non le référentiel de la spécialité.
     */
    public function maquette(): HasMany
    {
        return $this->hasMany(ClasseModule::class);
    }

    /** Les enseignants qui ont au moins un module attribué dans la classe. */
    public function enseignantsDesModules()
    {
        return Enseignant::whereIn('id', $this->maquette()->whereNotNull('enseignant_id')->select('enseignant_id'));
    }
}
