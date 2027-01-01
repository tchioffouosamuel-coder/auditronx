<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BorneWifiConfig;
use App\Services\BaremeApc;
use App\Services\BaremeClassique;
use App\Services\BaremeDistinctions;
use App\Services\BaremeSanctions;
use App\Services\EnteteEtablissement;
use App\Services\GrilleHoraire;
use App\Services\AnneeScolaire;
use App\Services\HoraireAttendu;
use App\Services\PointageParametre;
use App\Services\TrimestresOuverts;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Configuration (§4.2) — grille horaire, horaire fixe du personnel
 * administratif et en-tête des documents.
 */
class ParametreController extends Controller
{
    /** GET /api/parametres/reseaux-borne */
    public function reseauxBorne()
    {
        $config = BorneWifiConfig::query()->first();
        $reseaux = $config?->reseaux ?? [];

        return response()->json([
            'reseaux' => array_map(
                fn (int $index) => [
                    'ssid' => $reseaux[$index]['ssid'] ?? '',
                    'mot_de_passe_configure' => ! empty($reseaux[$index]['mot_de_passe']),
                ],
                range(0, 4),
            ),
            'updated_at' => $config?->updated_at,
        ]);
    }

    /** PUT /api/parametres/reseaux-borne */
    public function definirReseauxBorne(Request $request)
    {
        $data = $request->validate([
            'reseaux' => ['required', 'array', 'size:5'],
            'reseaux.*' => ['required', 'array:ssid,mot_de_passe'],
            'reseaux.*.ssid' => ['present', 'nullable', 'string', 'max:31'],
            'reseaux.*.mot_de_passe' => ['sometimes', 'nullable', 'string', 'max:64'],
        ]);

        $config = BorneWifiConfig::query()->first();
        $reseauxExistants = $config?->reseaux ?? [];
        $reseaux = [];

        foreach (array_values($data['reseaux']) as $index => $reseau) {
            $ssid = trim($reseau['ssid'] ?? '');
            if ($ssid === '') {
                continue;
            }

            $motDePasse = $reseau['mot_de_passe'] ?? '';
            if ($motDePasse === '') {
                if (($reseauxExistants[$index]['ssid'] ?? null) !== $ssid
                    || empty($reseauxExistants[$index]['mot_de_passe'])) {
                    throw ValidationException::withMessages([
                        "reseaux.{$index}.mot_de_passe" => [
                            'Un mot de passe est requis pour chaque nouveau réseau WiFi.',
                        ],
                    ]);
                }
                $motDePasse = $reseauxExistants[$index]['mot_de_passe'];
            } elseif (strlen($motDePasse) < 8) {
                throw ValidationException::withMessages([
                    "reseaux.{$index}.mot_de_passe" => [
                        'Le mot de passe WiFi doit contenir au moins 8 caractères.',
                    ],
                ]);
            }

            $reseaux[$index] = [
                'ssid' => $ssid,
                'mot_de_passe' => $motDePasse,
            ];
        }

        if ($reseaux === []) {
            throw ValidationException::withMessages([
                'reseaux' => ['Configurez au moins un réseau WiFi.'],
            ]);
        }

        $config = BorneWifiConfig::query()->updateOrCreate(
            ['id' => 1],
            ['reseaux' => $reseaux],
        );

        return response()->json([
            'reseaux' => array_map(
                fn (int $index) => [
                    'ssid' => $reseaux[$index]['ssid'] ?? '',
                    'mot_de_passe_configure' => ! empty($reseaux[$index]['mot_de_passe']),
                ],
                range(0, 4),
            ),
            'updated_at' => $config->updated_at,
        ]);
    }

