import 'package:flutter/material.dart';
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
import 'admin_dashboard_screen.dart';
import 'admin_devices_screen.dart';
import 'admin_disciplines_screen.dart';
import 'admin_eleves_screen.dart';
import 'admin_emplois_screen.dart';
import 'admin_feries_screen.dart';
import 'admin_fiche_progression_screen.dart';
import 'admin_firmwares_screen.dart';
import 'admin_journal_audit_screen.dart';
import 'admin_notes_screen.dart';
import 'admin_personnel_screen.dart';
import 'admin_ponctualite_screen.dart';
import 'admin_qr_points_screen.dart';
import 'admin_referentiel_screen.dart';
import 'admin_retards_screen.dart';
import 'admin_sans_presence_screen.dart';
import 'admin_scan_screen.dart';
import 'admin_signalements_screen.dart';
import 'admin_structure_screen.dart';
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

  static List<_AdminMenuGroup> _groupesPour({
    required bool accesTotal,
    required bool accesTechnique,
    VoidCallback? onSignalements,
    VoidCallback? onAssiduite,
  }) => [
    _AdminMenuGroup(
      title: "Vue d'ensemble",
      entries: [
        _AdminMenuEntry(
          title: 'Tableau de bord',
          icon: Icons.dashboard,
          screen: AdminDashboardScreen(
            onSignalements: onSignalements,
            onAssiduite: onAssiduite,
          ),
        ),
        _AdminMenuEntry(
          title: 'Scanner',
          icon: Icons.qr_code_scanner,
          screen: const AdminScanScreen(),
        ),
      ],
    ),
    _AdminMenuGroup(
      title: 'Personnel & structure',
      entries: [
        _AdminMenuEntry(
          title: 'Personnel',
          icon: Icons.badge,
          screen: AdminPersonnelScreen(),
        ),
        _AdminMenuEntry(
          title: 'Classes',
          icon: Icons.school,
          screen: const AdminClassesScreen(),
        ),
        _AdminMenuEntry(
          title: 'Élèves',
          icon: Icons.groups_outlined,
          screen: const AdminElevesScreen(),
        ),
        _AdminMenuEntry(
          title: 'Disciplines',
          icon: Icons.menu_book,
          screen: const AdminDisciplinesScreen(),
        ),
        _AdminMenuEntry(
          title: 'Structure',
          icon: Icons.account_tree_outlined,
          screen: const AdminStructureScreen(),
        ),
        _AdminMenuEntry(
          title: 'Référentiel APC',
          icon: Icons.view_module_outlined,
          screen: const AdminReferentielScreen(),
        ),
        _AdminMenuEntry(
          title: 'Emplois du temps',
          icon: Icons.schedule,
          screen: const AdminEmploisScreen(),
        ),
      ],
    ),
    _AdminMenuGroup(
      title: 'Présence',
      entries: [
        _AdminMenuEntry(
          title: 'Validation',
          icon: Icons.fact_check,
          screen: const AdminValidationScreen(),
        ),
        _AdminMenuEntry(
          title: 'Retards',
          icon: Icons.timer_outlined,
          screen: const AdminRetardsScreen(),
        ),
        _AdminMenuEntry(
          title: 'Classement de ponctualité',
          icon: Icons.military_tech_outlined,
          screen: const AdminPonctualiteScreen(),
        ),
        _AdminMenuEntry(
          title: 'Classement d’assiduité',
          icon: Icons.insights,
          screen: const AdminAssiduiteScreen(),
        ),
        _AdminMenuEntry(
          title: 'Signalements',
          icon: Icons.flag,
          screen: const AdminSignalementsScreen(),
        ),
        _AdminMenuEntry(
          title: 'Fériés',
          icon: Icons.event_busy,
          screen: const AdminFeriesScreen(),
        ),
        _AdminMenuEntry(
          title: 'Alertes',
          icon: Icons.warning_amber,
          screen: const AdminAlertesScreen(),
        ),
        _AdminMenuEntry(
          title: 'Sans présence',
          icon: Icons.person_off_outlined,
          screen: const AdminSansPresenceScreen(),
        ),
      ],
    ),
    _AdminMenuGroup(
      title: 'Pédagogie',
      entries: [
        _AdminMenuEntry(
          title: 'Cahier de texte',
          icon: Icons.import_contacts,
          screen: const AdminCahierTexteScreen(),
        ),
        _AdminMenuEntry(
          title: 'Fiche de progression',
          icon: Icons.auto_stories,
          screen: const AdminFicheProgressionScreen(),
        ),
        _AdminMenuEntry(
          title: 'Attribution des modules',
          icon: Icons.assignment_ind_outlined,
          screen: const AdminAttributionsScreen(),
        ),
        _AdminMenuEntry(
          title: 'Saisie des notes',
          icon: Icons.grading,
          screen: const AdminNotesScreen(),
        ),
        _AdminMenuEntry(
          title: 'Conseil de classe',
          icon: Icons.how_to_vote_outlined,
          screen: const AdminConseilScreen(),
        ),
      ],
    ),
    _AdminMenuGroup(
      title: 'Administration',
      entries: [
        // Détails techniques : réservés à l'accréditation « Conception ».
        if (accesTechnique) ...[
          _AdminMenuEntry(
            title: 'Appareils',
            icon: Icons.devices,
            screen: const AdminDevicesScreen(),
          ),
          _AdminMenuEntry(
            title: 'Bornes BLE',
            icon: Icons.bluetooth,
            screen: const AdminBornesScreen(),
          ),
          _AdminMenuEntry(
            title: 'Points QR',
            icon: Icons.qr_code,
            screen: const AdminQrPointsScreen(),
          ),
          _AdminMenuEntry(
            title: 'Firmwares (OTA)',
            icon: Icons.system_update_alt,
            screen: const AdminFirmwaresScreen(),
          ),
        ],
        _AdminMenuEntry(
          title: 'Accréditations',
          icon: Icons.verified_user_outlined,
          screen: const AdminAccreditationsScreen(),
        ),
        if (accesTotal)
          _AdminMenuEntry(
            title: "Journal d'audit",
            icon: Icons.fact_check_outlined,
            screen: const AdminJournalAuditScreen(),
          ),
        _AdminMenuEntry(
          title: 'Configuration',
          icon: Icons.tune,
          screen: const AdminConfigurationScreen(),
        ),
        // La configuration directe d'une borne par son WiFi est un détail
        // technique, au même titre que les écrans ci-dessus.
        if (accesTechnique)
          _AdminMenuEntry(
            title: 'Configurer une borne',
            icon: Icons.settings_input_antenna,
            screen: const AdminBorneConfigScreen(),
          ),
      ],
    ),
  ];

  List<_AdminMenuGroup> _groups = _groupesPour(
    accesTotal: false,
    accesTechnique: false,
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
  void initState() {
    super.initState();
    _appBarActions.addListener(_onChromeChanged);
  }

  @override
  void dispose() {
    _appBarActions.removeListener(_onChromeChanged);
    _appBarActions.dispose();
    super.dispose();
  }

  void _onChromeChanged() {
    if (mounted) setState(() {});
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
                        trailing: _flatEntries[_index] == entry
                            ? const Icon(
                                Icons.check,
                                color: AuditronColors.orange700,
                              )
                            : null,
                        onTap: () {
                          Navigator.pop(context);
                          _select(_flatEntries.indexOf(entry));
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
      onSignalements: () => _selectByTitle('Signalements'),
      onAssiduite: () => _selectByTitle('Classement d’assiduité'),
    );
    _flatEntries = [for (final g in _groups) ...g.entries];
    if (_index >= _flatEntries.length) _index = 0;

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
            // Boutons publiés par l'écran actif (filtres, import/export, « + »).
            ..._appBarActions.value,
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
                    leading: Icon(Icons.lock_outline),
                    title: Text('Modifier le mot de passe'),
                    contentPadding: EdgeInsets.zero,
                  ),
                ),
                PopupMenuItem(
                  value: 'logout',
                  child: ListTile(
                    leading: Icon(Icons.logout),
                    title: Text('Déconnexion'),
                    contentPadding: EdgeInsets.zero,
                  ),
                ),
              ],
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
              icon: Icon(Icons.dashboard_outlined),
              selectedIcon: Icon(Icons.dashboard),
              label: 'Accueil',
            ),
            NavigationDestination(
              icon: Icon(Icons.qr_code_scanner),
              label: 'Scanner',
            ),
            NavigationDestination(
              icon: Icon(Icons.timer_outlined),
              label: 'Retards',
            ),
            NavigationDestination(
              icon: Icon(Icons.badge_outlined),
              label: 'Personnel',
            ),
            NavigationDestination(
              icon: Icon(Icons.grid_view_rounded),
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
