<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Absences d'un élève (une inscription) pour un trimestre : heures justifiées,
 * non justifiées, et sanctions. Saisies sur la page dédiée ; figées sur le
 * bulletin au calcul (bloc CONDUITE, voir CalculBulletin).
 */
class AbsenceEleve extends Model
{
    protected $table = 'absences_eleves';

    protected $fillable = [
        'inscription_id',
        'annee_scolaire',
        'trimestre',
        'heures_non_justifiees',
        'heures_justifiees',
        'sanctions',
    ];

    protected $casts = [
        'trimestre' => 'integer',
        'heures_non_justifiees' => 'integer',
        'heures_justifiees' => 'integer',
    ];

    public function inscription(): BelongsTo
    {
        return $this->belongsTo(Inscription::class);
    }
}