    /**
     * GET /api/parametres/grille-horaire
     *
     * La durée d'une période : elle décide de l'heure de fin déduite d'un
     * nombre de périodes à la saisie d'un créneau, et du nombre de périodes
     * d'une plage dans les bilans d'assiduité. Les formulaires web et mobile
     * la lisent ici plutôt que de la tenir en dur.
     */
    public function grilleHoraire()
    {
        return response()->json([
            'duree_periode_minutes' => GrilleHoraire::dureePeriodeMinutes(),
            'duree_periode_min' => GrilleHoraire::DUREE_PERIODE_MIN,
            'duree_periode_max' => GrilleHoraire::DUREE_PERIODE_MAX,
        ]);
    }

    /**
     * PUT /api/parametres/grille-horaire
     *
     * Changer la durée ne retouche pas les créneaux déjà saisis : leurs
     * couples début/fin restent ce qu'ils sont, c'est leur décompte en
     * périodes qui suit la nouvelle valeur.
     */
    public function definirGrilleHoraire(Request $request)
    {
        $data = $request->validate([
            'duree_periode_minutes' => [
                'required',
                'integer',
                'between:'.GrilleHoraire::DUREE_PERIODE_MIN.','.GrilleHoraire::DUREE_PERIODE_MAX,
            ],
        ]);

        GrilleHoraire::definirDureePeriode((int) $data['duree_periode_minutes']);

        return $this->grilleHoraire();
    }

    /** GET /api/parametres/horaires-administratifs */
    public function horairesAdministratifs(HoraireAttendu $horaires)
    {
        return response()->json($horaires->parametresAdministratifs());
    }

    /** PUT /api/parametres/horaires-administratifs */
    public function definirHorairesAdministratifs(Request $request, HoraireAttendu $horaires)
    {
        $data = $request->validate([
            'jours' => ['required', 'array', 'min:1'],
            'jours.*' => ['integer', 'between:1,7', 'distinct'],
            'heure_debut' => ['required', 'date_format:H:i'],
            'heure_fin' => ['required', 'date_format:H:i', 'after:heure_debut'],
        ]);

        $horaires->definirParametresAdministratifs($data['jours'], $data['heure_debut'], $data['heure_fin']);

        return response()->json($horaires->parametresAdministratifs());
    }

    /** GET /api/parametres/entete-etablissement */
    public function enteteEtablissement(EnteteEtablissement $entete)
    {
        // `ville` complète les valeurs pour le « Fait à … le … » des documents
        // générés côté client (listes d'élèves en PDF / Word).
        return response()->json($entete->valeurs() + ['ville' => $entete->ville()]);
    }

    /**
     * PUT /api/parametres/entete-etablissement
     *
     * Tous les champs sont facultatifs — un en-tête se remplit par étapes, et
     * une administration qui ne dépend d'aucune délégation laisse la ligne
     * vide. La chaîne vide est donc une valeur valide, pas un oubli.
     */
    public function definirEnteteEtablissement(Request $request, EnteteEtablissement $entete)
    {
        $regles = [];
        foreach (array_keys(EnteteEtablissement::CHAMPS) as $champ) {
            $regles[$champ] = ['sometimes', 'nullable', 'string', 'max:150'];
        }

        // Les lignes libres : chaque colonne est une liste ordonnée, envoyée
        // en entier. C'est ce qui permet d'en ajouter, d'en retirer et de les
        // réordonner en une seule requête — un ordre ne se décrit pas champ
        // par champ.
        $regles['lignes'] = ['sometimes', 'array'];
        foreach (['gauche', 'droite'] as $colonne) {
            $regles["lignes.{$colonne}"] = ['sometimes', 'array', 'max:20'];
            $regles["lignes.{$colonne}.*.texte"] = ['required', 'string', 'max:150'];
            $regles["lignes.{$colonne}.*.cle"] = [
                'nullable',
                'string',
                'in:'.implode(',', array_keys(EnteteEtablissement::CHAMPS)),
            ];
        }

        return response()->json($entete->definir($request->validate($regles)));
    }

