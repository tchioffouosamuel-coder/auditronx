<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * Candidat libre (§photos & carte scolaire) — l'identité et le contexte
 * d'examen d'une personne qui se présente sans être élève régulier.
 *
 * Fiche autonome : contrairement à [Eleve], aucun rattachement à une classe ni
 * à une inscription. Le cloisonnement entre établissements est assuré par la
 * base locataire, pas par une colonne.
 */
class CandidatLibre extends Model
{
    use HasFactory;

    protected $table = 'candidats_libres';

    public const SEXE_FEMININ = 'F';

    public const SEXE_MASCULIN = 'M';

    public const SEXES = [self::SEXE_FEMININ, self::SEXE_MASCULIN];

    protected $fillable = [
        'numero_candidat',
        'nom',
        'prenoms',
        'sexe',
        'date_naissance',
        'lieu_naissance',
        'telephone',
        'examen',
        'serie',
        'photo_path',
        'photo_updated_at',
    ];

    // `date:Y-m-d` et non `date` : voir [Eleve] — le cast nu sérialiserait en
    // UTC et décalerait la date de naissance d'un jour.
    protected $casts = [
        'date_naissance' => 'date:Y-m-d',
        'photo_updated_at' => 'datetime',
    ];

    protected $appends = ['nom_complet', 'photo_url'];

    public function getNomCompletAttribute(): string
    {
        return trim($this->nom.' '.(string) $this->prenoms);
    }

    /**
     * URL publique de la photo, ou null si aucune.
     *
     * Même disque et même logique de cache-busting que [Eleve::getPhotoUrlAttribute] :
     * `public_direct` écrit sous `public/tenants/{code}` sans `storage:link`, et
     * un suffixe de version tiré de `photo_updated_at` casse le cache après un
     * remplacement.
     */
    public function getPhotoUrlAttribute(): ?string
    {
        if (! $this->photo_path) {
            return null;
        }

        $url = Storage::disk('public_direct')->url($this->photo_path);

        return $this->photo_updated_at
            ? $url.'?v='.$this->photo_updated_at->timestamp
            : $url;
    }
}
