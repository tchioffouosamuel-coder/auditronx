<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Profil spécifique d'un élève : donnée sensible, réservée à l'administration. */
class ProfilEleve extends Model
{
    public const HANDICAP = 'handicap';

    public const OEV = 'oev';

    public const DEPLACE = 'deplace';

    public const CATEGORIES = [self::HANDICAP, self::OEV, self::DEPLACE];

    protected $table = 'profils_eleves';

    protected $fillable = ['eleve_id', 'categorie', 'precision'];

    public function eleve(): BelongsTo
    {
        return $this->belongsTo(Eleve::class);
    }
}
