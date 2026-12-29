<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Disposition d'export : une liste ordonnée de colonnes, nommée et rangée par
 * contexte (« eleves », « classes »…). Voir ExportDispositionController.
 */
class ExportDisposition extends Model
{
    protected $fillable = ['contexte', 'nom', 'colonnes'];

    protected $casts = ['colonnes' => 'array'];
}
