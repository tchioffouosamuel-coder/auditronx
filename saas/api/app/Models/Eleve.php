<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Storage;

/**
 * Élève (§bulletins APC) — l'identité seule : la classe, l'année et le statut
 * vivent dans [Inscription].
 */
class Eleve extends Model
{
    use HasFactory;

    public const SEXE_FEMININ = 'F';

    public const SEXE_MASCULIN = 'M';

    public const SEXES = [self::SEXE_FEMININ, self::SEXE_MASCULIN];

    protected $fillable = [
        'matricule',
        'matricule_national',
        'nom',
        'prenoms',
        'sexe',
        'date_naissance',
        'lieu_naissance',
        'telephone',
        'photo_path',
        'photo_updated_at',
    ];

    // `date:Y-m-d` et non `date` : une date de naissance n'a pas d'heure, et
    // le cast `date` nu la sérialise en UTC (minuit à Douala → 23 h la veille),
    // ce qui affichait le 16/08 comme 15/08. Le format fige la sortie JSON en
    // `Y-m-d`, sans conversion de fuseau.
    protected $casts = [
        'date_naissance' => 'date:Y-m-d',
        'photo_updated_at' => 'datetime',
    ];

    protected $appends = ['nom_complet', 'photo_url'];

    public function inscriptions(): HasMany
    {
        return $this->hasMany(Inscription::class);
    }

    /**
     * L'inscription d'une année donnée, celle en cours par défaut. Un élève
     * n'en a qu'une par année (clé naturelle de la table).
     */
    public function inscription(?string $anneeScolaire = null): HasOne
    {
        return $this->hasOne(Inscription::class)
            ->where('annee_scolaire', $anneeScolaire ?? \App\Services\AnneeScolaire::courante());
    }

    /**
     * Ce qu'imprime la ligne « Nom de l'Élève » du bulletin : le nom de
     * famille d'abord, comme sur les listes d'appel.
     */
    public function getNomCompletAttribute(): string
    {
        return trim($this->nom.' '.(string) $this->prenoms);
    }

    /**
     * URL publique de la photo de l'élève, ou null si aucune.
     *
     * Même disque que les photos de pointage (`public_direct`, voir
     * [AttendanceRecorder]) : il écrit directement sous `public/tenants/{code}`
     * sans passer par `storage:link`, désactivé sur l'hébergement de prod. Un
     * suffixe de version tiré de `photo_updated_at` casse le cache du
     * navigateur après un remplacement — l'URL du fichier, elle, ne change pas.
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