    /**
     * POST /api/parametres/entete-etablissement/logo
     *
     * Le logo coiffait les documents depuis un `public/logo.png` unique :
     * l'application étant multi-établissements, chacun imprimait celui d'un
     * autre. Il s'envoie donc comme un fichier, rangé dans le stockage propre
     * à l'établissement.
     */
    public function definirLogoEtablissement(Request $request, EnteteEtablissement $entete)
    {
        $request->validate([
            'logo' => [
                'required',
                'image',
                'mimes:'.implode(',', EnteteEtablissement::LOGO_EXTENSIONS),
                // Un logo d'en-tête s'imprime sur quelques centimètres : au
                // delà, c'est le poids des PDF qu'on alourdit pour rien.
                'max:2048',
            ],
        ]);

        return response()->json([
            'logo_url' => $entete->definirLogo($request->file('logo')),
        ]);
    }

    /** DELETE /api/parametres/entete-etablissement/logo */
    public function supprimerLogoEtablissement(EnteteEtablissement $entete)
    {
        $entete->supprimerLogo();

        return response()->json(['logo_url' => null]);
    }

    /**
     * GET /api/parametres/bareme-apc
     *
     * Barème des bulletins de compétences : seuil de réussite, répartition
     * UEA / épreuve intégratrice et bornes des mentions. Lu sans restriction
     * de rôle — les écrans de saisie des notes en ont besoin pour afficher la
     * note finale au fur et à mesure de la frappe.
     */
    public function baremeApc()
    {
        return response()->json(BaremeApc::valeurs());
    }

    /**
     * PUT /api/parametres/bareme-apc
     *
     * Changer le barème ne retouche aucun bulletin déjà généré : ceux-ci
     * portent leurs propres lignes figées. Seuls les calculs à venir suivent.
     */
    public function definirBaremeApc(Request $request)
    {
        $regles = [
            'seuil_reussite' => ['sometimes', 'numeric', 'between:0,'.BaremeApc::NOTE_MAXIMALE],
            // Une part d'UEA de 0 ou de 100 viderait l'une des deux colonnes
            // du bulletin de toute signification.
            'bareme_uea' => ['sometimes', 'integer', 'between:1,'.(BaremeApc::NOTE_MAXIMALE - 1)],
            'nombre_trimestres' => ['sometimes', 'integer', 'between:1,6'],
            'mentions' => ['sometimes', 'array'],
        ];

        foreach (array_keys(BaremeApc::MENTIONS) as $lettre) {
            $regles["mentions.{$lettre}"] = ['required_with:mentions', 'numeric', 'between:0,'.BaremeApc::NOTE_MAXIMALE];
        }

        $data = $request->validate($regles);

        // Les mentions se lisent de haut en bas : des bornes qui ne décroissent
        // pas classeraient toutes les notes dans la dernière lettre.
        if (isset($data['mentions'])) {
            // Remises dans l'ordre des lettres : le corps de la requête JSON
            // n'a aucune raison d'arriver trié.
            $bornes = array_map(
                fn (string $lettre) => (float) $data['mentions'][$lettre],
                array_keys(BaremeApc::MENTIONS),
            );
            for ($i = 1; $i < count($bornes); $i++) {
                if ($bornes[$i] >= $bornes[$i - 1]) {
                    return response()->json([
                        'message' => 'Les bornes des mentions doivent décroître de A vers E.',
                        'errors' => ['mentions' => ['Les bornes des mentions doivent décroître de A vers E.']],
                    ], 422);
                }
            }
        }

        return response()->json(BaremeApc::definir($data));
    }

    /**
     * GET /api/parametres/bareme-classique
     *
     * Barème de l'ancien système (classique) : note /20, seuil de réussite,
     * nombre de trimestres et de séquences par trimestre, bornes des mentions.
     * Lu sans restriction de rôle — les écrans de saisie l'affichent.
     */
    public function baremeClassique()
    {
        return response()->json(BaremeClassique::valeurs());
    }

