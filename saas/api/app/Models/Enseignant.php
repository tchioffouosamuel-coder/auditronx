<?php

namespace App\Models;

use App\Services\ReferentielPersonnel;
use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Laravel\Sanctum\HasApiTokens;

/**
 * Principal authentifiable côté device (app mobile) — distinct de User (backoffice).
 * Implémente Authenticatable pour un fonctionnement correct avec le guard Sanctum
 * (Sanctum::actingAs, Auth::user(), etc.), pas seulement la résolution de token brute.
 */
class Enseignant extends Model implements AuthenticatableContract
{
    use Authenticatable, HasApiTokens, HasFactory, SoftDeletes;

    /**
     * Mot de passe attribué à toute fiche créée sans mot de passe explicite.
     *
     * L'activation de l'app mobile exige téléphone + mot de passe
     * (`DeviceController::requestActivation`) et refuse une fiche dont le mot
     * de passe est nul, avec le message « Identifiants invalides ». Une fiche
     * créée sans mot de passe était donc inutilisable, sans que rien ne le
     * signale ni à l'administration ni à l'enseignant. La valeur est
     * volontairement connue et commune : c'est un amorçage, à changer à la
     * première connexion.
     */
    public const MOT_DE_PASSE_PAR_DEFAUT = 'ChangeMe123!';

    /**
     * Règles du service hebdomadaire (heures dues, abattement en heures, prise
     * de service), communes à la fiche, aux actions groupées et aux imports.
     */
    public const REGLES_SERVICE = [
        'heures_dues' => ['nullable', 'integer', 'min:0', 'max:60'],
        'abattement' => ['nullable', 'integer', 'min:0', 'max:60'],
        'date_prise_service' => ['nullable', 'date_format:Y-m-d', 'after:1950-01-01', 'before_or_equal:today'],
    ];

    protected $fillable = [
        'nom',
        'matricule',
        'email',
        'fonction',
        'fonction_id',
        'section',
        'section_id',
        'specialite_id',
        'grade',
        'tel',
        'heures_dues',
        'abattement',
        'date_prise_service',
        'rfid_uid',
        'password',
        'est_admin',
    ];

    protected $hidden = ['password'];

    protected $casts = [
        'section_id' => 'integer',
        'fonction_id' => 'integer',
        'password' => 'hashed',
        'est_admin' => 'boolean',
        'heures_dues' => 'integer',
        'abattement' => 'integer',
        'date_prise_service' => 'date:Y-m-d',
    ];

    /** `section` et `fonction` (texte) sont la copie du nom de l'enregistrement lié. */
    protected static function booted(): void
    {
        static::saving(fn (Enseignant $enseignant) => ReferentielPersonnel::synchroniser($enseignant));
    }

    /** Spécialité « de base » (affectation MINESEC) ; les matières réellement
     *  enseignées peuvent déborder de cette spécialité (attribution locale). */
    public function specialite(): BelongsTo
    {
        return $this->belongsTo(Specialite::class);
    }

    public function activationRequests(): HasMany
    {
        return $this->hasMany(DeviceActivationRequest::class);
    }

    public function presences(): HasMany
    {
        return $this->hasMany(Presence::class);
    }

    public function emploiDuTemps(): HasMany
    {
        return $this->hasMany(EmploiDuTemps::class);
    }

    /**
     * Plages de présence attendues d'un personnel dont l'activité est
     * générale. Non vide, elle prime sur `emploiDuTemps` et sur l'horaire
     * administratif global pour tout le calcul d'assiduité.
     */
    public function emploiDuTempsSpecial(): HasMany
    {
        return $this->hasMany(EmploiDuTempsSpecial::class);
    }

    public function signalements(): HasMany
    {
        return $this->hasMany(Signalement::class);
    }

    public function devices(): HasMany
    {
        return $this->hasMany(Device::class, 'teacher_id');
    }

    public function otps(): HasMany
    {
        return $this->hasMany(Otp::class, 'teacher_id');
    }

    public function cahierTexteEntrees(): HasMany
    {
        return $this->hasMany(CahierTexteEntree::class);
    }

    public function visageEmbedding(): HasOne
    {
        return $this->hasOne(VisageEmbedding::class)->whereNull('revoked_at');
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(TeacherNotification::class);
    }
}
