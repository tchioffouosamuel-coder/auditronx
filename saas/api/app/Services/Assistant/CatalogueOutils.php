<?php

namespace App\Services\Assistant;

use App\Services\AnalyseNotes;

/**
 * Ce que l'assistant sait faire : une liste fermée de lectures de l'API.
 *
 * Trois règles pour en ajouter une :
 *  - la route est un GET **qui n'écrit rien** (`/conseil`, par exemple, régénère
 *    les bulletins : elle n'a pas sa place ici) ;
 *  - son contrôleur applique le périmètre de l'utilisateur ;
 *  - un paramètre de chemin est toujours un entier.
 */
class CatalogueOutils
{
    public const DOCUMENT = 'preparer_document';

    public const PROPOSER_AFFECTATION = 'preparer_affectation_matiere';

    public const CONSULTER = 'consulter';

    /**
     * Lectures d'appoint, regroupées en un seul outil : chacune vaut une ligne
     * de description au lieu d'un outil entier. Mêmes règles que ci-dessus.
     *
     * nom => [chemin, paramètres acceptés, description]
     */
    public const RESSOURCES = [
        'matieres' => ['/disciplines', [], 'matières, avec les classes où elles sont enseignées, le coefficient et l’enseignant'],
        'matiere_statistiques' => ['/disciplines/{id}/stats', ['annee', 'trimestre'], 'une matière (id) : programme, notes, assiduité des élèves'],
        'matieres_classe' => ['/classes/{id}/matieres', [], 'matières, coefficients et enseignants d’une classe classique (id)'],
        'modules_classe' => ['/classes/{id}/maquette', [], 'modules, crédits et enseignants d’une classe APC (id)'],
        'charges_enseignants' => ['/attributions/enseignants', [], 'pour chaque enseignant, ses matières et ses classes ; nombre de matières sans enseignant'],
        'attributions_classes' => ['/attributions', [], 'par classe, nombre de matières ou modules attribués ou non'],
        'fiche_personnel' => ['/personnel/{id}', [], 'fiche d’un membre du personnel (id) : fonction, section, grade, heures dues, emploi du temps'],
        'ponctualite' => ['/retards/classement-ponctualite', ['debut', 'fin', 'section'], 'classement de ponctualité du personnel'],
        'assiduite_mensuelle' => ['/assiduite/bilan-mensuel', ['mois', 'categorie'], 'assiduité du personnel sur un mois, par section'],
        'pointages_jour' => ['/assiduite/journal', ['date', 'section', 'categorie'], 'heures d’arrivée et de départ du personnel un jour donné'],
        'cahier_de_texte' => ['/cahier-texte/{id}', ['page'], 'cahier de texte d’un enseignant (id)'],
        'progression_programmes' => ['/fiche-progression', ['classe_id'], 'avancement des programmes, séances prévues et réalisées'],
        'conflits_emploi_du_temps' => ['/emplois/conflits', [], 'cours qui se chevauchent pour un enseignant ou une classe'],
        'ages_eleves' => ['/eleves/pyramide-ages', ['annee'], 'répartition des élèves par âge, sexe et classe'],
        'fonctions' => ['/fonctions', [], 'fonctions du personnel et nombre d’occupants'],
        'personnel_fonction' => ['/fonctions/{id}/personnel', [], 'personnel occupant une fonction (id)'],
        'specialites' => ['/specialites', ['page'], 'spécialités de l’établissement'],
        'sections' => ['/sections', ['page'], 'sections de l’établissement'],
        'classes' => ['/classes', ['page'], 'classes avec système de notation, cycle, spécialité et examen officiel'],
        'examens' => ['/examens', [], 'examens officiels'],
        'candidats_libres' => ['/candidats-libres', ['page'], 'candidats libres aux examens'],
        'jours_feries' => ['/feries', ['page'], 'jours fériés et congés'],
        'trimestres' => ['/parametres/trimestres', ['annee'], 'trimestres ouverts à la saisie'],
        'bareme_classique' => ['/parametres/bareme-classique', [], 'seuil de réussite et mentions, système classique'],
        'bareme_apc' => ['/parametres/bareme-apc', [], 'seuil de réussite et mentions, système APC'],
        'bareme_sanctions' => ['/parametres/sanctions-absences', [], 'sanctions prévues selon les heures d’absence'],
        'distinctions' => ['/parametres/distinctions', [], 'conditions du tableau d’honneur, encouragements et félicitations'],
    ];

    private const ANNEE = ['type' => 'string', 'description' => 'Année scolaire, ex. 2026/2027. Par défaut : l’année en cours.'];

