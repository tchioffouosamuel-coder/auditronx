<?php

namespace App\Services;

use App\Models\Parametre;
use DOMDocument;
use DOMNode;
use DOMXPath;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Recherche du matricule national d'un élève sur cartescolaire.cm.
 *
 * Le matricule national est attribué par le ministère, pas par
 * l'établissement : il ne se devine pas, il se recopie. Le saisir à la main
 * depuis la liste officielle, élève par élève, est long et se trompe d'un
 * chiffre sans qu'on le voie. On interroge donc le registre public par le nom
 * de l'élève, et l'utilisateur choisit la bonne ligne — c'est lui qui tranche,
 * jamais l'homonymie.
 *
 * Le code national de l'établissement (celui du registre, distinct du code
 * locataire de la plateforme) est un réglage par établissement : sans lui la
 * recherche porterait sur tout le pays.
 */
class MatriculeNational
{
    /** Clé du réglage dans `parametres` — le code de l'établissement au registre. */
    public const CLE_CODE_ETABLISSEMENT = 'matricule_national.code_etablissement';

    /**
     * Le registre répond en quelques secondes et change au rythme des
     * campagnes ministérielles : une demi-heure de cache évite de le
     * rinterroger pour chaque frappe sans jamais figer une donnée du jour.
     */
    private const CACHE_MINUTES = 30;

    /** Le registre met plusieurs secondes à répondre aux heures ouvrées. */
    private const TIMEOUT_SECONDES = 30;

    /** Le code de l'établissement au registre, ou '' tant qu'il n'est pas réglé. */
    public function codeEtablissement(): string
    {
        return trim(Parametre::get(self::CLE_CODE_ETABLISSEMENT, ''));
    }

    public function definirCodeEtablissement(string $code): string
    {
        Parametre::set(self::CLE_CODE_ETABLISSEMENT, trim($code));

        return $this->codeEtablissement();
    }

    /**
     * Les candidats du registre pour ce nom, dans l'établissement réglé.
     *
     * Un registre injoignable ou en erreur rend une liste vide plutôt qu'une
     * exception : la saisie manuelle du matricule reste possible, et un
     * service tiers en panne n'a pas à bloquer l'enregistrement d'un élève.
     *
     * @return array<int, array{etablissement: string, nom_complet: string, classe: string, date_naissance: string, sexe: string, matricule_national: string}>
     */
    public function rechercher(string $nom, ?string $codeExplicite = null): array
    {
        $nom = trim($nom);
        // Un code explicite (recherche « dans un autre établissement », choisi
        // dans le registre national) prime sur le code réglé de l'établissement.
        $code = $codeExplicite !== null && trim($codeExplicite) !== ''
            ? trim($codeExplicite)
            : $this->codeEtablissement();

        if ($nom === '' || $code === '') {
            return [];
        }

        $cle = 'matricule-national.'.Str::slug($code.'-'.$nom);
        $enCache = Cache::get($cle);
        if ($enCache !== null) {
            return $enCache;
        }

        try {
            $reponse = Http::withHeaders([
                // Le registre renvoie une page d'erreur aux clients sans
                // navigateur déclaré.
                'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/120.0.0.0 Safari/537.36',
                'Accept' => 'text/html,application/xhtml+xml',
                'Referer' => rtrim((string) config('services.cartescolaire.url'), '/').'/',
            ])
                ->timeout(self::TIMEOUT_SECONDES)
                ->get(config('services.cartescolaire.recherche'), [
                    '_token' => config('services.cartescolaire.token'),
                    'student_name' => $nom,
                    'school_code' => $code,
                ]);
        } catch (\Throwable $e) {
            // Registre injoignable (timeout de connexion, DNS, TLS…) : on ne
            // bloque pas la saisie — liste vide, et surtout PAS de 500. On
            // journalise pour le diagnostic, sans mettre l'échec en cache (pour
            // réessayer dès la frappe suivante plutôt que d'attendre 30 min).
            report($e);

            return [];
        }

        if (! $reponse->successful()) {
            return [];
        }

        $resultats = $this->analyser($reponse->body());
        Cache::put($cle, $resultats, now()->addMinutes(self::CACHE_MINUTES));

        return $resultats;
    }

    /**
     * Les lignes de résultat de la page du registre.
     *
     * Analyse en DOM plutôt qu'en expressions régulières : la page est écrite
     * à la main et son balisage n'est pas toujours refermé, ce qu'un parseur
     * tolère et qu'un motif de texte ne voit pas.
     *
     * @return array<int, array<string, string>>
     */
    private function analyser(string $html): array
    {
        $document = new DOMDocument;
        // Le registre produit du HTML5 approximatif : les avertissements de
        // libxml n'apprennent rien et noieraient le journal.
        $precedent = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8">'.$html);
        libxml_clear_errors();
        libxml_use_internal_errors($precedent);

        $xpath = new DOMXPath($document);
        $resultats = [];

        foreach ($xpath->query($this->chemin('result-item')) as $ligne) {
            $resultats[] = [
                'etablissement' => $this->texte($xpath, $ligne, 'profile-info', 'title'),
                'nom_complet' => $this->texte($xpath, $ligne, 'profile-info', 'subtitle'),
                'classe' => $this->texte($xpath, $ligne, 'student-class'),
                'date_naissance' => $this->texte($xpath, $ligne, 'student-year'),
                'sexe' => $this->texte($xpath, $ligne, 'gender'),
                'matricule_national' => $this->texte($xpath, $ligne, 'actual-matricule'),
            ];
        }

        // Une ligne sans matricule n'apporte rien à la saisie : c'est
        // justement la valeur qu'on vient chercher.
        return array_values(array_filter($resultats, fn (array $r) => $r['matricule_national'] !== ''));
    }

    /**
     * Chemin XPath vers un descendant portant toutes ces classes CSS, de
     * proche en proche (`.a .b` en sélecteur CSS).
     */
    private function chemin(string ...$classes): string
    {
        return collect($classes)
            ->map(fn (string $classe) => sprintf(
                "descendant::*[contains(concat(' ', normalize-space(@class), ' '), ' %s ')]",
                $classe,
            ))
            ->implode('/');
    }

    /** Le texte du premier descendant correspondant, ou '' s'il n'y en a pas. */
    private function texte(DOMXPath $xpath, DOMNode $contexte, string ...$classes): string
    {
        $trouve = $xpath->query($this->chemin(...$classes), $contexte)->item(0);

        return $trouve === null ? '' : trim(preg_replace('/\s+/u', ' ', $trouve->textContent));
    }
}
