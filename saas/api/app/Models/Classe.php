<?php

namespace App\Models;

use App\Services\CycleNiveau;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Classe extends Model
{
    use HasFactory;

    /** Nouveau système réformé : modules + crédits (maquette, le défaut). */
    public const SYSTEME_APC = 'apc';

    /** Ancien système : matières + séquences + coefficients. */
    public const SYSTEME_CLASSIQUE = 'classique';

    public const SYSTEMES = [self::SYSTEME_APC, self::SYSTEME_CLASSIQUE];

    /**
     * `specialite_id` et `niveau` désignent ensemble les modules du
     * référentiel enseignés dans la classe (MaquetteClasse::modulesDuReferentiel).
     * `specialite` est le miroir texte du code, gardé pour les écrans et
     * exports antérieurs au référentiel APC.
     */
    protected $fillable = ['nom', 'code', 'niveau', 'option', 'specialite', 'specialite_id', 'effectif', 'systeme_notation', 'est_classe_examen', 'examen_id'];

    protected $casts = ['specialite_id' => 'integer', 'effectif' => 'integer', 'est_classe_examen' => 'boolean', 'examen_id' => 'integer'];

    /** Cycle (1 ou 2) déduit du niveau, null si le niveau ne permet pas de trancher. */
    public function getCycleAttribute(): ?int
    {
        return CycleNiveau::depuis($this->niveau);
    }

    public function emploiDuTemps(): HasMany
    {
        return $this->hasMany(EmploiDuTemps::class);
    }

    /** Inscriptions des élèves dans la classe, toutes années confondues. */
    public function inscriptions(): HasMany
    {
        return $this->hasMany(Inscription::class);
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

    /** Examen officiel suivi par la classe (classe d'examen). */
    public function examen(): BelongsTo
    {
        return $this->belongsTo(Examen::class);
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

    /**
     * Matières de la classe sous l'ancien système (classique) : disciplines
     * suivies, avec leur coefficient et l'enseignant chargé. Équivalent
     * classique de la maquette APC.
     */
    public function matieres(): HasMany
    {
        return $this->hasMany(ClasseDiscipline::class);
    }
}
