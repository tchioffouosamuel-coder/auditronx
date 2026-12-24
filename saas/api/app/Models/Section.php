<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Section d'un système d'enseignement : niveau intermédiaire entre le système
 * et la spécialité. Chaque établissement crée ses propres sections sous un
 * système qu'il a activé.
 */
class Section extends Model
{
    use HasFactory;

    protected $fillable = ['systeme_id', 'code', 'nom', 'actif', 'ordre'];

    protected $casts = ['systeme_id' => 'integer', 'actif' => 'boolean', 'ordre' => 'integer'];

    public function systeme(): BelongsTo
    {
        return $this->belongsTo(Systeme::class);
    }

    public function specialites(): HasMany
    {
        return $this->hasMany(Specialite::class);
    }
}
