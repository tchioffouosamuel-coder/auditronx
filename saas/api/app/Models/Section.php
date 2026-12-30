<?php

namespace App\Models;

use App\Services\ReferentielPersonnel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Section d'un système d'enseignement : niveau intermédiaire entre le système
 * et la spécialité. Chaque établissement crée ses propres sections sous un
 * système qu'il a activé.
 *
 * Une seule section vit hors système (`systeme_id` nul) : « Administration »,
 * qui rassemble le personnel administratif et ne se modifie pas.
 */
class Section extends Model
{
    use HasFactory;

    protected $fillable = ['systeme_id', 'code', 'nom', 'actif', 'ordre'];

    protected $casts = ['systeme_id' => 'integer', 'actif' => 'boolean', 'ordre' => 'integer'];

    protected static function booted(): void
    {
        // La copie du nom sur les fiches suit le renommage, ainsi que le groupe
        // texte des accréditations : un censeur ne doit pas perdre sa section.
        // Avant l'écriture : « STT » ne désigne « Section STT » que tant qu'elle
        // porte ce nom.
        static::updating(function (Section $section) {
            if ($section->isDirty('nom')) {
                Accreditation::whereNotNull('groupe')->where('groupe', '!=', '*')->get()
                    ->filter(fn (Accreditation $a) => ReferentielPersonnel::section($a->groupe)?->id === $section->id)
                    ->each(fn (Accreditation $a) => $a->update(['groupe' => $section->nom]));
                Enseignant::withTrashed()->where('section_id', $section->id)->update(['section' => $section->nom]);
            }
        });
    }

    public function systeme(): BelongsTo
    {
        return $this->belongsTo(Systeme::class);
    }

    public function enseignants(): HasMany
    {
        return $this->hasMany(Enseignant::class);
    }

    public function specialites(): HasMany
    {
        return $this->hasMany(Specialite::class);
    }

    /** Départements (groupes de matières transversales) de cette section. */
    public function departements(): HasMany
    {
        return $this->hasMany(Departement::class);
    }
}