    /**
     * PUT /api/parametres/bareme-classique
     *
     * Comme le barème APC, le modifier ne retouche aucun bulletin déjà généré.
     */
    public function definirBaremeClassique(Request $request)
    {
        $data = $request->validate([
            'seuil_reussite' => ['sometimes', 'numeric', 'between:0,'.BaremeClassique::NOTE_MAXIMALE],
            'nombre_trimestres' => ['sometimes', 'integer', 'between:1,6'],
            'nombre_sequences' => ['sometimes', 'integer', 'between:1,6'],
            'mentions' => ['sometimes', 'array'],
        ]);

        // Les mentions se lisent de haut en bas : des bornes qui ne décroissent
        // pas classeraient toutes les notes dans la dernière.
        if (isset($data['mentions'])) {
            $bornes = [];
            foreach (array_keys(BaremeClassique::MENTIONS) as $libelle) {
                $valeur = $data['mentions'][$libelle] ?? null;
                if (! is_numeric($valeur) || $valeur < 0 || $valeur > BaremeClassique::NOTE_MAXIMALE) {
                    $message = 'Chaque borne de mention doit être une note entre 0 et '.BaremeClassique::NOTE_MAXIMALE.'.';

                    return response()->json(['message' => $message, 'errors' => ['mentions' => [$message]]], 422);
                }
                $bornes[] = (float) $valeur;
            }
            for ($i = 1; $i < count($bornes); $i++) {
                if ($bornes[$i] >= $bornes[$i - 1]) {
                    $message = 'Les bornes des mentions doivent décroître de la plus haute à la plus basse.';

                    return response()->json(['message' => $message, 'errors' => ['mentions' => [$message]]], 422);
                }
            }
        }

        return response()->json(BaremeClassique::definir($data));
    }

    /**
     * GET /api/parametres/sanctions-absences
     *
     * L'échelle des sanctions par heures d'absences non justifiées, appliquée
     * au bloc CONDUITE des bulletins (voir BaremeSanctions).
     */
    public function sanctionsAbsences()
    {
        return response()->json(BaremeSanctions::valeurs());
    }

    /**
     * PUT /api/parametres/sanctions-absences
     *
     * Remplace l'échelle. Comme le barème, changer l'échelle ne retouche aucun
     * bulletin déjà calculé : seuls les calculs suivants la suivent.
     */
    public function definirSanctionsAbsences(Request $request)
    {
        $data = $request->validate([
            'echelle' => ['present', 'array', 'max:20'],
            'echelle.*.min' => ['required', 'integer', 'between:0,999'],
            'echelle.*.max' => ['nullable', 'integer', 'between:0,999'],
            'echelle.*.libelle' => ['required', 'string', 'max:100'],
        ]);

        return response()->json(BaremeSanctions::definir($data['echelle']));
    }

    /**
     * GET /api/parametres/distinctions
     *
     * Barème du tableau d'honneur : seuils de moyenne pour chaque distinction
     * et plafond d'heures d'absences non justifiées (voir BaremeDistinctions).
     */
    public function distinctions()
    {
        return response()->json(BaremeDistinctions::valeurs());
    }

    /** PUT /api/parametres/distinctions */
    public function definirDistinctions(Request $request)
    {
        $data = $request->validate([
            'tableau_honneur' => ['required', 'numeric', 'between:0,'.BaremeApc::NOTE_MAXIMALE],
            'encouragements' => ['required', 'numeric', 'between:0,'.BaremeApc::NOTE_MAXIMALE],
            'felicitations' => ['required', 'numeric', 'between:0,'.BaremeApc::NOTE_MAXIMALE],
            'heures_nj_max' => ['nullable', 'integer', 'between:0,999'],
        ]);

        return response()->json(BaremeDistinctions::definir($data));
    }

