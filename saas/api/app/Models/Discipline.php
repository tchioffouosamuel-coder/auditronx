<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Discipline extends Model
{
    use HasFactory;

    protected $fillable = ['nom', 'code', 'departement'];

    /**
     * Spécialités qui enseignent cette matière. Une matière transversale
     * (Maths, Français…) en compte plusieurs ; c'est ce lien qui porte le
     * périmètre pédagogique à la place de l'ancien texte `departement`.
     */
    public function specialites(): BelongsToMany
    {
        return $this->belongsToMany(Specialite::class, 'discipline_specialite')->withTimestamps();
    }

    /**
     * Départements (groupes transversaux) auxquels cette matière appartient.
     * Indépendant des spécialités : une matière peut relever des deux.
     */
    public function departements(): BelongsToMany
    {
        return $this->belongsToMany(Departement::class, 'departement_discipline')->withTimestamps();
    }

    public function emploiDuTemps(): HasMany
    {
        return $this->hasMany(EmploiDuTemps::class);
    }

    public function programmes(): HasMany
    {
        return $this->hasMany(Programme::class);
    }

    /**
     * Rattachements de cette matière aux classes (pivot classe_discipline) :
     * c'est là que vivent le coefficient par classe et l'enseignant chargé.
     */
    public function classesEnseignees(): HasMany
    {
        return $this->hasMany(ClasseDiscipline::class);
    }
}
