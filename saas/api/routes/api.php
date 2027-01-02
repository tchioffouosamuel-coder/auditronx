<?php

use App\Http\Controllers\Api\AbsenceAlertController;
use App\Http\Controllers\Api\AbsenceEleveController;
use App\Http\Controllers\Api\AccessPointController;
use App\Http\Controllers\Api\AccreditationController;
use App\Http\Controllers\Api\AnalyseNotesController;
use App\Http\Controllers\Api\ApiKeyController;
use App\Http\Controllers\Api\AppelEleveController;
use App\Http\Controllers\Api\AssiduiteController;
use App\Http\Controllers\Api\AssistantController;
use App\Http\Controllers\Api\AssistantActionController;
use App\Http\Controllers\Api\AttendanceController;
use App\Http\Controllers\Api\AttributionModuleController;
use App\Http\Controllers\Api\AuditLogController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BulletinClassiqueController;
use App\Http\Controllers\Api\BulletinPdfController;
use App\Http\Controllers\Api\CahierTexteController;
use App\Http\Controllers\Api\CandidatLibreController;
use App\Http\Controllers\Api\CandidatLibrePhotoController;
use App\Http\Controllers\Api\CertificatScolariteController;
use App\Http\Controllers\Api\ClasseController;
use App\Http\Controllers\Api\ClasseDisciplineController;
use App\Http\Controllers\Api\ConseilClasseController;
use App\Http\Controllers\Api\ConseilClassiqueController;
use App\Http\Controllers\Api\CopieModulesController;
use App\Http\Controllers\Api\CoursEnseignantController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\DepartementController;
use App\Http\Controllers\Api\DeviceController;
use App\Http\Controllers\Api\DeviceLogController;
use App\Http\Controllers\Api\DisciplineController;
use App\Http\Controllers\Api\DisciplineStatsController;
use App\Http\Controllers\Api\EleveController;
use App\Http\Controllers\Api\ElevePhotoController;
use App\Http\Controllers\Api\EmploiDuTempsController;
use App\Http\Controllers\Api\EmploiDuTempsSpecialController;
use App\Http\Controllers\Api\EnseignantController;
use App\Http\Controllers\Api\EtablissementCourantController;
use App\Http\Controllers\Api\ExamenController;
use App\Http\Controllers\Api\FerieController;
use App\Http\Controllers\Api\FicheProgressionController;
use App\Http\Controllers\Api\FirmwareController;
use App\Http\Controllers\Api\InscriptionController;
use App\Http\Controllers\Api\ListeElevesController;
use App\Http\Controllers\Api\MaquetteClasseController;
use App\Http\Controllers\Api\MatriculeNationalController;
use App\Http\Controllers\Api\ModuleController;
use App\Http\Controllers\Api\MonAssiduiteController;
use App\Http\Controllers\Api\MyPresenceController;
use App\Http\Controllers\Api\NoteDisciplineController;
use App\Http\Controllers\Api\NoteModuleController;
use App\Http\Controllers\Api\NotesClasseurController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\OtpController;
use App\Http\Controllers\Api\ParametreController;
use App\Http\Controllers\Api\PalmaresController;
use App\Http\Controllers\Api\PedagogieStatsController;
use App\Http\Controllers\Api\EleveInscritController;
use App\Http\Controllers\Api\ProfilEleveController;
use App\Http\Controllers\Api\PyramideAgesController;
use App\Http\Controllers\Api\TransfertController;
use App\Http\Controllers\Api\ResultatsStatsController;
use App\Http\Controllers\Api\PeriodeCoursController;
use App\Http\Controllers\Api\PresenceValidationController;
use App\Http\Controllers\Api\ProgrammeController;
use App\Http\Controllers\Api\ProgrammeOfficielController;
use App\Http\Controllers\Api\QrPointController;
use App\Http\Controllers\Api\ReferentielApcController;
use App\Http\Controllers\Api\RelayImportController;
use App\Http\Controllers\Api\ReleveNotesController;
use App\Http\Controllers\Api\RelaySyncController;
use App\Http\Controllers\Api\RetardsController;
use App\Http\Controllers\Api\FonctionController;
use App\Http\Controllers\Api\SectionController;
use App\Http\Controllers\Api\SignalementController;
use App\Http\Controllers\Api\SpecialiteController;
use App\Http\Controllers\Api\ExportDispositionController;
use App\Http\Controllers\Api\SpreadsheetController;
use App\Http\Controllers\Api\StatistiquesController;
use App\Http\Controllers\Api\SurveillanceController;
use App\Http\Controllers\Api\SystemeController;
use App\Http\Controllers\Api\UtilisateurController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Identité de l'établissement désigné par l'en-tête X-Tenant. Public : le
// portail unique et l'app unique s'habillent aux couleurs du lycée avant même
// l'écran de connexion.
Route::get('/etablissement', [EtablissementCourantController::class, 'show']);

// Authentification backoffice (session React)
Route::post('/login', [AuthController::class, 'login']);

// Identification (tel + mot de passe) et activation d'un device — §4.1 revu,
// accessibles sans authentification préalable.
Route::post('/devices/request-activation', [DeviceController::class, 'requestActivation']);

/*
 * API d'intégration v1 — canal serveur-à-serveur authentifié par CLÉ API
 * (en-tête `X-Api-Key`, scopes de lecture), distinct des sessions humaines
 * (Sanctum). Le garde `api-key` s'exécute après `tenant` et traite la requête
 * au nom du compte porteur de la clé (son périmètre s'applique). Lecture seule.
 */
