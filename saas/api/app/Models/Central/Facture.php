<?php

namespace App\Models\Central;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Facture émise à un établissement pour un abonnement. */
class Facture extends ModeleCentral
{
    public const STATUT_BROUILLON = 'brouillon';

    public const STATUT_EMISE = 'emise';

    public const STATUT_PAYEE = 'payee';

    public const STATUT_ANNULEE = 'annulee';

    public const STATUTS = [
        self::STATUT_BROUILLON,
        self::STATUT_EMISE,
        self::STATUT_PAYEE,
        self::STATUT_ANNULEE,
    ];

    protected $table = 'factures';

    protected $fillable = [
        'etablissement_id',
        'abonnement_id',
        'numero',
        'montant',
        'devise',
        'emise_le',
        'echeance_le',
        'payee_le',
        'statut',
        'moyen_paiement',
        'reference_paiement',
        'notes',
    ];

    protected $casts = [
        'montant' => 'decimal:2',
        // `date:Y-m-d` : des dates sans heure. Le cast `date` nu les sérialise
        // en UTC et décale d'un jour l'affichage dans un fuseau à l'est (Douala).
        'emise_le' => 'date:Y-m-d',
        'echeance_le' => 'date:Y-m-d',
        'payee_le' => 'date:Y-m-d',
    ];

    public function etablissement(): BelongsTo
    {
        return $this->belongsTo(Etablissement::class);
    }

    public function abonnement(): BelongsTo
    {
        return $this->belongsTo(Abonnement::class);
    }

    public function lignes(): HasMany
    {
        return $this->hasMany(FactureLigne::class)->orderBy('ordre');
    }

    public function estEnRetard(): bool
    {
        return $this->statut === self::STATUT_EMISE
            && $this->echeance_le !== null
            && $this->echeance_le->endOfDay()->isPast();
    }
}
