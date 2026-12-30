<?php

namespace App\Services;

use App\Models\Enseignant;
use App\Models\Fonction;
use App\Models\Section;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Relie la fiche du personnel à ses référentiels, Section et Fonction.
 *
 * `section_id` et `fonction_id` font foi ; les colonnes texte `section` et
 * `fonction` n'en sont que la copie du nom, tenue par Enseignant, Section et
 * Fonction. Ce service sert là où seul un texte est connu : import Excel,
 * application mobile déjà installée, groupe texte d'une accréditation.
 */
class ReferentielPersonnel
{
    /** Une même section porte des noms variables (« STT », « Secteur Commercial »…). L'ordre compte. */
    private const FAMILLES_SECTION = [
        'administration' => '/^admin/',
        'industrielle' => '/\bindustr/',
        'commerciale' => '/\bstt\b|\bcommerc|\btertiaire/',
        'francophone' => '/\bfrancophone/',
        'anglophone' => '/\banglophone/',
        'generale' => '/\bgenera(l|ux)/',
    ];

    /** Titre usuel => [variantes normalisées, famille, niveau, administrative]. */
    public const FONCTIONS_USUELLES = [
        'Proviseur' => [['proviseur'], 'Direction', 1, true],
        'Censeur' => [['censeur', 'cenceur'], 'Direction', 2, true],
        'Chef de Travaux' => [['chef travaux', 'chef de travaux', 'chef des travaux'], 'Direction', 2, true],
        'Surveillant Général' => [['surveillant general', 'surveillante generale', 'sg'], 'Vie scolaire', 3, true],
        'Intendant' => [['intendant', 'intendante'], 'Services financiers', 4, true],
        'Économe' => [['econome'], 'Services financiers', 4, true],
        'Conseiller d’Orientation' => [['conseiller d orientation', 'conseille d orientation', 'conseillere d orientation'], 'Orientation', 4, true],
        'Secrétaire' => [['secretaire'], 'Appui', 5, true],
        'Animateur Pédagogique' => [['animateur pedagogique', 'animatrice pedagogique', 'ap'], 'Enseignement', 6, false],
        'Enseignant' => [['enseignant', 'enseignante', 'eseignant', 'ens'], 'Enseignement', 7, false],
    ];

    /** Minuscules sans accents ni ponctuation. */
    public static function normaliser(?string $texte): string
    {
        return trim(preg_replace('/[^a-z0-9]+/', ' ', strtolower(Str::ascii((string) $texte))));
    }

    public static function familleSection(?string $texte): ?string
    {
        $cle = self::normaliser($texte);
        foreach (self::FAMILLES_SECTION as $famille => $motif) {
            if (preg_match($motif, $cle)) {
                return $famille;
            }
        }

        return null;
    }

    /**
     * La section désignée par un texte : par son nom, son code, puis sa
     * famille. À égalité, celle d'un système activé l'emporte.
     */
    public static function section(?string $texte): ?Section
    {
        $cle = self::normaliser($texte);
        if ($cle === '') {
            return null;
        }

        $sections = Section::with('systeme')->orderBy('systeme_id')->orderBy('ordre')->orderBy('id')->get()
            ->sortByDesc(fn (Section $s) => (bool) $s->systeme?->actif)->values();
        $famille = self::familleSection($texte);

        return $sections->first(fn (Section $s) => self::normaliser($s->nom) === $cle)
            ?? $sections->first(fn (Section $s) => self::normaliser($s->code) === $cle)
            ?? ($famille ? $sections->first(fn (Section $s) => self::familleSection($s->nom) === $famille) : null);
    }

    /** La fonction désignée par un texte, créée si l'établissement ne la connaît pas encore. */
    public static function fonction(?string $texte): ?Fonction
    {
        $texte = trim((string) $texte);
        $cle = self::normaliser($texte);
        if ($cle === '') {
            return null;
        }

        $fonctions = Fonction::orderBy('id')->get();
        if ($connue = $fonctions->first(fn (Fonction $f) => self::normaliser($f->nom) === $cle)) {
            return $connue;
        }

        foreach (self::FONCTIONS_USUELLES as $nom => [$variantes, $famille, $niveau, $administrative]) {
            if (in_array($cle, $variantes, true)) {
                return $fonctions->first(fn (Fonction $f) => in_array(self::normaliser($f->nom), $variantes, true))
                    ?? Fonction::create(compact('nom', 'famille', 'niveau', 'administrative'));
            }
        }

        return Fonction::create(['nom' => $texte]);
    }

    /** Restreint une requête Enseignant à la section désignée par un texte. */
    public static function filtrerSection(Builder $requete, string $texte): Builder
    {
        $id = self::section($texte)?->id;

        return $requete->where(fn (Builder $q) => $q
            ->whereRaw('LOWER(TRIM(section)) = LOWER(?)', [trim($texte)])
            ->when($id, fn (Builder $q) => $q->orWhere('section_id', $id)));
    }

    /** L'enseignant relève-t-il de la section désignée par ce texte ? Pendant de filtrerSection. */
    public static function estDeLaSection(Enseignant $enseignant, ?string $texte): bool
    {
        if (mb_strtolower(trim((string) $enseignant->section)) === mb_strtolower(trim((string) $texte))) {
            return true;
        }

        return $enseignant->section_id !== null && self::section($texte)?->id === $enseignant->section_id;
    }

    /**
     * Pose les liens (et leur copie texte) d'une fiche en cours
     * d'enregistrement. Un identifiant modifié prime ; sinon un texte modifié
     * est recherché dans le référentiel.
     */
    public static function synchroniser(Enseignant $e): void
    {
        foreach (['section' => Section::class, 'fonction' => Fonction::class] as $champ => $modele) {
            $cle = "{$champ}_id";
            // Sur une fiche neuve, un identifiant vide ne dit rien : le texte décide.
            $idChange = $e->isDirty($cle) && ($e->exists || $e->{$cle} !== null);

            if ($idChange) {
                $e->{$champ} = $e->{$cle} === null ? null : $modele::whereKey($e->{$cle})->value('nom');
            } elseif ($e->isDirty($champ)) {
                $trouve = self::{$champ}($e->{$champ});
                $e->{$cle} = $trouve?->id;
                $e->{$champ} = $trouve?->nom ?? $e->{$champ};
            }
        }
    }
}
