import 'package:flutter/material.dart';
import 'package:material_symbols_icons/symbols.dart';
import 'package:provider/provider.dart';
import '../../services/admin_session.dart';
import '../../theme.dart';
import '../../widgets/admin/admin_chrome.dart';
import '../../widgets/auditron_app_bar.dart';
import '../../widgets/sync_status_banner.dart';
import '../change_password_screen.dart';
import 'admin_accreditations_screen.dart';
import 'admin_alertes_screen.dart';
import 'admin_assiduite_screen.dart';
import 'admin_attributions_screen.dart';
import 'admin_borne_config_screen.dart';
import 'admin_bornes_screen.dart';
import 'admin_cahier_texte_screen.dart';
import 'admin_classes_screen.dart';
import 'admin_configuration_screen.dart';
import 'admin_conseil_screen.dart';
import 'admin_conseil_classique_screen.dart';
import 'admin_dashboard_screen.dart';
import 'admin_devices_screen.dart';
import 'admin_disciplines_screen.dart';
import 'admin_eleves_screen.dart';
import 'admin_emplois_screen.dart';
import 'admin_feries_screen.dart';
import 'admin_fiche_progression_screen.dart';
import 'admin_stats_pedagogie_screen.dart';
import 'admin_firmwares_screen.dart';
import 'admin_journal_audit_screen.dart';
import 'admin_notes_screen.dart';
import 'admin_notes_classiques_screen.dart';
import 'admin_personnel_screen.dart';
import 'admin_ponctualite_screen.dart';
import 'admin_qr_points_screen.dart';
import 'admin_referentiel_screen.dart';
import 'admin_retards_screen.dart';
import 'admin_sans_presence_screen.dart';
import 'admin_scan_screen.dart';
import 'admin_signalements_screen.dart';
import 'admin_structure_screen.dart';
import 'admin_surveillance_screen.dart';
import 'admin_validation_screen.dart';

class _AdminMenuEntry {
  final String title;
  final IconData icon;
  final Widget screen;

  const _AdminMenuEntry({
    required this.title,
    required this.icon,
    required this.screen,
  });
}

class _AdminMenuGroup {
  final String title;
  final List<_AdminMenuEntry> entries;

  const _AdminMenuGroup({required this.title, required this.entries});
}

/// Coquille de l'espace admin (§admin-mobile) — navigation mobile par barre
/// basse pour les accès fréquents, avec une feuille groupée pour le reste.
class AdminHomeScreen extends StatelessWidget {
  const AdminHomeScreen({super.key});

  @override
  Widget build(BuildContext context) => Theme(
    data: buildAuditronAdminTheme(Theme.of(context)),
    child: const _AdminHomeScreen(),
  );
}

class _AdminHomeScreen extends StatefulWidget {
  const _AdminHomeScreen();

  @override
  State<_AdminHomeScreen> createState() => _AdminHomeScreenState();
}

class _AdminHomeScreenState extends State<_AdminHomeScreen> {
  /// Le journal d'audit sert à contrôler les rôles restreints : l'API le
  /// réserve aux accréditations à accès total qui ne sont pas elles-mêmes
  /// bridées (surveillance générale). On masque l'entrée de menu dans les
  /// mêmes conditions, pour ne pas proposer un écran qui répondrait 403.
  static bool _aAccesTotal(AdminSession session) {
    final accreditation = session.user?['accreditation'];

    if (accreditation is! Map) return true;

    return accreditation['groupe'] == '*' &&
        accreditation['exclut_administration'] != true;
  }

  /// Détails techniques (appareils, bornes, points QR, firmwares, WiFi des
  /// bornes) : réservés à l'accréditation « Conception » (`acces_technique`).
  /// À l'inverse d'[_aAccesTotal], l'absence d'accréditation ne donne PAS le
  /// droit — le drapeau doit être présent et vrai. L'API (middleware
  /// `technique`) fait foi ; on masque les rubriques pour ne pas ouvrir un
  /// écran qui répondrait 403.
  static bool _aAccesTechnique(AdminSession session) {
    final accreditation = session.user?['accreditation'];
    return accreditation is Map && accreditation['acces_technique'] == true;
  }

