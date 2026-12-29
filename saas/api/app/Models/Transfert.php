<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Départ d'un élève vers un autre établissement. */
class Transfert extends Model
{
    protected $fillable = [
        'annee_scolaire', 'numero', 'reference', 'inscription_id', 'classe_id', 'nom_complet', 'matricule',
        'classe', 'etablissement_destination', 'date_depart', 'motif', 'enregistre_par', 'annule_le',
    ];

    protected $casts = [
        'numero' => 'integer',
        'date_depart' => 'date:Y-m-d',
        'annule_le' => 'datetime',
    ];

    public function inscription(): BelongsTo
    {
        return $this->belongsTo(Inscription::class);
    }
}
