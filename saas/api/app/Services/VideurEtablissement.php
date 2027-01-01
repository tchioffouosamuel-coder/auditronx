<?php

namespace App\Services;

use App\Models\Central\Etablissement;
use App\Tenancy\TenantManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * « Vide » la base d'un établissement : efface les données opérationnelles tout
 * en conservant la structuration et les comptes. Sert à repartir d'une année
 * propre sans reconstruire le socle, ou à assainir un établissement de test.
 *
 * TOUJOURS conservé : structure pédagogique (systèmes, sections, spécialités,
 * départements, disciplines, modules, classes + maquettes + matières, fonctions),
 * accréditations et leurs portées, comptes (users), paramètres, grille horaire,
 * jours fériés, référentiels officiels, préférences d'export, clés API.
 *
 * TOUJOURS effacé : élèves, inscriptions, profils, candidats libres, notes,
 * bulletins, présences, appels, absences, signalements, certificats, transferts,
 * cahier de texte / leçons réalisées / progression, notifications, OTP.
 *
 * Effacé EN OPTION : emplois du temps + programmes projetés ; appareils & bornes ;
 * journal d'audit ; personnel enseignant.
 */
class VideurEtablissement
{
    public function __construct(private readonly TenantManager $tenants) {}

    /** Données scolaires, toujours effacées. Ordre enfant→parent (FK satisfaites même sans désactivation). */
    private const SCOLAIRE = [
        'bulletin_lignes', 'bulletin_classique_lignes', 'bulletins', 'bulletins_classiques',
        'notes_modules', 'notes_disciplines',
        'appels_pris', 'appels_eleves', 'absences_eleves', 'absence_checkpoints', 'absence_alert_logs',
        'presences',
        'cours_validation', 'progression_lecons', 'lecons_realisees', 'cahier_texte_entrees',
        'signalements', 'certificats_scolarite', 'transferts', 'teacher_notifications', 'otps',
        'profils_eleves', 'inscriptions', 'eleves', 'candidats_libres',
        // Les réponses de l'assistant IA citent des élèves. Sa consommation reste.
        'assistant_messages', 'assistant_conversations',
    ];

    private const OPT_EMPLOIS = ['emploi_du_temps_special', 'emploi_du_temps', 'programmes'];

    private const OPT_APPAREILS = [
        'visages_embeddings', 'device_logs', 'device_activation_requests', 'qr_points',
        'borne_wifi_configs', 'firmwares', 'devices', 'access_points',
    ];

    private const OPT_AUDIT = ['audit_logs'];

    private const OPT_PERSONNEL = ['enseignants'];

    /** Dossiers d'images du disque public, vidés avec les données correspondantes. */
    private const DOSSIERS_PHOTOS = ['eleves-photos', 'candidats-libres-photos', 'scan-photos'];

    /**
     * @param  array{emplois?:bool, appareils?:bool, audit?:bool, personnel?:bool}  $options
     * @return array<string, int>  nombre de lignes supprimées par table (tables non vides seulement)
     */
    public function vider(Etablissement $cible, array $options): array
    {
        $tables = self::SCOLAIRE;
        if (! empty($options['emplois'])) {
            $tables = array_merge($tables, self::OPT_EMPLOIS);
        }
        if (! empty($options['appareils'])) {
            $tables = array_merge($tables, self::OPT_APPAREILS);
        }
        if (! empty($options['audit'])) {
            $tables = array_merge($tables, self::OPT_AUDIT);
        }
        $viderPersonnel = ! empty($options['personnel']);
        if ($viderPersonnel) {
            $tables = array_merge($tables, self::OPT_PERSONNEL);
        }

        return $this->tenants->execute($cible, function () use ($tables, $viderPersonnel) {
            $rapport = [];
            $connexion = DB::connection('tenant');

            // Pas de transaction explicite : la désactivation des contraintes FK
            // n'est portable (MySQL/SQLite) qu'hors transaction.
            $connexion->getSchemaBuilder()->disableForeignKeyConstraints();
            try {
                foreach ($tables as $table) {
                    if (! Schema::connection('tenant')->hasTable($table)) {
                        continue;
                    }
                    $n = $connexion->table($table)->delete();
                    if ($n > 0) {
                        $rapport[$table] = $n;
                    }
                }

                // Le personnel effacé laisserait des enseignant_id orphelins sur
                // des tables conservées : on les remet à null (comportement
                // nullOnDelete, que la désactivation des FK a court-circuité).
                if ($viderPersonnel) {
                    foreach (['classe_module', 'classe_discipline', 'users'] as $t) {
                        if (Schema::connection('tenant')->hasColumn($t, 'enseignant_id')) {
                            $connexion->table($t)->whereNotNull('enseignant_id')->update(['enseignant_id' => null]);
                        }
                    }
                }
            } finally {
                $connexion->getSchemaBuilder()->enableForeignKeyConstraints();
            }

            // Fichiers images devenus orphelins (photos d'élèves, de candidats, de pointage).
            $disque = Storage::disk('public_direct');
            foreach (self::DOSSIERS_PHOTOS as $dossier) {
                if ($disque->exists($dossier)) {
                    $disque->deleteDirectory($dossier);
                }
            }

            return $rapport;
        });
    }
}
