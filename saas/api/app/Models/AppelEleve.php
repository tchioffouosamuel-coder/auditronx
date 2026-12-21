<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Appel d'un élève sur une séance de cours (un créneau d'emploi du temps à une
 * date) : présent / absent / retard / renvoyé, avec un motif d'absence qui
 * décide si elle est justifiée.
 *
 * Le cumul des créneaux manqués (voir CumulAppels) alimente le bloc CONDUITE du
 * bulletin. `annee_scolaire` et `trimestre` sont figés à l'appel.
 */
class AppelEleve extends Model
{
    protected $table = 'appels_eleves';

    public const STATUT_PRESENT = 'present';

    public const STATUT_ABSENT = 'absent';

    public const STATUT_RETARD = 'retard';

    public const STATUT_RENVOYE = 'renvoye';

    /** Les statuts possibles d'un appel. */
    public const STATUTS = [
        self::STATUT_PRESENT,
        self::STATUT_ABSENT,
        self::STATUT_RETARD,
        self::STATUT_RENVOYE,
    ];

    /** Un élève qui ne suit pas le cours : ces statuts comptent des heures d'absence. */
    public const STATUTS_ABSENCE = [
        self::STATUT_ABSENT,
        self::STATUT_RENVOYE,
    ];

    /**
     * Motifs qui justifient une absence. Un motif absent, vide ou hors de cette
     * liste (« inconnu ») laisse l'absence non justifiée.
     *
     * @var array<int, string>
     */
    public const MOTIFS_JUSTIFIES = ['maladie', 'permission', 'scolarite', 'infirmerie'];

    protected $fillable = [
        'inscription_id',
        'emploi_du_temps_id',
        'date',
        'annee_scolaire',
        'trimestre',
        'statut',
        'motif',
        'justifie',
        'remarque',
    ];

    // La date reste une chaîne « Y-m-d » : le cast `date` la sérialiserait en
    // datetime (« …00:00:00 »), et la recherche par journée (feuille d'appel,
    // correction) ne retrouverait plus la ligne.
    protected $casts = [
        'trimestre' => 'integer',
        'justifie' => 'boolean',
    ];

    /** Une absence est-elle justifiée au vu de son statut et de son motif ? */
    public static function estJustifiee(string $statut, ?string $motif): bool
    {
        return in_array($statut, self::STATUTS_ABSENCE, true)
            && $motif !== null
            && in_array($motif, self::MOTIFS_JUSTIFIES, true);
    }

    public function inscription(): BelongsTo
    {
        return $this->belongsTo(Inscription::class);
    }

    public function emploiDuTemps(): BelongsTo
    {
        return $this->belongsTo(EmploiDuTemps::class);
    }
}