Route::prefix('v1')->group(function () {
    Route::get('/etablissement', [EtablissementCourantController::class, 'show'])->middleware('api-key:etablissement:read');
    Route::get('/classes', [ClasseController::class, 'index'])->middleware('api-key:classes:read');
    Route::get('/classes/{classe}/eleves', [EleveController::class, 'parClasse'])->middleware('api-key:eleves:read');
    Route::get('/eleves', [EleveController::class, 'index'])->middleware('api-key:eleves:read');
});

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/user', fn (Request $request) => $request->user());
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/me/fcm-token', [AuthController::class, 'updateFcmToken']);
    Route::put('/me/password', [AuthController::class, 'updatePassword']);

    // Abonnement de l'établissement courant : plan, quotas, échéance.
    Route::get('/etablissement/abonnement', [EtablissementCourantController::class, 'abonnement'])
        ->middleware('backoffice');

    Route::post('/otp/generate', [OtpController::class, 'generate'])->middleware('backoffice');
    /*
      Réservées aux administrateurs. `auth:sanctum` seul ne suffisait pas : un
      enseignant s'authentifie aussi par token depuis l'app mobile, et aucune
      de ces trois actions ne vérifiait à qui appartient le device. N'importe
      quel compte authentifié pouvait donc révoquer les appareils des autres,
      faire tourner le token d'une borne — qui n'a alors plus qu'un token
      invalide en NVS et demande une visite sur site — ou se créer un device
      `relay_gateway`.
    */
    Route::post('/devices/{device}/revoke', [DeviceController::class, 'revoke'])
        ->middleware('technique');
    Route::post('/devices/{device}/rotate-token', [DeviceController::class, 'rotateToken'])
        ->middleware('technique');
    Route::post('/devices/provision-relay', [DeviceController::class, 'provisionRelay'])
        ->middleware('technique');
    // Suppression définitive d'un appareil (distincte de la révocation) et sa
    // variante groupée. Avant une éventuelle liaison `{device}`, et réservées
    // aux accréditations techniques comme les autres actions sur les appareils.
    Route::post('/devices/bulk-delete', [DeviceController::class, 'bulkDelete'])
        ->middleware('technique');
    Route::delete('/devices/{device}', [DeviceController::class, 'destroy'])
        ->whereNumber('device')
        ->middleware('technique');
    Route::post('/devices/fcm-token', [DeviceController::class, 'updateFcmToken']);

    Route::post('/attendance/scan', [AttendanceController::class, 'scan']);
    Route::post('/attendance/admin-proxy', [AttendanceController::class, 'adminProxy']);

    // Passerelle offline ESP1/ESP2 (§hardware) : lots de pointages relayés en différé.
    Route::post('/relay/sync', [RelaySyncController::class, 'sync']);
    Route::post('/relay/heartbeat', [DeviceLogController::class, 'heartbeat']);
    Route::get('/relay/wifi-config', [FirmwareController::class, 'wifiConfig']);
    // Moniteur série à distance de la borne (§hardware, diagnostic).
    Route::post('/relay/logs', [DeviceLogController::class, 'store']);

    // Historique personnel & notifications (§4.1 — app mobile)
    Route::get('/mes-presences', [MyPresenceController::class, 'index']);
    Route::get('/mon-assiduite', MonAssiduiteController::class);
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'markRead']);

    Route::get('/cahier-texte/{enseignant}', [CahierTexteController::class, 'index']);
    Route::post('/cahier-texte', [CahierTexteController::class, 'store']);
    Route::get('/mes-cours-du-jour', [CoursEnseignantController::class, 'index']);
    Route::post('/mes-cours-du-jour/lecon-toggle', [CoursEnseignantController::class, 'toggleLecon']);
    Route::post('/mes-cours-du-jour/lecon-achever', [CoursEnseignantController::class, 'acheverLecon']);
    Route::post('/mes-cours-du-jour/lecon-manuelle', [CoursEnseignantController::class, 'ajouterLeconManuelle']);
    Route::post('/mes-cours-du-jour/lecon-manuelle-achever', [CoursEnseignantController::class, 'acheverLeconManuelle']);
    Route::post('/mes-cours-du-jour/lecon-manuelle-supprimer', [CoursEnseignantController::class, 'supprimerLeconManuelle']);

    /*
     * Appel des élèves pendant un cours (une séance = un créneau + une date).
     * Hors du groupe `backoffice` : l'enseignant saisit sur ses propres
     * créneaux, le back-office sur tous — le périmètre est tenu dans le
     * contrôleur. Le cumul alimente le bloc CONDUITE du bulletin.
     */
    Route::get('/mes-cours-du-jour/appel', [AppelEleveController::class, 'feuille']);
    Route::post('/mes-cours-du-jour/appel', [AppelEleveController::class, 'enregistrer']);
    Route::get('/mes-cours-du-jour/appels-pris', [AppelEleveController::class, 'seancesFaites']);

    Route::get('/fiche-progression', [FicheProgressionController::class, 'index']);
    Route::get('/fiche-progression/lecons', [FicheProgressionController::class, 'lecons']);
    // Référentiel officiel partagé (lecture) : source des titres de leçons.
    Route::get('/programmes-officiels', [ProgrammeOfficielController::class, 'index']);
    // Actions groupées avant l'apiResource (sinon « bulk-… » serait pris pour
    // un {programme}).
    Route::post('/programmes/bulk-delete', [ProgrammeController::class, 'bulkDelete'])->middleware('backoffice');
    Route::post('/programmes/bulk-update', [ProgrammeController::class, 'bulkUpdate'])->middleware('backoffice');
    Route::apiResource('programmes', ProgrammeController::class)
        ->except(['show']);

    // Gestion (§4.2 / §4.3) — équivalent JSON des routes web de gestion existantes
    Route::get('/personnel/{enseignant}/assiduite', [EnseignantController::class, 'assiduite']);

    // Assistant IA (lecture seule) : agit avec le jeton et les droits du compte.
    Route::middleware('backoffice')->prefix('assistant')->group(function () {
        Route::get('/', [AssistantController::class, 'index']);
        Route::get('/conversations/{conversation}', [AssistantController::class, 'show'])->whereNumber('conversation');
        Route::delete('/conversations/{conversation}', [AssistantController::class, 'destroy'])->whereNumber('conversation');
        Route::post('/messages/{message}/actions', [AssistantActionController::class, 'deciderToutes'])->whereNumber('message');
        Route::post('/messages/{message}/actions/{action}', [AssistantActionController::class, 'decider'])
            ->whereNumber('message')->whereNumber('action');
        Route::post('/messages', [AssistantController::class, 'store']);
    });

    // Actions groupées sur le personnel : avant l'apiResource, et réservées aux
    // comptes d'administration (le périmètre par section est appliqué fiche par
    // fiche dans le contrôleur, comme en suppression/édition unitaire).
    Route::post('/personnel/bulk-delete', [EnseignantController::class, 'bulkDelete'])->middleware('backoffice');
    Route::post('/personnel/bulk-update', [EnseignantController::class, 'bulkUpdate'])->middleware('backoffice');
    // Sections proposées sur la fiche ; avant l'apiResource, comme ci-dessus.
    Route::get('/personnel/sections', [SectionController::class, 'pourPersonnel']);
    Route::apiResource('personnel', EnseignantController::class)
        ->parameters(['personnel' => 'enseignant']);
    /*
     * Maquette d'une classe (§bulletins APC) : déclarée avant l'apiResource,
     * sinon `classes/{classe}` capterait le segment « maquette ». Lecture
     * ouverte — les écrans de saisie des notes la parcourent — écriture
     * réservée au backoffice.
     */
    Route::get('/classes/{classe}/maquette', [MaquetteClasseController::class, 'show']);
    Route::middleware(['backoffice', 'scolarite'])->group(function () {
        Route::post('/classes/{classe}/maquette/initialiser', [MaquetteClasseController::class, 'initialiser']);
        Route::put('/classes/{classe}/maquette', [MaquetteClasseController::class, 'update']);
        Route::delete('/classes/{classe}/maquette/{module}', [MaquetteClasseController::class, 'destroy']);
    });

    // Matières d'une classe (ancien système classique) : avant l'apiResource.
    // Lecture ouverte, écriture backoffice — même schéma que la maquette.
    Route::get('/classes/{classe}/matieres', [ClasseDisciplineController::class, 'show']);
    Route::middleware(['backoffice', 'scolarite'])->group(function () {
        Route::post('/classes/{classe}/matieres/initialiser', [ClasseDisciplineController::class, 'initialiser']);
        Route::put('/classes/{classe}/matieres', [ClasseDisciplineController::class, 'update']);
    });

    // Système de notation par classe (config) : chemins fixes avant l'apiResource.
    Route::get('/classes/systemes-notation', [ClasseController::class, 'systemesNotation']);
    Route::put('/classes/systemes-notation', [ClasseController::class, 'definirSystemesNotation'])->middleware(['backoffice', 'scolarite']);

    // Avant l'apiResource, sinon « effectifs » serait pris pour un {classe}.
    Route::get('/classes/effectifs', [ClasseController::class, 'effectifs']);
    // Actions groupées : avant l'apiResource (sinon « bulk-… » serait pris pour
    // un {classe}), réservées au backoffice comme un geste d'administration.
    Route::post('/classes/bulk-delete', [ClasseController::class, 'bulkDelete'])->middleware(['backoffice', 'scolarite']);
    Route::post('/classes/bulk-update', [ClasseController::class, 'bulkUpdate'])->middleware(['backoffice', 'scolarite']);
    // Affecter le même examen à plusieurs classes d'un coup.
    Route::post('/classes/assigner-examen', [ClasseController::class, 'assignerExamen'])->middleware(['backoffice', 'scolarite']);
    // Catalogue des examens officiels : lecture ouverte, écriture scolarité.
    Route::apiResource('examens', ExamenController::class)->only(['index', 'show']);
    Route::apiResource('examens', ExamenController::class)->except(['index', 'show'])->middleware(['backoffice', 'scolarite']);
    // Lecture ouverte (listes, détail) ; écriture — créer/modifier/supprimer une
    // classe — réservée aux accréditations qui gèrent la scolarité.
    Route::apiResource('classes', ClasseController::class)
        ->only(['index', 'show'])
        ->parameters(['classes' => 'classe']);
    Route::apiResource('classes', ClasseController::class)
        ->except(['index', 'show'])
        ->parameters(['classes' => 'classe'])
        ->middleware(['backoffice', 'scolarite']);
    // Disciplines : actions groupées avant l'apiResource. Pas de middleware
    // `backoffice` (comme les routes unitaires de la ressource) — le contrôleur
    // réserve l'écriture aux comptes d'administration et vérifie le périmètre
    // par département, matière par matière.
    Route::get('/disciplines/fusion', [DisciplineController::class, 'analyserFusion']);
    Route::post('/disciplines/fusion', [DisciplineController::class, 'fusionner']);
    Route::post('/disciplines/bulk-delete', [DisciplineController::class, 'bulkDelete']);
    Route::post('/disciplines/bulk-update', [DisciplineController::class, 'bulkUpdate']);
    Route::get('/disciplines/{discipline}/stats', [DisciplineStatsController::class, 'show']);
    Route::apiResource('disciplines', DisciplineController::class);

    /*
     * Élèves et inscriptions (§bulletins APC).
     *
     * L'inscription — et non l'élève — est l'unité à laquelle se rattacheront
     * les notes et les bulletins : c'est ce qui permet à un redoublant
     * d'avoir deux années côte à côte sans que la seconde écrase la première.
     *
     * Lecture ouverte à tout compte authentifié, écriture réservée au
     * backoffice, comme le reste du chantier.
     */
    Route::get('/classes/{classe}/eleves', [EleveController::class, 'parClasse']);
    Route::get('/eleves/annees', [EleveController::class, 'annees']);
    Route::get('/eleves/pyramide-ages', PyramideAgesController::class);
    Route::get('/eleves/inscrits', EleveInscritController::class)->middleware('backoffice');
    // Avant l'apiResource, sinon le segment « bulk-… » / « transferer » serait
    // pris pour un {eleve}.
    Route::post('/eleves/bulk-delete', [EleveController::class, 'bulkDelete'])->middleware(['backoffice', 'scolarite']);
    Route::post('/eleves/bulk-update', [EleveController::class, 'bulkUpdate'])->middleware(['backoffice', 'scolarite']);
    Route::post('/eleves/transferer', [EleveController::class, 'transferer'])->middleware(['backoffice', 'scolarite']);

    // Photo de la fiche élève : téléversement et retrait, réservés au
    // backoffice comme l'écriture des fiches. Déclarées avant l'apiResource
    // pour que le segment « photo » ne soit pas pris pour une action REST.
    Route::post('/eleves/{eleve}/photo', [ElevePhotoController::class, 'store'])->middleware(['backoffice', 'scolarite']);
    Route::delete('/eleves/{eleve}/photo', [ElevePhotoController::class, 'destroy'])->middleware(['backoffice', 'scolarite']);

    // `parameters` explicite : le singulier déduit de « eleves » est
    // « elefe », qui ne correspond à aucun paramètre type-hinté et casse la
    // liaison de modèle sans rien dire.
    Route::apiResource('eleves', EleveController::class)
        ->only(['index', 'show'])
        ->parameters(['eleves' => 'eleve']);
    Route::apiResource('eleves', EleveController::class)
        ->except(['index', 'show'])
        ->parameters(['eleves' => 'eleve'])
        ->middleware(['backoffice', 'scolarite']);

    /*
     * Candidats libres (§photos & carte scolaire) : fiches autonomes, sans
     * classe. Lecture ouverte à tout compte authentifié (comme les élèves),
     * écriture réservée au backoffice de scolarité. Les routes à chemin fixe
     * (photo) passent avant l'apiResource pour ne pas être prises pour une
     * action REST sur un {candidatLibre}.
     */
    Route::post('/candidats-libres/{candidatLibre}/photo', [CandidatLibrePhotoController::class, 'store'])->middleware(['backoffice', 'scolarite']);
    Route::delete('/candidats-libres/{candidatLibre}/photo', [CandidatLibrePhotoController::class, 'destroy'])->middleware(['backoffice', 'scolarite']);
    Route::apiResource('candidats-libres', CandidatLibreController::class)
        ->only(['index', 'show'])
        ->parameters(['candidats-libres' => 'candidatLibre']);
    Route::apiResource('candidats-libres', CandidatLibreController::class)
        ->except(['index', 'show'])
        ->parameters(['candidats-libres' => 'candidatLibre'])
        ->middleware(['backoffice', 'scolarite']);

    // Certificats de scolarité : numérotation et registre. Scolarité : hors de
    // portée d'un rôle purement pédagogique (section « Générale »).
    Route::middleware(['backoffice', 'scolarite'])->group(function () {
        Route::get('/certificats-scolarite', [CertificatScolariteController::class, 'index']);
        Route::post('/certificats-scolarite', [CertificatScolariteController::class, 'store']);

        Route::get('/transferts', [TransfertController::class, 'index']);
        Route::post('/transferts', [TransfertController::class, 'store']);
        Route::delete('/transferts/{transfert}', [TransfertController::class, 'destroy']);

        // Données sensibles : jamais ouvertes aux enseignants.
        Route::get('/profils-eleves', [ProfilEleveController::class, 'index']);
        Route::post('/profils-eleves', [ProfilEleveController::class, 'store']);
        Route::delete('/profils-eleves/{profil}', [ProfilEleveController::class, 'destroy']);
    });

    // Avant l'apiResource, sinon « bulk-… » serait pris pour un {inscription}.
    Route::post('/inscriptions/bulk-delete', [InscriptionController::class, 'bulkDelete'])->middleware(['backoffice', 'scolarite']);
    Route::post('/inscriptions/bulk-update', [InscriptionController::class, 'bulkUpdate'])->middleware(['backoffice', 'scolarite']);
    Route::apiResource('inscriptions', InscriptionController::class)->only(['index', 'show']);
    Route::apiResource('inscriptions', InscriptionController::class)
        ->except(['index', 'show'])
        ->middleware(['backoffice', 'scolarite']);

    /*
     * Saisie des notes (§bulletins APC).
     *
     * Sans `classe_module_id`, `/notes` rend l'avancement de la classe : ce
     * qu'il reste à remplir avant le conseil. Avec, il rend la grille d'un
     * module — une classe, un trimestre, un module à la fois.
     *
     * Le classeur est la voie hors ligne : export pré-rempli, réimport par
     * code de module et matricule. Le relevé est la trace papier : vierge à
     * remplir au stylo, ou rempli des notes saisies.
     *
     * Périmètre (PerimetreNotes) : le backoffice voit tout ; un enseignant ne
     * lit, ne saisit et n'imprime que les modules qui lui sont attribués —
     * d'où la saisie hors du groupe `backoffice`, contrôlée module par module
     * dans le contrôleur. Le réimport du classeur, qui écrit sur toute la
     * classe d'un coup, reste au backoffice.
     */
    Route::get('/notes', [NoteModuleController::class, 'index']);
    Route::get('/notes/avancement', [NoteModuleController::class, 'avancement']);
    Route::get('/notes/non-remplies/pdf', [NoteModuleController::class, 'nonRempliesPdf']);
    Route::get('/notes/classeur/export', [NotesClasseurController::class, 'export']);
    Route::get('/notes/releve', ReleveNotesController::class);
    Route::put('/notes/bulk', [NoteModuleController::class, 'bulk']);
    Route::middleware('backoffice')->group(function () {
        Route::post('/notes/classeur/import', [NotesClasseurController::class, 'import']);
    });

    // Notes de l'ancien système (classique) : mêmes règles de périmètre et de
    // verrou de trimestre que l'APC, le contrôleur les applique en interne.
    Route::get('/notes-classiques', [NoteDisciplineController::class, 'index']);
    Route::get('/notes-classiques/avancement', [NoteDisciplineController::class, 'avancement']);
    Route::get('/notes-classiques/sequences', [NoteDisciplineController::class, 'sequences'])->middleware('backoffice');
    Route::put('/notes-classiques/bulk', [NoteDisciplineController::class, 'bulk']);

    /*
     * Saisie des absences des élèves (bloc CONDUITE du bulletin), page dédiée
     * comme les notes : une classe, un trimestre, une ligne par élève. Le
     * calcul des bulletins fige ensuite ces heures. Réservé au backoffice.
     */
    Route::middleware('backoffice')->group(function () {
        Route::get('/absences-eleves', [AbsenceEleveController::class, 'index']);
        Route::put('/absences-eleves', [AbsenceEleveController::class, 'bulk']);
    });

    /*
     * Attribution des modules aux enseignants, classe par classe
     * (`classe_module.enseignant_id`). C'est elle qui fait le périmètre de
     * saisie d'un enseignant. `mes-modules` est l'entrée de l'enseignant.
     */
    Route::get('/mes-modules', [AttributionModuleController::class, 'mesModules']);
    Route::middleware('backoffice')->group(function () {
        Route::get('/attributions', [AttributionModuleController::class, 'index']);
        Route::get('/attributions/enseignants', [AttributionModuleController::class, 'enseignants']);
        Route::put('/attributions', [AttributionModuleController::class, 'update']);
    });

    /*
     * Calcul des bulletins et conseil de classe (§bulletins APC, lot 5).
     *
     * Un conseil = une classe, une année, une période (1, 2, 3 ou annuel).
     * Lecture ouverte, écriture réservée au backoffice : générer, décider,
     * valider (verrouille les notes), rouvrir (motif obligatoire, la
     * version signée est conservée).
     */
    Route::get('/conseil', [ConseilClasseController::class, 'index']);

    /*
     * Impression (§bulletins APC, lot 6) : tout se lit dans l'instantané du
     * calcul, rien n'est recalculé. Chemins fixes avant `{bulletin}`, et
     * `{bulletin}` limité aux nombres, pour que « classe » ou « export-zip »
     * ne soient jamais pris pour un identifiant.
     */
    Route::get('/bulletins/classe/{classe}/pdf', [BulletinPdfController::class, 'classe']);
    Route::get('/bulletins/classe/{classe}/donnees', [BulletinPdfController::class, 'classeDonnees']);
    Route::get('/bulletins/classe/{classe}/pv', [BulletinPdfController::class, 'pv']);
    Route::get('/bulletins/classe/{classe}/pv-word', [BulletinPdfController::class, 'pvWord']);
    Route::get('/bulletins/classe/{classe}/tableau-honneur', [BulletinPdfController::class, 'tableauHonneur']);
    Route::get('/bulletins/classe/{classe}/certificats', [BulletinPdfController::class, 'certificats']);
    // Documents établissement (toutes classes) — chemins fixes avant `{bulletin}`.
    Route::get('/bulletins/tableaux-honneur', [BulletinPdfController::class, 'tableauxHonneur']);
    Route::get('/bulletins/palmares', [BulletinPdfController::class, 'palmares']);
    Route::get('/bulletins/export-zip', [BulletinPdfController::class, 'zip'])->middleware('backoffice');
    Route::get('/bulletins/{bulletin}/donnees', [BulletinPdfController::class, 'bulletinDonnees'])->whereNumber('bulletin');
    Route::get('/bulletins/{bulletin}/pdf', [BulletinPdfController::class, 'bulletin'])->whereNumber('bulletin');
    Route::get('/bulletins/{bulletin}', [ConseilClasseController::class, 'show'])->whereNumber('bulletin');
    Route::middleware('backoffice')->group(function () {
        Route::post('/conseil/generer', [ConseilClasseController::class, 'generer']);
        Route::post('/conseil/valider', [ConseilClasseController::class, 'valider']);
        Route::post('/conseil/rouvrir', [ConseilClasseController::class, 'rouvrir']);
        Route::put('/bulletins/{bulletin}', [ConseilClasseController::class, 'update'])->whereNumber('bulletin');
    });

    // Bulletins de l'ancien système (classique), calcul à la volée (/20).
    Route::get('/bulletins-classiques/classe/{classe}/apercu', [BulletinClassiqueController::class, 'apercu']);
    Route::get('/bulletins-classiques/classe/{classe}/pdf', [BulletinClassiqueController::class, 'pdfClasse']);
    Route::get('/bulletins-classiques/eleve/{inscription}/pdf', [BulletinClassiqueController::class, 'pdfEleve']);

    // Conseil de classe classique : état + PDF figé en lecture, gel/validation
    // réservés au backoffice. Routes {bulletin} numériques après les chemins fixes.
    Route::get('/conseil-classique', [ConseilClassiqueController::class, 'index']);
    Route::get('/conseil-classique/donnees', [ConseilClassiqueController::class, 'donnees']);
    Route::get('/conseil-classique/pdf', [ConseilClassiqueController::class, 'pdf']);
    Route::get('/bulletins-classiques/{bulletin}', [ConseilClassiqueController::class, 'show'])->whereNumber('bulletin');
    Route::middleware('backoffice')->group(function () {
        Route::post('/conseil-classique/generer', [ConseilClassiqueController::class, 'generer']);
        Route::post('/conseil-classique/valider', [ConseilClassiqueController::class, 'valider']);
        Route::post('/conseil-classique/rouvrir', [ConseilClassiqueController::class, 'rouvrir']);
        Route::put('/bulletins-classiques/{bulletin}', [ConseilClassiqueController::class, 'update'])->whereNumber('bulletin');
    });

    /*
     * Structure et référentiel APC (§bulletins de compétences).
     *
     * `disciplines` reste ce qu'elle est — l'emploi du temps, le cahier de
     * texte et l'assiduité s'appuient dessus. Les modules du bulletin vivent
     * à côté : ils portent un bloc, un niveau, une spécialité et des crédits,
     * qu'une matière d'emploi du temps n'a pas à connaître.
     *
     * Lecture ouverte à tout compte authentifié (les écrans de saisie des
     * notes en ont besoin), écriture réservée au backoffice.
     */
    // Systèmes d'enseignement (catalogue figé, activable par établissement).
    // Lecture ouverte, écriture/activation réservées au backoffice.
    Route::patch('/systemes/{systeme}/activer', [SystemeController::class, 'activer'])->middleware('backoffice');
    Route::patch('/systemes/{systeme}/desactiver', [SystemeController::class, 'desactiver'])->middleware('backoffice');
    Route::apiResource('systemes', SystemeController::class)
        ->only(['index', 'show']);
    Route::apiResource('systemes', SystemeController::class)
        ->only(['update'])
        ->middleware('backoffice');

    // Fonctions du personnel (Configuration). Lecture ouverte, écriture backoffice.
    Route::patch('/fonctions/{fonction}/chef', [FonctionController::class, 'designerChef'])->middleware('backoffice');
    // Qui porte cette fonction (clic sur une ligne) — lecture ouverte.
    Route::get('/fonctions/{fonction}/personnel', [FonctionController::class, 'personnel']);
    // Actions groupées / fusion : segments fixes AVANT l'apiResource, sinon
    // « bulk-… » / « fusionner » seraient pris pour un {fonction}.
    Route::post('/fonctions/bulk-delete', [FonctionController::class, 'bulkDelete'])->middleware('backoffice');
    Route::post('/fonctions/bulk-update', [FonctionController::class, 'bulkUpdate'])->middleware('backoffice');
    Route::post('/fonctions/fusionner', [FonctionController::class, 'fusionner'])->middleware('backoffice');
    Route::apiResource('fonctions', FonctionController::class)->only(['index']);
    Route::apiResource('fonctions', FonctionController::class)
        ->only(['store', 'update', 'destroy'])
        ->middleware('backoffice');

    // Sections d'un système. Lecture ouverte, écriture réservée au backoffice ;
    // le contrôleur refuse l'écriture sous un système inactif.
    Route::apiResource('sections', SectionController::class)
        ->only(['index', 'show']);
    Route::apiResource('sections', SectionController::class)
        ->except(['index', 'show'])
        ->middleware('backoffice');

    // Avant l'apiResource, sinon « etablissements-cibles » serait pris pour un
    // {specialite}. Copie des modules vers d'autres établissements (LTM +
    // accréditation 1 : le verrou vit dans le contrôleur).
    Route::get('/specialites/etablissements-cibles', [CopieModulesController::class, 'etablissements']);
    Route::post('/specialites/{specialite}/copier-modules', [CopieModulesController::class, 'copier']);
    // Actions groupées avant l'apiResource (sinon « bulk-… » serait pris pour
    // un {specialite}), écriture réservée au backoffice comme le reste.
    Route::post('/specialites/bulk-delete', [SpecialiteController::class, 'bulkDelete'])->middleware('backoffice');
    Route::post('/specialites/bulk-update', [SpecialiteController::class, 'bulkUpdate'])->middleware('backoffice');
    // Transformer une spécialité entière en département (et réciproquement) :
    // avant l'apiResource, sinon le segment serait pris pour un {specialite}.
    Route::post('/specialites/{specialite}/transformer-en-departement', [SpecialiteController::class, 'transformerEnDepartement'])->middleware('backoffice');
    Route::apiResource('specialites', SpecialiteController::class)
        ->only(['index', 'show']);
    Route::apiResource('specialites', SpecialiteController::class)
        ->except(['index', 'show'])
        ->middleware('backoffice');

    // Départements : groupes de matières transversales rattachés à une section.
    // Même schéma que les spécialités (lecture ouverte, écriture backoffice).
    Route::post('/departements/bulk-delete', [DepartementController::class, 'bulkDelete'])->middleware('backoffice');
    Route::post('/departements/bulk-update', [DepartementController::class, 'bulkUpdate'])->middleware('backoffice');
    Route::post('/departements/{departement}/transformer-en-specialite', [DepartementController::class, 'transformerEnSpecialite'])->middleware('backoffice');
    Route::apiResource('departements', DepartementController::class)
        ->only(['index', 'show']);
    Route::apiResource('departements', DepartementController::class)
        ->except(['index', 'show'])
        ->middleware('backoffice');

    // Avant l'apiResource : `modules/{module}` capterait sinon « blocs »
    // (idem pour les routes bulk, dont le segment serait pris pour un {module}).
    Route::get('/modules/blocs', [ModuleController::class, 'blocs']);
    Route::post('/modules/bulk-delete', [ModuleController::class, 'bulkDelete'])
        ->middleware('backoffice');
    Route::post('/modules/bulk-update', [ModuleController::class, 'bulkUpdate'])
        ->middleware('backoffice');
    Route::apiResource('modules', ModuleController::class)
        ->only(['index', 'show']);
    Route::apiResource('modules', ModuleController::class)
        ->except(['index', 'show'])
        ->middleware('backoffice');
    // Avant l'apiResource : `emplois/{emploiDuTemp}` capterait sinon « conflits ».
    Route::get('/emplois/conflits', [EmploiDuTempsController::class, 'conflits']);
    // Emploi du temps en PDF : individuel (enseignant) ou par classe. Réservé
    // au backoffice ; l'export enseignant respecte en plus le périmètre.
    Route::get('/emplois/enseignant/{enseignant}/pdf', [EmploiDuTempsController::class, 'enseignantPdf'])
        ->middleware('backoffice');
    Route::get('/emplois/classe/{classe}/pdf', [EmploiDuTempsController::class, 'classePdf'])
        ->middleware('backoffice');
    Route::apiResource('emplois', EmploiDuTempsController::class)
        ->parameters(['emplois' => 'emploiDuTemp']);

    // Configuration de la grille horaire : les périodes alimentent les listes
    // déroulantes de l'emploi du temps. Lecture ouverte à tout compte
    // authentifié (l'app mobile en a besoin pour ses formulaires), écriture
    // réservée au backoffice.
    Route::get('/periodes-cours', [PeriodeCoursController::class, 'index']);
    // Les créneaux d'emploi du temps posés sur une période : ce sont eux qui
    // empêchent de la supprimer, l'écran de configuration les montre.
    Route::get('/periodes-cours/{periodeCour}/creneaux', [PeriodeCoursController::class, 'creneaux'])
        ->middleware('backoffice');
    Route::apiResource('periodes-cours', PeriodeCoursController::class)
        ->except(['index'])
        ->parameters(['periodes-cours' => 'periodeCour'])
        ->middleware(['backoffice', 'accreditation-admin']);

    // Emplois du temps spéciaux : plages de présence d'un personnel dont
    // l'activité est générale (§4.2 — Assiduité).
    Route::apiResource('emplois-speciaux', EmploiDuTempsSpecialController::class)
        ->parameters(['emplois-speciaux' => 'emploiSpecial'])
        ->middleware(['backoffice', 'accreditation-admin']);
    Route::post('/signalements/bulk', [SignalementController::class, 'storeBulk']);
    // Actions groupées (suppression / valeur commune) avant l'apiResource.
    Route::post('/signalements/bulk-delete', [SignalementController::class, 'bulkDelete'])->middleware('backoffice');
    Route::post('/signalements/bulk-update', [SignalementController::class, 'bulkUpdate'])->middleware('backoffice');
    Route::apiResource('signalements', SignalementController::class);
    // Suppression groupée des jours fériés avant l'apiResource.
    Route::post('/feries/bulk-delete', [FerieController::class, 'bulkDelete'])->middleware('backoffice');
    Route::apiResource('feries', FerieController::class)
        ->parameters(['feries' => 'ferie']);
    Route::middleware(['backoffice', 'accreditation-admin'])->group(function () {
        Route::post('/accreditations/bulk-delete', [AccreditationController::class, 'bulkDelete']);
        Route::post('/accreditations/bulk-update', [AccreditationController::class, 'bulkUpdate']);
    });
    Route::apiResource('accreditations', AccreditationController::class)
        ->middleware(['backoffice', 'accreditation-admin']);

    // Clés API d'intégration : gestion réservée aux comptes à accès total,
    // comme les accréditations (une clé ouvre un accès machine à la base).
    Route::middleware(['backoffice', 'accreditation-admin'])->group(function () {
        Route::get('/api-keys', [ApiKeyController::class, 'index']);
        Route::post('/api-keys', [ApiKeyController::class, 'store']);
        Route::put('/api-keys/{apiKey}', [ApiKeyController::class, 'update']);
        Route::post('/api-keys/{apiKey}/rotate', [ApiKeyController::class, 'rotate']);
        Route::delete('/api-keys/{apiKey}', [ApiKeyController::class, 'destroy']);
    });

    // Comptes backoffice (dont l'équipe Conception) : même garde que les
    // accréditations — donner une accréditation réserve un périmètre.
    Route::middleware(['backoffice', 'accreditation-admin'])->group(function () {
        Route::post('/utilisateurs/bulk-delete', [UtilisateurController::class, 'bulkDelete']);
        Route::post('/utilisateurs/bulk-update', [UtilisateurController::class, 'bulkUpdate']);
    });
    Route::apiResource('utilisateurs', UtilisateurController::class)
        ->parameters(['utilisateurs' => 'utilisateur'])
        ->middleware(['backoffice', 'accreditation-admin']);

    // Journal d'audit (§4.2) — lecture seule, réservée aux accréditations à
    // accès total : il sert justement à contrôler les autres rôles.
    Route::middleware(['backoffice', 'accreditation-admin'])->group(function () {
        Route::get('/audit-logs', [AuditLogController::class, 'index']);
        Route::get('/audit-logs/actions', [AuditLogController::class, 'actions']);
    });
    Route::post('/personnel/import', [EnseignantController::class, 'import']);

    // Import/export/modèle XLSX génériques (§4.2) pour les entités principales.
    // Préfixées `/spreadsheet/...` pour ne pas entrer en collision avec les
    // apiResource `/personnel/{enseignant}` etc. déclarées ci-dessus.
    /*
     * Référentiel APC : même préfixe `/spreadsheet/...` que les autres
     * classeurs, mais son propre contrôleur — la disposition du document
     * (une colonne par bloc, une ligne pouvant porter deux modules) n'entre
     * pas dans le format « une ligne, des colonnes nommées » de
     * SpreadsheetController. Déclarées avant le pattern ci-dessous, qui ne
     * les couvre volontairement pas.
     */
    Route::get('/spreadsheet/referentiel/template', [ReferentielApcController::class, 'template']);
    Route::get('/spreadsheet/referentiel/export', [ReferentielApcController::class, 'export']);
    Route::post('/spreadsheet/referentiel/import', [ReferentielApcController::class, 'import'])
        ->middleware('backoffice');

    /*
     * Élèves : la liste de classe de l'administration — un onglet par
     * classe, la classe et l'année dans le titre (voir ListeEleves). Même
     * raison que le référentiel pour un contrôleur à part.
     */
    Route::get('/spreadsheet/eleves/template', [ListeElevesController::class, 'template']);
    Route::get('/spreadsheet/eleves/export', [ListeElevesController::class, 'export']);
    Route::post('/spreadsheet/eleves/import', [ListeElevesController::class, 'import'])
        ->middleware(['backoffice', 'scolarite']);

    /*
     * Dispositions d'export réutilisables (sélection ordonnée de colonnes),
     * partagées entre les postes de l'établissement. La génération des
     * fichiers reste côté client : le serveur ne garde que la disposition.
     */
    Route::get('/export-dispositions', [ExportDispositionController::class, 'index']);
    Route::post('/export-dispositions', [ExportDispositionController::class, 'store']);
    Route::put('/export-dispositions/{disposition}', [ExportDispositionController::class, 'update']);
    Route::delete('/export-dispositions/{disposition}', [ExportDispositionController::class, 'destroy']);

    Route::pattern('spreadsheetEntity', 'personnel|classes|disciplines|emplois|progressions');
    Route::get('/spreadsheet/personnel/export-pdf', [SpreadsheetController::class, 'exportPersonnelPdf'])->middleware('backoffice');
    Route::get('/spreadsheet/{spreadsheetEntity}/template', [SpreadsheetController::class, 'template']);
    Route::get('/spreadsheet/{spreadsheetEntity}/export', [SpreadsheetController::class, 'export']);
    Route::post('/spreadsheet/{spreadsheetEntity}/import', [SpreadsheetController::class, 'import']);

    // Tableau de bord (§4.2)
    Route::get('/dashboard', [DashboardController::class, 'index']);

    // Retards & bilans (§4.2)
    Route::get('/retards/parametres', [RetardsController::class, 'parametres']);
    Route::put('/retards/parametres', [RetardsController::class, 'definirParametres']);
    Route::get('/retards/bilan-cumule', [RetardsController::class, 'bilanCumule']);
    Route::get('/retards/bilan/{enseignant}', [RetardsController::class, 'bilanIndividuel']);
    Route::get('/retards/classement-ponctualite', [RetardsController::class, 'classementPonctualite']);
    Route::get('/retards/classement-ponctualite/pdf', [RetardsController::class, 'classementPonctualitePdf']);
    Route::get('/retards', [RetardsController::class, 'index']);

    // Assiduité & rapports (§4.2)
    Route::get('/assiduite/stats', [AssiduiteController::class, 'stats']);
    Route::get('/assiduite/journal', [AssiduiteController::class, 'journal']);
    Route::get('/assiduite/journal/pdf', [AssiduiteController::class, 'journalPdf']);
    Route::get('/assiduite/journal/word', [AssiduiteController::class, 'journalWord']);
    Route::get('/assiduite/journal-hebdomadaire', [AssiduiteController::class, 'journalHebdomadaire']);
    Route::get('/assiduite/journal-hebdomadaire/pdf', [AssiduiteController::class, 'journalHebdomadairePdf']);
    Route::get('/assiduite/journal-hebdomadaire/word', [AssiduiteController::class, 'journalHebdomadaireWord']);
    Route::get('/assiduite/bilan-mensuel', [AssiduiteController::class, 'bilanMensuel']);
    Route::get('/assiduite/bilan-mensuel/word', [AssiduiteController::class, 'bilanMensuelWord']);
    Route::get('/assiduite/bilan-mensuel/pdf', [AssiduiteController::class, 'bilanMensuelPdf']);
    Route::get('/assiduite/personnel-inactif', [AssiduiteController::class, 'personnelInactif']);
    Route::get('/assiduite/sans-presence', [AssiduiteController::class, 'sansPresence']);
    Route::get('/assiduite/sans-presence/pdf', [AssiduiteController::class, 'sansPresencePdf']);
    Route::get('/statistiques/export-zip', [StatistiquesController::class, 'exportZip']);

    // Stats pédagogiques par matière (animateur de spécialité / Direction),
    // scopées au périmètre de l'utilisateur.
    Route::get('/stats/pedagogie', [PedagogieStatsController::class, 'index'])->middleware('backoffice');
    Route::get('/stats/pedagogie/export', [PedagogieStatsController::class, 'export'])->middleware('backoffice');
    Route::get('/stats/resultats', [ResultatsStatsController::class, 'index'])->middleware('backoffice');
    Route::get('/stats/resultats/export', [ResultatsStatsController::class, 'export'])->middleware('backoffice');
    Route::get('/stats/notes', AnalyseNotesController::class)->middleware('backoffice');
    Route::get('/stats/palmares', [PalmaresController::class, 'index'])->middleware('backoffice');
    Route::get('/stats/palmares/export', [PalmaresController::class, 'export'])->middleware('backoffice');

    // Tableau de bord Surveillance Générale (vie scolaire) : bilan journalier
    // d'assiduité des élèves + stats disciplinaires, scopés au périmètre du SG.
    Route::get('/surveillance/journee', [SurveillanceController::class, 'journee'])->middleware('backoffice');
    Route::get('/surveillance/disciplinaire', [SurveillanceController::class, 'disciplinaire'])->middleware('backoffice');

    // Configuration (§4.2) — grille horaire : durée d'une période.
    Route::get('/parametres/grille-horaire', [ParametreController::class, 'grilleHoraire']);
    Route::put('/parametres/grille-horaire', [ParametreController::class, 'definirGrilleHoraire'])->middleware(['backoffice', 'accreditation-admin']);
    Route::get('/parametres/reseaux-borne', [ParametreController::class, 'reseauxBorne'])->middleware('technique');
    Route::put('/parametres/reseaux-borne', [ParametreController::class, 'definirReseauxBorne'])->middleware('technique');

    // Configuration — pointage requis ou facultatif pour accéder à l'appel et
    // au cahier de texte. Lecture ouverte (l'app enseignant en a besoin).
    Route::get('/parametres/pointage', [ParametreController::class, 'pointage']);
    Route::put('/parametres/pointage', [ParametreController::class, 'definirPointage'])->middleware(['backoffice', 'accreditation-admin']);
    Route::get('/parametres/examens', [ParametreController::class, 'examens']);
    Route::put('/parametres/examens', [ParametreController::class, 'definirExamens'])->middleware(['backoffice', 'scolarite']);

    // Configuration (§4.2) — horaire fixe du personnel administratif.
    Route::get('/parametres/horaires-administratifs', [ParametreController::class, 'horairesAdministratifs']);
    Route::put('/parametres/horaires-administratifs', [ParametreController::class, 'definirHorairesAdministratifs'])->middleware(['backoffice', 'accreditation-admin']);

    // Configuration — barème des bulletins de compétences (modèle APC) :
    // seuil de réussite, répartition UEA / épreuve intégratrice, mentions.
    Route::get('/parametres/bareme-apc', [ParametreController::class, 'baremeApc']);
    Route::put('/parametres/bareme-apc', [ParametreController::class, 'definirBaremeApc'])->middleware(['backoffice', 'accreditation-admin']);

    Route::get('/parametres/bareme-classique', [ParametreController::class, 'baremeClassique']);
    Route::put('/parametres/bareme-classique', [ParametreController::class, 'definirBaremeClassique'])->middleware(['backoffice', 'accreditation-admin']);
    // Échelle des sanctions par heures d'absences (bloc CONDUITE du bulletin).
    Route::get('/parametres/sanctions-absences', [ParametreController::class, 'sanctionsAbsences']);
    Route::put('/parametres/sanctions-absences', [ParametreController::class, 'definirSanctionsAbsences'])->middleware(['backoffice', 'accreditation-admin']);
    // Barème du tableau d'honneur (seuils des distinctions).
    Route::get('/parametres/distinctions', [ParametreController::class, 'distinctions']);
    Route::put('/parametres/distinctions', [ParametreController::class, 'definirDistinctions'])->middleware(['backoffice', 'accreditation-admin']);
    // Trimestres ouverts à la saisie : lecture ouverte (les écrans de saisie la
    // lisent pour griser un trimestre fermé), écriture réservée à la Direction.
    Route::get('/parametres/trimestres', [ParametreController::class, 'trimestres']);
    Route::put('/parametres/trimestres', [ParametreController::class, 'definirTrimestres'])->middleware(['backoffice', 'accreditation-admin']);

    /*
     * Matricule national des élèves — le code de l'établissement au registre
     * national, et la recherche d'un élève dans ce registre à la saisie.
     * La recherche est réservée au backoffice : c'est lui qui tient les
     * fiches élèves, et chaque appel sort vers un service tiers.
     */
    Route::get('/matricule-national/parametres', [MatriculeNationalController::class, 'parametres']);
    Route::put('/matricule-national/parametres', [MatriculeNationalController::class, 'definirParametres'])->middleware(['backoffice', 'accreditation-admin']);
    Route::get('/matricule-national/recherche', [MatriculeNationalController::class, 'rechercher'])->middleware('backoffice');
    // Établissements du registre national (central) : choix d'« un autre établissement ».
    Route::get('/matricule-national/etablissements', [MatriculeNationalController::class, 'etablissements'])->middleware('backoffice');
    // Liste des élèves avec matricule national (onglets tous / sans / doublons).
    Route::get('/matricule-national/eleves', [MatriculeNationalController::class, 'index'])->middleware('backoffice');
    Route::put('/matricule-national/eleves/{eleve}', [MatriculeNationalController::class, 'majEleve'])->middleware(['backoffice', 'scolarite']);
    Route::post('/matricule-national/import', [MatriculeNationalController::class, 'importer'])->middleware('backoffice');

    // En-tête officiel imprimé en haut des documents (§4.2).
    Route::get('/parametres/entete-etablissement', [ParametreController::class, 'enteteEtablissement']);
    Route::put('/parametres/entete-etablissement', [ParametreController::class, 'definirEnteteEtablissement'])->middleware(['backoffice', 'accreditation-admin']);
    Route::post('/parametres/entete-etablissement/logo', [ParametreController::class, 'definirLogoEtablissement'])->middleware(['backoffice', 'accreditation-admin']);
    Route::delete('/parametres/entete-etablissement/logo', [ParametreController::class, 'supprimerLogoEtablissement'])->middleware(['backoffice', 'accreditation-admin']);

    // Validation des présences (§4.2)
    Route::get('/presences/validation', [PresenceValidationController::class, 'index']);
    Route::post('/presences/validation/toggle', [PresenceValidationController::class, 'toggle']);

    // Alertes (§4.2)
    Route::get('/absences/alertes', [AbsenceAlertController::class, 'index']);

    // Administration des appareils (§4.2) — détails techniques réservés à
    // l'accréditation « Conception » (middleware `technique`).
    Route::get('/devices', [DeviceController::class, 'index'])->middleware('technique');
    Route::get('/devices/{device}/logs', [DeviceLogController::class, 'index'])->middleware('technique');
    Route::delete('/devices/{device}/logs', [DeviceLogController::class, 'destroy'])->middleware('technique');
    // Import manuel du queue.jsonl d'une borne qui ne parvient pas à synchroniser.
    Route::post('/relay/import', [RelayImportController::class, 'import'])->middleware('technique');

    // Mises à jour OTA des bornes : gestion (Conception) + manifest/téléchargement (borne).
    Route::middleware('technique')->group(function () {
        Route::get('/firmwares', [FirmwareController::class, 'index']);
        Route::post('/firmwares', [FirmwareController::class, 'store']);
        Route::post('/firmwares/{firmware}/activate', [FirmwareController::class, 'activate']);
        Route::post('/firmwares/{firmware}/deactivate', [FirmwareController::class, 'deactivate']);
        Route::delete('/firmwares/{firmware}', [FirmwareController::class, 'destroy']);
    });
    Route::get('/relay/firmware/manifest', [FirmwareController::class, 'manifest']);
    Route::get('/relay/firmware/{firmware}/download', [FirmwareController::class, 'download']);
    // Suppressions groupées avant les apiResource (sinon « bulk-delete » serait
    // pris pour un {accessPoint} / {qrPoint}), réservées aux accréditations
    // techniques comme le reste de la gestion des appareils.
    Route::post('/access-points/bulk-delete', [AccessPointController::class, 'bulkDelete'])->middleware('technique');
    Route::apiResource('access-points', AccessPointController::class)
        ->parameters(['access-points' => 'accessPoint'])
        ->except(['show'])
        ->middleware('technique');
    Route::post('/qr-points/bulk-delete', [QrPointController::class, 'bulkDelete'])->middleware('technique');
    Route::apiResource('qr-points', QrPointController::class)
        ->parameters(['qr-points' => 'qrPoint'])
        ->except(['show'])
        ->middleware('technique');
});