  /// Rôles par portée (refonte spécialités). On ne filtre finement que les
  /// accréditations « structurées » (spécialités et/ou classes) ; une
  /// accréditation sans portée structurée garde le menu complet d'avant.
  static bool _nonVide(AdminSession session, String cle) {
    final a = session.user?['accreditation'];
    return a is Map && a[cle] is List && (a[cle] as List).isNotEmpty;
  }

  static bool _aPorteeStructuree(AdminSession session) =>
      _nonVide(session, 'specialites') || _nonVide(session, 'classes');

  /// Pédagogie (animateur / censeur) : EDT, notes, conseil, progression.
  static bool _pedagogie(AdminSession session) =>
      _aAccesTotal(session) || !_aPorteeStructuree(session) || _nonVide(session, 'specialites');

  /// Discipline (surveillant général) : signalements, alertes.
  static bool _discipline(AdminSession session) =>
      _aAccesTotal(session) || !_aPorteeStructuree(session) || _nonVide(session, 'classes');

  /// Suivi du personnel (validation, bilans) : Direction et rôles non structurés.
  static bool _suiviPersonnel(AdminSession session) =>
      _aAccesTotal(session) || !_aPorteeStructuree(session);

  static List<_AdminMenuGroup> _groupesPour({
    required bool accesTotal,
    required bool accesTechnique,
    required bool pedagogie,
    required bool discipline,
    required bool suiviPersonnel,
    VoidCallback? onSignalements,
    VoidCallback? onAssiduite,
  }) => [
    _AdminMenuGroup(
      title: "Vue d'ensemble",
      entries: [
        _AdminMenuEntry(
          title: 'Tableau de bord',
          icon: Symbols.dashboard_rounded,
          // Le Surveillant Général (discipline, sans accès total) atterrit sur
          // le tableau de bord vie scolaire plutôt que sur le dashboard du
          // personnel : c'est son écran de travail.
          screen: (discipline && !accesTotal)
              ? const AdminSurveillanceScreen()
              : AdminDashboardScreen(
                  onSignalements: onSignalements,
                  onAssiduite: onAssiduite,
                ),
        ),
        _AdminMenuEntry(
          title: 'Scanner',
          icon: Symbols.qr_code_scanner_rounded,
          screen: const AdminScanScreen(),
        ),
      ],
    ),
    _AdminMenuGroup(
      title: 'Personnel & structure',
      entries: [
        if (pedagogie)
          _AdminMenuEntry(
            title: 'Personnel',
            icon: Symbols.badge_rounded,
            screen: AdminPersonnelScreen(),
          ),
        if (accesTotal)
          _AdminMenuEntry(
            title: 'Classes',
            icon: Symbols.school_rounded,
            screen: const AdminClassesScreen(),
          ),
        _AdminMenuEntry(
          title: 'Élèves',
          icon: Symbols.groups_rounded,
          screen: const AdminElevesScreen(),
        ),
        if (accesTotal)
          _AdminMenuEntry(
            title: 'Disciplines',
            icon: Symbols.menu_book_rounded,
            screen: const AdminDisciplinesScreen(),
          ),
        if (accesTotal)
          _AdminMenuEntry(
            title: 'Spécialités',
            icon: Symbols.account_tree_rounded,
            screen: const AdminStructureScreen(),
          ),
        if (accesTotal)
          _AdminMenuEntry(
            title: 'Référentiel APC',
            icon: Symbols.view_module_rounded,
            screen: const AdminReferentielScreen(),
          ),
        if (pedagogie)
          _AdminMenuEntry(
            title: 'Emplois du temps',
            icon: Symbols.schedule_rounded,
            screen: const AdminEmploisScreen(),
          ),
      ],
    ),
    _AdminMenuGroup(
      title: 'Présence',
      entries: [
        // Pour le SG, le tableau de bord vie scolaire est déjà son écran
        // d'accueil ci-dessus : on ne le duplique ici que pour la Direction
        // (accès total), qui garde le dashboard du personnel en accueil.
        if (accesTotal)
          _AdminMenuEntry(
            title: 'Tableau de bord vie scolaire',
            icon: Symbols.monitor_heart_rounded,
            screen: const AdminSurveillanceScreen(),
          ),
        if (suiviPersonnel)
          _AdminMenuEntry(
            title: 'Validation',
            icon: Symbols.fact_check_rounded,
            screen: const AdminValidationScreen(),
          ),
        if (suiviPersonnel)
          _AdminMenuEntry(
            title: 'Retards',
            icon: Symbols.timer_rounded,
            screen: const AdminRetardsScreen(),
          ),
        if (suiviPersonnel)
          _AdminMenuEntry(
            title: 'Classement de ponctualité',
            icon: Symbols.military_tech_rounded,
            screen: const AdminPonctualiteScreen(),
          ),
        if (suiviPersonnel)
          _AdminMenuEntry(
            title: 'Classement d’assiduité',
            icon: Symbols.insights_rounded,
            screen: const AdminAssiduiteScreen(),
          ),
        if (discipline)
          _AdminMenuEntry(
            title: 'Signalements',
            icon: Symbols.flag_rounded,
            screen: const AdminSignalementsScreen(),
          ),
        if (accesTotal)
          _AdminMenuEntry(
            title: 'Fériés',
            icon: Symbols.event_busy_rounded,
            screen: const AdminFeriesScreen(),
          ),
        if (discipline)
          _AdminMenuEntry(
            title: 'Alertes',
            icon: Symbols.warning_amber_rounded,
            screen: const AdminAlertesScreen(),
          ),
        if (suiviPersonnel)
          _AdminMenuEntry(
            title: 'Sans présence',
            icon: Symbols.person_off_rounded,
            screen: const AdminSansPresenceScreen(),
          ),
      ],
    ),
    _AdminMenuGroup(
      title: 'Pédagogie',
      entries: [
        if (pedagogie) ...[
          _AdminMenuEntry(
            title: 'Cahier de texte',
            icon: Symbols.import_contacts_rounded,
            screen: const AdminCahierTexteScreen(),
          ),
          _AdminMenuEntry(
            title: 'Fiche de progression',
            icon: Symbols.auto_stories_rounded,
            screen: const AdminFicheProgressionScreen(),
          ),
          _AdminMenuEntry(
            title: 'Statistiques',
            icon: Symbols.insights_rounded,
            screen: const AdminStatsPedagogieScreen(),
          ),
          _AdminMenuEntry(
            title: 'Attribution des modules',
            icon: Symbols.assignment_ind_rounded,
            screen: const AdminAttributionsScreen(),
          ),
          _AdminMenuEntry(
            title: 'Saisie des notes',
            icon: Symbols.grading_rounded,
            screen: const AdminNotesScreen(),
          ),
          _AdminMenuEntry(
            title: 'Notes (système classique)',
            icon: Symbols.grade_rounded,
            screen: const AdminNotesClassiquesScreen(),
          ),
          _AdminMenuEntry(
            title: 'Conseil de classe',
            icon: Symbols.how_to_vote_rounded,
            screen: const AdminConseilScreen(),
          ),
          _AdminMenuEntry(
            title: 'Conseil (système classique)',
            icon: Symbols.how_to_vote_rounded,
            screen: const AdminConseilClassiqueScreen(),
          ),
        ],
      ],
    ),
    _AdminMenuGroup(
      title: 'Administration',
      entries: [
        // Détails techniques : réservés à l'accréditation « Conception ».
        if (accesTechnique) ...[
          _AdminMenuEntry(
            title: 'Appareils',
            icon: Symbols.devices_rounded,
            screen: const AdminDevicesScreen(),
          ),
          _AdminMenuEntry(
            title: 'Bornes BLE',
            icon: Symbols.bluetooth_rounded,
            screen: const AdminBornesScreen(),
          ),
          _AdminMenuEntry(
            title: 'Points QR',
            icon: Symbols.qr_code_rounded,
            screen: const AdminQrPointsScreen(),
          ),
          _AdminMenuEntry(
            title: 'Firmwares (OTA)',
            icon: Symbols.system_update_alt_rounded,
            screen: const AdminFirmwaresScreen(),
          ),
        ],
        if (accesTotal)
          _AdminMenuEntry(
            title: 'Accréditations',
            icon: Symbols.verified_user_rounded,
            screen: const AdminAccreditationsScreen(),
          ),
        if (accesTotal)
          _AdminMenuEntry(
            title: "Journal d'audit",
            icon: Symbols.fact_check_rounded,
            screen: const AdminJournalAuditScreen(),
          ),
        if (accesTotal)
          _AdminMenuEntry(
            title: 'Configuration',
            icon: Symbols.tune_rounded,
            screen: const AdminConfigurationScreen(),
          ),
        // La configuration directe d'une borne par son WiFi est un détail
        // technique, au même titre que les écrans ci-dessus.
        if (accesTechnique)
          _AdminMenuEntry(
            title: 'Configurer une borne',
            icon: Symbols.settings_input_antenna_rounded,
            screen: const AdminBorneConfigScreen(),
          ),
      ],
    ),
  ];

