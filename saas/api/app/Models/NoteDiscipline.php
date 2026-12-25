<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Note de l'ancien système (classique) : une note /20 d'un élève (via son
 * inscription) dans une matière de sa classe (via `classe_discipline`), pour
 * une séquence donnée d'un trimestre.
 *
 * Équivalent classique de NoteModule. La note finale d'une matière sur un
 * trimestre n'est pas stockée ici : elle se calcule (moyenne des séquences,
 * voir BaremeClassique). On ne stocke que la saisie brute.
 */
class NoteDiscipline extends Model
{
    protected $table = 'notes_disciplines';

    protected $fillable = [
        'inscription_id',
        'classe_discipline_id',
        'trimestre',
        'sequence',
        'note',
        'appreciation',
        'saisie_par',
        'saisie_par_enseignant_id',
        'verrouillee_at',
    ];

    protected $casts = [
        'inscription_id' => 'integer',
        'classe_discipline_id' => 'integer',
        'trimestre' => 'integer',
        'sequence' => 'integer',
        'note' => 'float',
        'verrouillee_at' => 'datetime',
    ];

    public function inscription(): BelongsTo
    {
        return $this->belongsTo(Inscription::class);
    }

    /** La matière de la classe à laquelle la note se rattache. */
    public function matiere(): BelongsTo
    {
        return $this->belongsTo(ClasseDiscipline::class, 'classe_discipline_id');
    }

    public function saisieParEnseignant(): BelongsTo
    {
        return $this->belongsTo(Enseignant::class, 'saisie_par_enseignant_id');
    }

    public function saisiePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'saisie_par');
    }

    /** Une note ayant servi à un bulletin validé est verrouillée. */
    public function estVerrouillee(): bool
    {
        return $this->verrouillee_at !== null;
    }
}
