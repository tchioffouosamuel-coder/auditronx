<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Département : un ensemble de matières (disciplines) transversales rattaché à
 * une Section. Concept parallèle à la Spécialité, mais un département n'a NI
 * classe NI référentiel — il ne sert qu'à grouper des matières pour en confier
 * la pédagogie (périmètre d'accréditation, statistiques).
 *
 * Une matière peut relever de plusieurs départements et/ou spécialités.
 */
class Departement extends Model
{
    use HasFactory;

    protected $fillable = ['code', 'nom', 'section_id', 'actif', 'ordre'];

    protected $casts = ['section_id' => 'integer', 'actif' => 'boolean', 'ordre' => 'integer'];

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    /** Matières transversales regroupées par ce département. */
    public function disciplines(): BelongsToMany
    {
        return $this->belongsToMany(Discipline::class, 'departement_discipline')->withTimestamps();
    }
}