  List<_AdminMenuGroup> _groups = _groupesPour(
    accesTotal: false,
    accesTechnique: false,
    pedagogie: true,
    discipline: true,
    suiviPersonnel: true,
  );
  List<_AdminMenuEntry> _flatEntries = const [];

  /// Les quatre destinations de la barre basse, désignées par leur titre et
  /// non par leur position : une rubrique insérée au milieu d'un groupe
  /// décalerait des index codés en dur, et la barre pointerait ailleurs.
  static const _primaryTitles = [
    'Tableau de bord',
    'Scanner',
    'Retards',
    'Personnel',
  ];

  List<int> get _primaryIndexes => [
    for (final titre in _primaryTitles)
      _flatEntries.indexWhere((entry) => entry.title == titre),
  ];

  int _index = 0;

  /// Boutons d'action de l'écran actif (filtres, import/export, « + »),
  /// publiés dans l'AppBar verte. Vide quand l'écran n'en a pas.
  final ValueNotifier<List<Widget>> _appBarActions = ValueNotifier(const []);

  @override
  void dispose() {
    _appBarActions.dispose();
    super.dispose();
  }

  Future<void> _logout() async {
    await context.read<AdminSession>().logout();
  }

  void _openChangePassword() {
    final session = context.read<AdminSession>();
    Navigator.of(context).push(
      MaterialPageRoute(
        builder: (_) => ChangePasswordScreen(onSubmit: session.updatePassword),
      ),
    );
  }

