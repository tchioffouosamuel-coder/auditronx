<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Certificat de scolarité délivré : une ligne du registre. */
class CertificatScolarite extends Model
{
    protected $table = 'certificats_scolarite';

    protected $fillable = [
        'annee_scolaire', 'numero', 'reference', 'inscription_id', 'classe_id',
        'nom_complet', 'matricule', 'classe', 'delivre_le', 'delivre_par', 'impressions',
    ];

    protected $casts = [
        'numero' => 'integer',
        'impressions' => 'integer',
        'delivre_le' => 'date:Y-m-d',
    ];

    public function inscription(): BelongsTo
    {
        return $this->belongsTo(Inscription::class);
    }
}
