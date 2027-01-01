<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ligne figée d'un bulletin classique : une matière, sa moyenne /20, son
 * coefficient et son rang dans la classe, recopiés au conseil. Pendant
 * classique de BulletinLigne.
 */
class BulletinClassiqueLigne extends Model
{
    protected $fillable = [
        'bulletin_classique_id', 'classe_discipline_id', 'discipline_id', 'ordre',
        'code', 'nom', 'coefficient', 'moyenne', 'total', 'mention', 'rang_matiere',
        'min', 'max', 'note_manquante', 'enseignant', 'notes_sequences',
    ];

    protected $casts = [
        'ordre' => 'integer',
        'coefficient' => 'float',
        'moyenne' => 'float',
        'total' => 'float',
        'rang_matiere' => 'integer',
        'min' => 'float',
        'max' => 'float',
        'note_manquante' => 'boolean',
        'notes_sequences' => 'array',
    ];

    public function bulletin(): BelongsTo
    {
        return $this->belongsTo(BulletinClassique::class, 'bulletin_classique_id');
    }

    public function discipline(): BelongsTo
    {
        return $this->belongsTo(Discipline::class);
    }

    public function classeDiscipline(): BelongsTo
    {
        return $this->belongsTo(ClasseDiscipline::class);
    }
}
