<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Accreditation extends Model
{
    use HasFactory;

    /**
     * Sections considérées comme administratives.
     *
     * Comparaison par préfixe (`admin%`) et non par égalité : la colonne
     * `enseignants.section` est saisie à la main depuis des années et contient
     * des variantes ("Administration", "Adminstration"). Une égalité stricte
     * laissait passer les fautes de frappe, donc laissait fuiter des fiches
     * administratives vers des rôles censés ne pas les voir.
     */
    public const PREFIXE_SECTION_ADMINISTRATIVE = 'admin';

    protected $fillable = ['label', 'groupe', 'acces_total', 'niveau', 'exclut_administration', 'acces_technique', 'systeme', 'gere_scolarite'];

    protected $casts = [
        'acces_total' => 'boolean',
        'exclut_administration' => 'boolean',
        'acces_technique' => 'boolean',
        'systeme' => 'boolean',
        'gere_scolarite' => 'boolean',
    ];

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * Portée pédagogique : spécialités dont l'accréditation est responsable
     * (animateur pédagogique / censeur). Voir PerimetreEncadrement.
     */
    public function specialites(): BelongsToMany
    {
        return $this->belongsToMany(Specialite::class, 'accreditation_specialite')->withTimestamps();
    }

    /**
     * Portée disciplinaire : groupe de classes confié (surveillant général :
     * absences, justifications, sanctions des élèves de ces classes).
     */
    public function classes(): BelongsToMany
    {
        return $this->belongsToMany(Classe::class, 'accreditation_classe')->withTimestamps();
    }

    /**
     * Portée pédagogique transversale : groupe de départements confié. Un
     * département n'a pas de classe — le responsable n'anime que la pédagogie
     * des matières du département (et leurs enseignants). Voir
     * PerimetreEncadrement.
     */
    public function departements(): BelongsToMany
    {
        return $this->belongsToMany(Departement::class, 'accreditation_departement')->withTimestamps();
    }

    /** Ouvre-t-elle la gestion des accréditations et des comptes ? Voir EnsureAccreditationAdministrator. */
    public function administreLesAcces(): bool
    {
        return $this->estAccesTotal() && ! $this->exclutAdministration();
    }

    /**
     * L'accréditation gère-t-elle la scolarité (créer/modifier des classes,
     * ajouter ou inscrire des élèves, gérer leurs responsables) ?
     *
     * Les rôles purement pédagogiques (ex. section « Générale » : un groupe de
     * matières et d'enseignants, aucune classe) ont ce drapeau à `false` : ils
     * animent la pédagogie de leurs matières sans jamais toucher à la scolarité.
     * L'accès total l'emporte toujours (la Direction gère tout). Voir
     * EnsureGereScolarite.
     */
    public function gereScolarite(): bool
    {
        return $this->estAccesTotal() || (bool) $this->gere_scolarite;
    }

    /** Accréditation à périmètre total (direction/admin). */
    public function estAccesTotal(): bool
    {
        if ($this->acces_total) {
            return true;
        }

        // `groupe === '*'` : accès total hérité, reconnu tant que la phase 3 ne
        // l'a pas retiré — MAIS uniquement en l'absence de portée structurée.
        // Dès qu'on confie des spécialités/classes à l'accréditation (ex.
        // « Censeur STT »), cette portée prime sur le joker hérité. Sans cette
        // nuance, un `groupe = '*'` resté en base annulait tout le filtrage par
        // spécialité : `estAccesTotal()` renvoyait `true`, donc
        // `PerimetreEncadrement::classeIds()` renvoyait `null` (toutes les
        // classes) et le censeur voyait l'établissement entier.
        return $this->groupe === '*' && ! $this->aPorteeStructuree();
    }

    /**
     * L'accréditation décrit-elle sa portée par spécialités et/ou classes
     * (rôle pédagogique/disciplinaire structuré) ? Voir PerimetreEncadrement.
     */
    public function aPorteeStructuree(): bool
    {
        return $this->specialites()->exists() || $this->classes()->exists() || $this->departements()->exists();
    }

    /**
     * L'accréditation voit-elle les fiches du personnel administratif ?
     *
     * Les surveillants généraux ont un périmètre total sur le personnel
     * enseignant mais sont exclus de l'administration.
     */
    public function exclutAdministration(): bool
    {
        return (bool) $this->exclut_administration;
    }

    /**
     * L'accréditation ouvre-t-elle les détails techniques (appareils, bornes,
     * points QR, firmwares, WiFi des bornes) ?
     *
     * Volontairement indépendant de l'accès total : la Direction (`groupe` '*')
     * ne les voit pas sans ce drapeau. Seule l'accréditation « Conception » le
     * porte — c'est la décision produit, pas un oubli de câblage.
     */
    public function aAccesTechnique(): bool
    {
        return (bool) $this->acces_technique;
    }

    /** Une section donnée relève-t-elle de l'administration ? */
    public static function estSectionAdministrative(?string $section): bool
    {
        return str_starts_with(
            mb_strtolower(trim((string) $section)),
            self::PREFIXE_SECTION_ADMINISTRATIVE,
        );
    }
}