  void _select(int index) {
    // Les boutons d'AppBar appartiennent à l'écran : en changer les efface, le
    // nouvel écran republie les siens.
    _appBarActions.value = const [];
    setState(() => _index = index);
  }

  void _selectByTitle(String title) {
    final index = _flatEntries.indexWhere((entry) => entry.title == title);
    if (index >= 0) _select(index);
  }

  void _showMore() {
    showModalBottomSheet<void>(
      context: context,
      showDragHandle: true,
      backgroundColor: AuditronColors.ink50,
      builder: (context) => SafeArea(
        child: ListView(
          padding: const EdgeInsets.fromLTRB(16, 0, 16, 24),
          children: [
            Text(
              'Toutes les rubriques',
              style: Theme.of(context).textTheme.titleLarge,
            ),
            const SizedBox(height: 12),
            for (final group in _groups)
              Card(
                margin: const EdgeInsets.only(bottom: 12),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Padding(
                      padding: const EdgeInsets.fromLTRB(16, 14, 16, 4),
                      child: Text(
                        group.title,
                        style: Theme.of(context).textTheme.labelLarge?.copyWith(
                          color: AuditronColors.brand700,
                        ),
                      ),
                    ),
                    for (final entry in group.entries)
                      ListTile(
                        leading: Icon(
                          entry.icon,
                          color: AuditronColors.brand700,
                        ),
                        title: Text(entry.title),
                        // Comparaison par titre, pas par instance : `_flatEntries`
                        // est reconstruit à chaque build, donc l'entrée capturée
                        // par cette feuille n'est plus la même instance.
                        trailing: _flatEntries[_index].title == entry.title
                            ? const Icon(
                                Symbols.check_rounded,
                                color: AuditronColors.orange700,
                              )
                            : null,
                        onTap: () {
                          Navigator.pop(context);
                          // Par titre : `indexOf(entry)` renvoyait -1 après un
                          // rebuild (instance périmée) → `_select(-1)` plantait.
                          _selectByTitle(entry.title);
                        },
                      ),
                  ],
                ),
              ),
          ],
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final session = context.watch<AdminSession>();
    _groups = _groupesPour(
      accesTotal: _aAccesTotal(session),
      accesTechnique: _aAccesTechnique(session),
      pedagogie: _pedagogie(session),
      discipline: _discipline(session),
      suiviPersonnel: _suiviPersonnel(session),
      onSignalements: () => _selectByTitle('Signalements'),
      onAssiduite: () => _selectByTitle('Classement d’assiduité'),
    )
        // Un groupe dont toutes les entrées sont masquées disparaît (titre compris).
        .where((g) => g.entries.isNotEmpty)
        .toList();
    _flatEntries = [for (final g in _groups) ...g.entries];
    if (_index < 0 || _index >= _flatEntries.length) _index = 0;

    // Coquille "one page" : les destinations se pilotent par setState, pas par
    // le Navigator, donc rien à empiler pour le bouton retour système. Sans ce
    // PopScope, ce bouton fermerait directement l'app depuis n'importe quelle
    // destination au lieu de ramener au tableau de bord.
    return PopScope(
      canPop: _index == 0,
      onPopInvokedWithResult: (didPop, result) {
        if (!didPop) setState(() => _index = 0);
      },
      child: Scaffold(
        appBar: buildAuditronAppBar(
          context,
          title: _index == 0 ? 'Espace direction' : _flatEntries[_index].title,
          subtitle: _index == 0
              ? 'Présences de l’établissement'
              : 'Espace direction',
          automaticallyImplyLeading: false,
          actions: [
            // Les boutons publiés par l'écran actif (filtres, import/export,
            // « + ») sont rendus via un ValueListenableBuilder : seul l'AppBar
            // se reconstruit quand ils changent, PAS tout le home — sinon la
            // republication des actions par l'écran relançait un rebuild du
            // home, qui republiait… (boucle infinie « setState pendant lock »).
            ValueListenableBuilder<List<Widget>>(
              valueListenable: _appBarActions,
              builder: (context, extras, _) => Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  ...extras,
                  PopupMenuButton<String>(
                    tooltip: 'Compte direction',
                    onSelected: (value) {
                      switch (value) {
                        case 'password':
                          _openChangePassword();
                        case 'logout':
                          _logout();
                      }
                    },
                    itemBuilder: (_) => const [
                PopupMenuItem(
                  value: 'password',
                  child: ListTile(
                    leading: Icon(Symbols.lock_rounded),
                    title: Text('Modifier le mot de passe'),
                    contentPadding: EdgeInsets.zero,
                  ),
                ),
                PopupMenuItem(
                  value: 'logout',
                  child: ListTile(
                    leading: Icon(Symbols.logout_rounded),
                    title: Text('Déconnexion'),
                    contentPadding: EdgeInsets.zero,
                  ),
                ),
              ],
            ),
                ],
              ),
            ),
          ],
        ),
        bottomNavigationBar: NavigationBar(
          selectedIndex: _primaryIndexes.contains(_index)
              ? _primaryIndexes.indexOf(_index)
              : 4,
          onDestinationSelected: (index) {
            if (index == 4) {
              _showMore();
            } else {
              final cible = _primaryIndexes[index];
              if (cible >= 0) _select(cible);
            }
          },
          destinations: const [
            NavigationDestination(
              icon: Icon(Symbols.dashboard_rounded),
              selectedIcon: Icon(Symbols.dashboard_rounded),
              label: 'Accueil',
            ),
            NavigationDestination(
              icon: Icon(Symbols.qr_code_scanner_rounded),
              label: 'Scanner',
            ),
            NavigationDestination(
              icon: Icon(Symbols.timer_rounded),
              label: 'Retards',
            ),
            NavigationDestination(
              icon: Icon(Symbols.badge_rounded),
              label: 'Personnel',
            ),
            NavigationDestination(
              icon: Icon(Symbols.grid_view_rounded),
              label: 'Plus',
            ),
          ],
        ),
        body: AdminChrome(
          appBarActions: _appBarActions,
          child: Column(
            children: [
              const SyncStatusBanner(),
              Expanded(child: _flatEntries[_index].screen),
            ],
          ),
        ),
      ),
    );
  }
}
