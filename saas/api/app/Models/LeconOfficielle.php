<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Leçon du référentiel officiel. Mêmes champs que ProgressionLecon
 * (unite_apprentissage = chapitre, unite_enseignement = titre), mais rattachée
 * au référentiel partagé plutôt qu'à un programme de classe.
 */
class LeconOfficielle extends Model
{
    use HasFactory;

    protected $table = 'lecons_officielles';

    protected $fillable = [
        'programme_officiel_id',
        'trimestre',
        'semaine_numero',
        'periode',
        'unite_apprentissage',
        'unite_enseignement',
        'theorique',
        'pratique',
        'duree',
        'digitalisee',
        'ordre',
    ];

    protected $casts = [
        'theorique' => 'boolean',
        'pratique' => 'boolean',
        'digitalisee' => 'boolean',
    ];

    public function programmeOfficiel(): BelongsTo
    {
        return $this->belongsTo(ProgrammeOfficiel::class);
    }
}