    /**
     * GET /api/parametres/trimestres?annee=
     *
     * Les trimestres ouverts à la saisie pour une année (la courante par
     * défaut). Par défaut, seul le premier l'est.
     */
    public function trimestres(Request $request)
    {
        $annee = AnneeScolaire::normalise($request->query('annee')) ?? AnneeScolaire::courante();

        return response()->json([
            'annee' => $annee,
            'nombre_trimestres' => BaremeApc::nombreTrimestres(),
            'ouverts' => TrimestresOuverts::ouverts($annee),
        ]);
    }

    /**
     * PUT /api/parametres/trimestres
     *
     * Fixe les trimestres ouverts d'une année. Un enseignant ne saisit de notes
     * que dans un trimestre ouvert (NoteModuleController).
     */
    public function definirTrimestres(Request $request)
    {
        $data = $request->validate([
            'annee' => ['nullable', 'string', 'max:'.AnneeScolaire::LONGUEUR_MAX],
            'ouverts' => ['present', 'array'],
            'ouverts.*' => ['integer', 'between:1,'.BaremeApc::nombreTrimestres()],
        ]);

        $annee = AnneeScolaire::normalise($data['annee'] ?? null) ?? AnneeScolaire::courante();

        return response()->json([
            'annee' => $annee,
            'nombre_trimestres' => BaremeApc::nombreTrimestres(),
            'ouverts' => TrimestresOuverts::definir($annee, $data['ouverts']),
        ]);
    }

    /**
     * GET /api/parametres/pointage
     *
     * Le pointage est-il requis pour accéder à l'appel et au cahier de texte ?
     * Lu sans restriction de rôle : l'app enseignant en a besoin pour savoir si
     * elle doit verrouiller ces écrans tant que la présence n'est pas pointée.
     */
    public function pointage()
    {
        return response()->json(PointageParametre::valeurs());
    }

    /** PUT /api/parametres/pointage */
    public function definirPointage(Request $request)
    {
        $data = $request->validate([
            'pointage_requis' => ['required', 'boolean'],
        ]);

        PointageParametre::definir((bool) $data['pointage_requis']);

        return response()->json(PointageParametre::valeurs());
    }

    /**
     * GET /api/parametres/examens — codes d'établissement aux examens officiels.
     * OBC (Office du Baccalauréat du Cameroun) et DECC (Direction des Examens,
     * Concours et Certifications) identifient l'établissement comme centre ;
     * ils s'impriment sur les documents et photos d'examen.
     */
    /**
     * Codes d'établissement aux examens, par organe et par statut du candidat :
     * `code_*` pour les candidats réguliers (CR), `code_cl_*` pour les candidats
     * libres (CL) — qui ont un numéro de centre distinct par organe.
     */
    private const CLES_EXAMENS = [
        'code_gce' => 'examens.code_etablissement_gce',
        'code_obc' => 'examens.code_etablissement_obc',
        'code_decc' => 'examens.code_etablissement_decc',
        'code_cl_gce' => 'examens.code_cl_gce',
        'code_cl_obc' => 'examens.code_cl_obc',
        'code_cl_decc' => 'examens.code_cl_decc',
    ];

    public function examens()
    {
        $valeurs = [];
        foreach (self::CLES_EXAMENS as $champ => $cle) {
            $valeurs[$champ] = \App\Models\Parametre::get($cle, '');
        }

        return response()->json($valeurs);
    }

    /** PUT /api/parametres/examens */
    public function definirExamens(Request $request)
    {
        $regles = [];
        foreach (array_keys(self::CLES_EXAMENS) as $champ) {
            $regles[$champ] = ['sometimes', 'nullable', 'string', 'max:50'];
        }
        $data = $request->validate($regles);

        foreach (self::CLES_EXAMENS as $champ => $cle) {
            if (array_key_exists($champ, $data)) {
                \App\Models\Parametre::set($cle, (string) $data[$champ]);
            }
        }

        return $this->examens();
    }
}
