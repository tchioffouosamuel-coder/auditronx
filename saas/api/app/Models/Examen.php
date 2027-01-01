<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Examen officiel du catalogue de l'établissement. Une classe d'examen en
 * choisit un ; son `organe` décide quel code d'établissement (paramètres
 * examens : OBC / DECC / GCE Board) accompagne le code de l'examen sur les
 * documents et photos.
 */
class Examen extends Model
{
    public const ORGANE_GCE = 'GCE Board';

    public const ORGANE_OBC = 'OBC';

    public const ORGANE_DECC = 'DECC';

    public const ORGANES = [self::ORGANE_GCE, self::ORGANE_OBC, self::ORGANE_DECC];

    protected $fillable = ['nom', 'code', 'cycle', 'organe'];

    public function classes(): HasMany
    {
        return $this->hasMany(Classe::class);
    }
}