    private const TRIMESTRE = ['type' => 'integer', 'description' => 'Trimestre : 1, 2 ou 3.'];

    private const CLASSE = ['type' => 'integer', 'description' => 'Identifiant de la classe, donné par lister_classes.'];

    private const PERSONNEL = ['type' => 'integer', 'description' => 'Identifiant du membre du personnel, donné par rechercher_personnel.'];

    private const DEBUT = ['type' => 'string', 'description' => 'Date de début AAAA-MM-JJ. Par défaut : début du mois en cours.'];

    private const FIN = ['type' => 'string', 'description' => 'Date de fin AAAA-MM-JJ. Par défaut : fin du mois en cours.'];

    private const SECTION = ['type' => 'string', 'description' => 'Nom de la section du personnel.'];

    private const SYSTEME = ['type' => 'string', 'enum' => ['apc', 'classique'], 'description' => 'Limiter aux classes de ce système de notation.'];

    private const PAGE = ['type' => 'integer', 'description' => 'Page de résultats, à partir de 1.'];

    /**
     * @return array<string, array{nom: string, description: string, schema: array<string, mixed>, chemin: ?string}>
     */
    public function tous(): array
    {
        $entier = fn (string $d) => ['type' => 'integer', 'description' => $d];
        $texte = fn (string $d) => ['type' => 'string', 'description' => $d];
        $choix = fn (array $v, string $d) => ['type' => 'string', 'enum' => $v, 'description' => $d];

        $outils = [
            $this->outil('analyser_notes', 'Croise et calcule sur TOUTES les notes de l’établissement : moyenne, taux de réussite, écarts, nombre d’élèves pour chaque groupe choisi. À préférer dès qu’il faut comparer, classer, expliquer ou analyser. Exemples : réussite par enseignant → grouper_par=enseignant ; matière où un enseignant réussit le mieux → enseignant,matiere ; points forts et faibles d’un élève ou de plusieurs du même nom → eleve,classe,matiere avec le filtre eleve ; progression → eleve,sequence ou classe,trimestre ; filles et garçons → sexe ; moyenne générale et rang → mesure=moyennes_generales avec eleve,classe,trimestre.',
                '/stats/notes', [
                    'grouper_par' => $texte('1 à 4 dimensions séparées par des virgules parmi : '.implode(', ', AnalyseNotes::DIMENSIONS).'.'),
                    'mesure' => $choix(['notes', 'moyennes_generales'], 'notes (défaut) : chaque note par matière. moyennes_generales : chaque élève compte une fois sur sa moyenne pondérée ; à utiliser pour le taux de réussite d’une classe ou d’un niveau ; incompatible avec matiere et enseignant.'),
                    'trimestre' => self::TRIMESTRE,
                    'sequence' => $entier('Séquence dans le trimestre (système classique).'),
                    'classe_id' => self::CLASSE,
                    'enseignant_id' => self::PERSONNEL,
                    'matiere' => $texte('Mots du nom de la matière ou du module.'),
                    'eleve' => $texte('Mots du nom ou du prénom ; garde tous les élèves qui correspondent.'),
                    'niveau' => $texte('Mots du niveau, ex. Tle.'),
                    'sexe' => $choix(['F', 'M'], 'Filles ou garçons.'),
                    'systeme' => self::SYSTEME,
                    'minimum' => $entier('Écarte les groupes de moins de n notes, peu significatifs.'),
                    'tri' => $choix(AnalyseNotes::TRIS, 'Tri des groupes, libelle par défaut.'),
                    'ordre' => $choix(['asc', 'desc'], 'desc par défaut, sauf pour libelle.'),
                    'limite' => $entier('Nombre de groupes, 50 par défaut, 200 au plus.'),
                    'annee' => self::ANNEE,
                ], ['grouper_par']),
            $this->outil(self::CONSULTER, "Lit une autre ressource d’Auditron. Ressources (paramètres acceptés) :\n".collect(self::RESSOURCES)
                ->map(fn (array $r, string $nom) => "- $nom".($r[1] ? ' ('.implode(', ', $r[1]).')' : '')." : {$r[2]}")->implode("\n"),
                null, [
                    'ressource' => $choix(array_keys(self::RESSOURCES), 'Ressource à lire.'),
                    'id' => $entier('Identifiant, pour les ressources qui en demandent un.'),
                    'filtre' => $texte('Ne garde que les lignes contenant ces mots (nom, classe, matière…). À utiliser sur les longues listes.'),
                    'annee' => self::ANNEE,
                    'trimestre' => self::TRIMESTRE,
                    'classe_id' => self::CLASSE,
                    'enseignant_id' => self::PERSONNEL,
                    'date' => $texte('AAAA-MM-JJ.'),
                    'debut' => self::DEBUT,
                    'fin' => self::FIN,
                    'mois' => $texte('AAAA-MM.'),
                    'section' => self::SECTION,
                    'categorie' => $choix(['enseignant', 'administration'], 'Catégorie de personnel.'),
                    'page' => self::PAGE,
                ], ['ressource']),
            $this->outil('lister_classes', 'Classes avec niveau, spécialité, section et effectifs (filles, garçons, redoublants). À appeler d’abord pour trouver l’identifiant d’une classe ou répondre sur les effectifs.',
                '/classes/effectifs', ['annee' => self::ANNEE]),
            $this->outil('rechercher_eleves', 'Cherche des élèves par nom, prénom ou matricule national, avec leur classe.',
                '/eleves', ['q' => ['type' => 'string', 'description' => 'Un seul mot du nom ou du prénom, ou le matricule.'], 'classe_id' => self::CLASSE, 'annee' => self::ANNEE, 'page' => self::PAGE]),
            $this->outil('eleves_classe', 'Liste complète des élèves actifs d’une classe.',
                '/classes/{classe_id}/eleves', ['classe_id' => self::CLASSE, 'annee' => self::ANNEE], ['classe_id']),
            $this->outil('absences_eleves_classe', 'Heures d’absence justifiées et non justifiées, et sanctions, élève par élève, pour une classe et un trimestre.',
                '/absences-eleves', ['classe_id' => self::CLASSE, 'trimestre' => self::TRIMESTRE, 'annee' => self::ANNEE], ['classe_id', 'trimestre']),
            $this->outil('surveillance_journee', 'Élèves absents, en retard ou renvoyés à une date, d’après les appels faits en cours.',
                '/surveillance/journee', ['date' => ['type' => 'string', 'description' => 'AAAA-MM-JJ. Par défaut : aujourd’hui.']]),
            $this->outil('bilan_disciplinaire', 'Totaux d’absences, retards et sanctions des élèves sur un trimestre, groupés.',
                '/surveillance/disciplinaire', ['annee' => self::ANNEE, 'trimestre' => self::TRIMESTRE, 'dimension' => ['type' => 'string', 'enum' => ['section', 'cycle', 'classe'], 'description' => 'Regroupement.']]),
            $this->outil('avancement_notes_apc', 'Avancement de la saisie des notes, module par module, pour une classe en système APC : sert à trouver les notes manquantes.',
                '/notes/avancement', ['classe_id' => self::CLASSE, 'trimestre' => self::TRIMESTRE, 'annee' => self::ANNEE], ['classe_id', 'trimestre']),
            $this->outil('avancement_notes_classique', 'Avancement de la saisie des notes, matière par matière, pour une classe en système classique.',
                '/notes-classiques/avancement', ['classe_id' => self::CLASSE, 'trimestre' => self::TRIMESTRE, 'annee' => self::ANNEE], ['classe_id', 'trimestre']),
            $this->outil('notes_sequences_classique', 'Système classique : moyenne générale et rang de chaque élève d’une classe pour chaque séquence d’un trimestre. Avec inscription_id, un seul élève et ses notes par matière. Pour toute question sur une séquence ou sur les notes d’un élève.',
                '/notes-classiques/sequences', ['classe_id' => self::CLASSE, 'trimestre' => self::TRIMESTRE, 'inscription_id' => ['type' => 'integer', 'description' => 'Identifiant de l’inscription de l’élève (inscriptions.id, donné par rechercher_eleves), différent de celui de l’élève.'], 'annee' => self::ANNEE], ['classe_id', 'trimestre']),
            $this->outil('resultats', 'Résultats d’un trimestre : moyennes et taux de réussite, au global, par cycle, niveau et classe.',
                '/stats/resultats', ['annee' => self::ANNEE, 'trimestre' => self::TRIMESTRE, 'systeme' => self::SYSTEME], ['trimestre']),
            $this->outil('palmares', 'Meilleurs élèves d’un trimestre, avec rang et moyenne sur 20. Avec presentation=classe, un classement par classe.',
                '/stats/palmares', ['annee' => self::ANNEE, 'trimestre' => self::TRIMESTRE, 'classe' => self::CLASSE, 'top' => ['type' => 'integer', 'description' => 'Nombre d’élèves, 10 par défaut, 200 au plus.'], 'presentation' => ['type' => 'string', 'enum' => ['global', 'classe'], 'description' => 'Un seul classement ou un par classe.'], 'systeme' => self::SYSTEME], ['trimestre']),
            $this->outil('statistiques_pedagogiques', 'Couverture des programmes, des heures et réussite, par classe et par matière.',
                '/stats/pedagogie', ['annee' => self::ANNEE, 'trimestre' => self::TRIMESTRE, 'reference' => ['type' => 'string', 'enum' => ['trimestre', 'annuel'], 'description' => 'Base de comparaison.'], 'systeme' => self::SYSTEME], ['trimestre']),
            $this->outil('rechercher_personnel', 'Cherche des enseignants et personnels par nom ou matricule, ou liste une section.',
                '/personnel', ['q' => ['type' => 'string', 'description' => 'Partie du nom ou du matricule.'], 'section' => self::SECTION, 'page' => self::PAGE]),
            $this->outil('assiduite_membre_personnel', 'Assiduité d’un membre du personnel sur le mois en cours.',
                '/personnel/{enseignant_id}/assiduite', ['enseignant_id' => self::PERSONNEL], ['enseignant_id']),
            $this->outil('assiduite_personnel', 'Assiduité de tout le personnel sur une période, du meilleur taux au plus faible.',
                '/assiduite/stats', ['debut' => self::DEBUT, 'fin' => self::FIN, 'section' => self::SECTION]),
            $this->outil('retards_personnel', 'Retards cumulés et score de ponctualité du personnel sur une période.',
                '/retards', ['debut' => self::DEBUT, 'fin' => self::FIN, 'section' => self::SECTION]),
            $this->outil('tableau_de_bord', 'Présence du personnel pour une journée : présents, absents, retards.',
                '/dashboard', ['date' => ['type' => 'string', 'description' => 'AAAA-MM-JJ. Par défaut : aujourd’hui.']]),
            $this->outil('personnel_sans_pointage', 'Membres du personnel n’ayant jamais pointé.', '/assiduite/sans-presence', []),
            $this->outil('alertes_absences_personnel', 'Alertes d’absences répétées du personnel, des plus récentes aux plus anciennes.', '/absences/alertes', ['page' => self::PAGE]),
            $this->outil('emploi_du_temps', 'Cours de la semaine d’une classe ou d’un enseignant (jour 1 = lundi). Donner au moins l’un des deux identifiants.',
                '/emplois', ['classe_id' => self::CLASSE, 'enseignant_id' => self::PERSONNEL]),
            $this->outil(self::DOCUMENT, 'Propose à l’utilisateur un bouton de téléchargement d’un document officiel. Ne renvoie pas le contenu du document.',
                null, [
                    'type' => ['type' => 'string', 'enum' => array_keys(PreparateurDocument::TYPES), 'description' => 'bulletins_classe : classe_id et periode. emploi_classe : classe_id. emploi_enseignant, retards_enseignant : enseignant_id. resultats_pdf, palmares_pdf : periode de 1 à 3.'],
                    'classe_id' => self::CLASSE,
                    'enseignant_id' => self::PERSONNEL,
                    'periode' => ['type' => 'string', 'enum' => ['1', '2', '3', 'annuel'], 'description' => 'Trimestre, ou annuel.'],
                    'annee' => self::ANNEE,
                    'debut' => self::DEBUT,
                    'fin' => self::FIN,
                ], ['type']),
            $this->outil(self::PROPOSER_AFFECTATION, 'Prépare une proposition pour affecter un enseignant à une matière déjà présente dans une classe classique. N’enregistre rien. Utilise seulement après une demande explicite de l’utilisateur; une carte de confirmation apparaîtra, et l’écriture ne se fera qu’après confirmation dans l’interface.',
                null, [
                    'classe_id' => self::CLASSE,
                    'discipline_id' => $entier('Identifiant de la matière, trouvé dans les matières de cette classe.'),
                    'enseignant_id' => self::PERSONNEL,
                ], ['classe_id', 'discipline_id', 'enseignant_id']),
        ];

        return array_column($outils, null, 'nom');
    }

    /**
     * @param  array<string, array<string, mixed>>  $proprietes
     * @param  array<int, string>  $requis
     * @return array{nom: string, description: string, schema: array<string, mixed>, chemin: ?string}
     */
    private function outil(string $nom, string $description, ?string $chemin, array $proprietes, array $requis = []): array
    {
        return [
            'nom' => $nom,
            'description' => $description,
            'chemin' => $chemin,
            'schema' => [
                'type' => 'object',
                // Un tableau PHP vide s'encoderait `[]`, refusé par les API.
                'properties' => $proprietes ?: new \stdClass,
                'required' => $requis,
                'additionalProperties' => false,
            ],
        ];
    }
}
