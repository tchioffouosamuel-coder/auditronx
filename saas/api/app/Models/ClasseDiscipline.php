<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Matière d'une classe sous l'ancien système (classique) : une discipline
 * suivie par la classe, avec son coefficient et l'enseignant chargé.
 *
 * Équivalent classique de ClasseModule (maquette APC) : le coefficient et
 * l'enseignant vivent sur le couple (classe, discipline), pas sur la discipline.
 */
class ClasseDiscipline extends Model
{
    protected $table = 'classe_discipline';

    protected $fillable = ['classe_id', 'discipline_id', 'enseignant_id', 'coefficient', 'ordre'];

    protected $casts = [
        'classe_id' => 'integer',
        'discipline_id' => 'integer',
        'enseignant_id' => 'integer',
        'coefficient' => 'float',
        'ordre' => 'integer',
    ];

    public function classe(): BelongsTo
    {
        return $this->belongsTo(Classe::class);
    }

    public function discipline(): BelongsTo
    {
        return $this->belongsTo(Discipline::class);
    }

    /** Enseignant chargé de la matière dans cette classe. */
    public function enseignant(): BelongsTo
    {
        return $this->belongsTo(Enseignant::class);
    }
}
