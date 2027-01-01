<?php

namespace App\Services\Assistant;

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
        $outils = [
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
