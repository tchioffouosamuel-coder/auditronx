<?php

namespace App\Models;

use App\Services\BaremeClassique;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Bulletin figé de l'ancien système (classique), pour un trimestre ou l'année.
 * Pendant classique de Bulletin : une photo recopiée au conseil de classe.
 */
class BulletinClassique extends Model
{
    public const TYPE_TRIMESTRE = 'trimestre';

    public const TYPE_ANNUEL = 'annuel';

    public const PERIODE_ANNUELLE = 'annuel';

    public const STATUT_BROUILLON = 'brouillon';

    public const STATUT_VALIDE = 'valide';

    public const STATUT_PUBLIE = 'publie';

    protected $table = 'bulletins_classiques';

    protected $fillable = [
        'inscription_id', 'classe_id', 'annee_scolaire', 'periode', 'type', 'trimestre', 'version',
        'classe_code', 'classe_nom', 'classe_niveau', 'statut_inscription',
        'note_maximale', 'moyenne_generale', 'total_points', 'total_coefficients',
        'matieres_notees', 'notes_manquantes', 'mention',
        'rang', 'ex_aequo', 'effectif', 'effectif_classe', 'effectif_reussite',
        'moyenne_classe', 'moyenne_max', 'moyenne_min',
        'decision_proposee', 'decision_conseil', 'decision_conseil_par', 'decision_conseil_at',
        'observation', 'absences_non_justifiees', 'absences_justifiees', 'sanctions',
        'statut', 'empreinte', 'bareme',
        'genere_at', 'genere_par', 'valide_at', 'valide_par', 'remplace_at', 'remplace_par', 'motif_reouverture',
    ];

    protected $casts = [
        'trimestre' => 'integer',
        'version' => 'integer',
        'note_maximale' => 'float',
        'moyenne_generale' => 'float',
        'total_points' => 'float',
        'total_coefficients' => 'float',
        'matieres_notees' => 'integer',
        'notes_manquantes' => 'integer',
        'rang' => 'integer',
        'ex_aequo' => 'boolean',
        'effectif' => 'integer',
        'effectif_classe' => 'integer',
        'effectif_reussite' => 'integer',
        'moyenne_classe' => 'float',
        'moyenne_max' => 'float',
        'moyenne_min' => 'float',
        'absences_non_justifiees' => 'integer',
        'absences_justifiees' => 'integer',
        'decision_conseil_at' => 'datetime',
        'bareme' => 'array',
        'genere_at' => 'datetime',
        'valide_at' => 'datetime',
        'remplace_at' => 'datetime',
    ];

    public function inscription(): BelongsTo
    {
        return $this->belongsTo(Inscription::class);
    }

    public function classe(): BelongsTo
    {
        return $this->belongsTo(Classe::class);
    }

    public function lignes(): HasMany
    {
        return $this->hasMany(BulletinClassiqueLigne::class)->orderBy('ordre');
    }

    public function scopeCourants(Builder $query): Builder
    {
        return $query->whereNull('remplace_at');
    }

    public function scopeDuConseil(Builder $query, int $classeId, string $anneeScolaire, string $periode): Builder
    {
        return $query
            ->where('classe_id', $classeId)
            ->where('annee_scolaire', $anneeScolaire)
            ->where('periode', $periode);
    }

    public function estAnnuel(): bool
    {
        return $this->type === self::TYPE_ANNUEL;
    }

    public function estValide(): bool
    {
        return $this->statut !== self::STATUT_BROUILLON;
    }

    /** Un bulletin auquel il manque une note n'est pas validable. */
    public function estComplet(): bool
    {
        return $this->notes_manquantes === 0;
    }

    public function decisionRetenue(): ?string
    {
        return $this->decision_conseil ?? $this->decision_proposee;
    }

    /** @return array<int, string> */
    public function decisionsPossibles(): array
    {
        return self::decisionsDuType($this->type);
    }

    /** @return array<int, string> */
    public static function decisionsDuType(string $type): array
    {
        return $type === self::TYPE_ANNUEL
            ? [BaremeClassique::DECISION_ADMIS_CLASSE_SUPERIEURE, BaremeClassique::DECISION_REDOUBLEMENT]
            : [BaremeClassique::DECISION_ADMIS, BaremeClassique::DECISION_INSUFFISANT];
    }

    /** @return array{type: string, trimestre: ?int} */
    public static function decoderPeriode(string $periode): array
    {
        return $periode === self::PERIODE_ANNUELLE
            ? ['type' => self::TYPE_ANNUEL, 'trimestre' => null]
            : ['type' => self::TYPE_TRIMESTRE, 'trimestre' => (int) $periode];
    }
}
