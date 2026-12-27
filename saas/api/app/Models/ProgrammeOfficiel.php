<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Programme officiel : référentiel national de leçons pour une (discipline,
 * spécialité, niveau, année). Partagé par toutes les classes concernées, il
 * remplace la ressaisie des titres par classe. `specialite_id` null = matière
 * transversale rattachée au seul (niveau, discipline).
 */
class ProgrammeOfficiel extends Model
{
    use HasFactory;

    protected $table = 'programmes_officiels';

    protected $fillable = ['discipline_id', 'specialite_id', 'niveau', 'annee_scolaire', 'nb_seances_prevues'];

    protected $casts = ['specialite_id' => 'integer', 'nb_seances_prevues' => 'integer'];

    public function lecons(): HasMany
    {
        return $this->hasMany(LeconOfficielle::class);
    }

    public function discipline(): BelongsTo
    {
        return $this->belongsTo(Discipline::class);
    }

    public function specialite(): BelongsTo
    {
        return $this->belongsTo(Specialite::class);
    }

    /**
     * Référentiel applicable à une classe pour une discipline/année : d'abord
     * le rattachement par spécialité de la classe, sinon le transversal
     * (specialite_id null). C'est la clé de rattachement de la réforme.
     */
    public static function pourClasse(Classe $classe, int $disciplineId, string $annee): ?self
    {
        $base = static::where('discipline_id', $disciplineId)
            ->where('niveau', $classe->niveau)
            ->where('annee_scolaire', $annee);

        if ($classe->specialite_id) {
            $parSpecialite = (clone $base)->where('specialite_id', $classe->specialite_id)->first();
            if ($parSpecialite) {
                return $parSpecialite;
            }
        }

        return (clone $base)->whereNull('specialite_id')->first();
    }
}
