import 'package:flutter/material.dart';

import '../../services/admin_api_client.dart';
import '../../services/offline/offline_cache.dart';
import '../../theme.dart';
import '../../widgets/admin/admin_chrome.dart';
import '../../widgets/admin/admin_crud_screen.dart';
import '../../widgets/admin/admin_field_spec.dart';
import '../../widgets/admin/admin_select_field.dart';
import '../../widgets/admin/matricule_national_field.dart';
import '../../widgets/admin/spreadsheet_actions.dart';

/// Élèves et inscriptions (§bulletins APC) — équivalent mobile de
/// `ElevesPage.jsx`.
///
/// Deux onglets parce que ce sont deux choses : l'**identité** d'un élève ne
/// change pas d'une année à l'autre, son **inscription** change chaque année —
/// classe, statut régulier ou redoublant. C'est l'inscription que désigneront
/// les notes et les bulletins, et c'est elle qui permet à un redoublant de
/// garder son année précédente intacte.
class AdminElevesScreen extends StatefulWidget {
  const AdminElevesScreen({super.key});

  @override
  State<AdminElevesScreen> createState() => _AdminElevesScreenState();
}

class _AdminElevesScreenState extends State<AdminElevesScreen>
    with SingleTickerProviderStateMixin {
  late final TabController _tab;
  final _fichesTabKey = GlobalKey<_FichesTabState>();
  final _fichesCrudKey = GlobalKey<AdminCrudScreenState>();
  final _inscriptionsCrudKey = GlobalKey<AdminCrudScreenState>();

  ValueNotifier<List<Widget>>? _chromeSlot;
  List<Widget>? _published;

  @override
  void initState() {
    super.initState();
    _tab = TabController(length: 2, vsync: this)..addListener(_onTab);
  }

  void _onTab() {
    if (!_tab.indexIsChanging) _publishChrome();
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    _publishChrome();
  }

  Widget _plus(VoidCallback onPressed, String tooltip) => IconButton.filled(
    onPressed: onPressed,
    icon: const Icon(Icons.add),
    tooltip: tooltip,
    style: IconButton.styleFrom(
      backgroundColor: AuditronColors.orange700,
      foregroundColor: Colors.white,
    ),
  );

  // Chrome propre à l'onglet actif : les deux onglets portent chacun un
  // AdminCrudScreen monté, c'est donc le parent (et non eux) qui publie, pour
  // éviter qu'ils se marchent dessus dans l'AppBar.
  List<Widget> _chromeActions() {
    if (_tab.index == 0) {
      return [
        IconButton(
          tooltip: 'Filtres',
          icon: const Icon(Icons.filter_list),
          onPressed: () => _fichesTabKey.currentState?.openFilters(),
        ),
        SpreadsheetActionsBar(
          entity: 'eleves',
          onImported: () => _fichesCrudKey.currentState?.refresh(),
        ),
        _plus(
          () => _fichesCrudKey.currentState?.createItem(),
          'Nouvel élève',
        ),
      ];
    }
    return [
      _plus(
        () => _inscriptionsCrudKey.currentState?.createItem(),
        'Nouvelle inscription',
      ),
    ];
  }

  void _publishChrome() {
    final slot = AdminChrome.of(context);
    if (slot == null) return;
    _chromeSlot = slot;
    final actions = _chromeActions();
    _published = actions;
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) slot.value = actions;
    });
  }

  @override
  void dispose() {
    final slot = _chromeSlot;
    if (slot != null && identical(slot.value, _published)) {
      slot.value = const [];
    }
    _tab.removeListener(_onTab);
    _tab.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    // Pas de titre d'écran ici : l'en-tête vert porte déjà « Élèves ».
    return Column(
      children: [
        TabBar(
          controller: _tab,
          labelColor: AuditronColors.brand700,
          unselectedLabelColor: AuditronColors.ink500,
          indicatorColor: AuditronColors.brand700,
          tabs: const [
            Tab(text: 'Fiches élèves'),
            Tab(text: 'Inscriptions'),
          ],
        ),
        Expanded(
          child: TabBarView(
            controller: _tab,
            children: [
              _FichesTab(key: _fichesTabKey, crudKey: _fichesCrudKey),
              _InscriptionsTab(crudKey: _inscriptionsCrudKey),
            ],
          ),
        ),
      ],
    );
  }
}

/// Fiches élèves, filtrables par classe et par année : l'effectif affiché est
/// celui des inscriptions actives, pas la valeur saisie sur la fiche de
/// classe — c'est lui qu'imprimera le bulletin.
class _FichesTab extends StatefulWidget {
  final GlobalKey<AdminCrudScreenState> crudKey;
  const _FichesTab({super.key, required this.crudKey});

  @override
  State<_FichesTab> createState() => _FichesTabState();
}

class _FichesTabState extends State<_FichesTab> {
  static final _classeField = AdminFieldSpec(
    key: 'classe_id',
    label: 'Classe',
    type: AdminFieldType.select,
    optionsEndpoint: '/classes',
    optionLabel: (c) => '${c['code']} · ${c['nom']}',
  );

  dynamic _classeId;
  String _annee = '';
  List<String> _annees = const [];

  @override
  void initState() {
    super.initState();
    _chargerAnnees();
  }

  Future<void> _chargerAnnees() async {
    try {
      final data = await OfflineCache.instance.readThrough(
        'admin_eleves_annees',
        () => AdminApiClient.instance.get('/eleves/annees'),
      );
      final liste = data is Map && data['data'] is List
          ? data['data'] as List
          : (data is List ? data : const []);
      if (mounted) setState(() => _annees = liste.map((a) => '$a').toList());
    } catch (_) {
      // Liste d'années indisponible : le filtre reste sur « en cours ».
    }
  }

  /// Filtres (classe, année) en feuille, ouverte par le bouton « filtres » de
  /// l'AppBar verte. Chaque choix recharge la liste (setState) et rafraîchit la
  /// feuille (setSheet).
  void openFilters() {
    showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      builder: (sheetContext) => StatefulBuilder(
        builder: (sheetContext, setSheet) {
          void apply(VoidCallback fn) {
            setState(fn);
            setSheet(() {});
          }

          final actif = _classeId != null || _annee.isNotEmpty;
          return SafeArea(
            child: Padding(
              padding: EdgeInsets.only(
                left: 16,
                right: 16,
                top: 16,
                bottom: MediaQuery.of(sheetContext).viewInsets.bottom + 16,
              ),
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(
                    children: [
                      Expanded(
                        child: Text(
                          'Filtrer les élèves',
                          style: Theme.of(sheetContext).textTheme.titleLarge,
                        ),
                      ),
                      if (actif)
                        TextButton.icon(
                          onPressed: () => apply(() {
                            _classeId = null;
                            _annee = '';
                          }),
                          icon: const Icon(
                            Icons.filter_alt_off_outlined,
                            size: 18,
                          ),
                          label: const Text('Effacer'),
                        ),
                    ],
                  ),
                  const SizedBox(height: 12),
                  AdminSelectField(
                    field: _classeField,
                    value: _classeId,
                    onChanged: (v) => apply(() => _classeId = v),
                  ),
                  const SizedBox(height: 8),
                  AdminSearchableSelect(
                    label: 'Année scolaire',
                    value: _annee,
                    options: [
                      const AdminFieldOption('', 'En cours'),
                      for (final a in _annees) AdminFieldOption(a, a),
                    ],
                    onChanged: (v) =>
                        apply(() => _annee = v == null ? '' : '$v'),
                  ),
                  const SizedBox(height: 16),
                  SizedBox(
                    width: double.infinity,
                    child: FilledButton(
                      onPressed: () => Navigator.pop(sheetContext),
                      child: const Text('Fermer'),
                    ),
                  ),
                ],
              ),
            ),
          );
        },
      ),
    );
  }

  Map<String, String> get _filtres => {
    if (_classeId != null) 'classe_id': '$_classeId',
    if (_annee.isNotEmpty) 'annee': _annee,
  };

  String get _resource => _filtres.isEmpty
      ? '/eleves'
      : '/eleves?${Uri(queryParameters: _filtres).query}';

  @override
  Widget build(BuildContext context) {
    final suffixe = _filtres.isEmpty
        ? ''
        : '_${_filtres.values.join('_')}';

    return AdminCrudScreen(
      key: widget.crudKey,
      publishChrome: false,
      title: '',
      resourcePath: '/eleves',
      listPath: _resource,
      cacheKey: 'admin_eleves$suffixe',
      icon: Icons.person_outline,
      searchFields: const [
        'matricule',
        'matricule_national',
        'nom',
        'prenoms',
        'nom_complet',
      ],
      searchHint: 'Nom, matricule…',
      fields: [
              const AdminFieldSpec(key: 'nom', label: 'Nom', required: true),
              const AdminFieldSpec(key: 'prenoms', label: 'Prénoms'),
              AdminFieldSpec(
                key: 'matricule_national',
                label: 'Matricule national',
                type: AdminFieldType.custom,
                customBuilder: (context, value, onChanged, lireValeurs) =>
                    MatriculeNationalField(
                      value: value?.toString(),
                      onChanged: onChanged,
                      lireNom: () {
                        final valeurs = lireValeurs();
                        return [valeurs['nom'], valeurs['prenoms']]
                            .where((v) => v != null && v.trim().isNotEmpty)
                            .map((v) => v!.trim())
                            .join(' ');
                      },
                    ),
              ),
              const AdminFieldSpec(
                key: 'sexe',
                label: 'Sexe',
                type: AdminFieldType.select,
                options: [
                  AdminFieldOption('F', 'Féminin'),
                  AdminFieldOption('M', 'Masculin'),
                ],
              ),
              AdminFieldSpec(
                key: 'date_naissance',
                label: 'Date de naissance',
                type: AdminFieldType.date,
                // L'API renvoie un datetime ISO : la coupe évite un 422 sur
                // une fiche rouverte pour une simple correction de nom.
                valueFrom: (item) => item['date_naissance'] == null
                    ? null
                    : '${item['date_naissance']}'.substring(0, 10),
              ),
              const AdminFieldSpec(
                key: 'lieu_naissance',
                label: 'Lieu de naissance',
              ),
              const AdminFieldSpec(key: 'telephone', label: 'Téléphone'),
            ],
            itemTitle: (item) =>
                item['nom_complet']?.toString() ??
                [item['nom'], item['prenoms']]
                    .where((v) => v != null)
                    .join(' '),
            itemSubtitle: (item) {
              final inscription = item['inscriptions'] is List &&
                      (item['inscriptions'] as List).isNotEmpty
                  ? (item['inscriptions'] as List).first as Map
                  : null;
              return [
                item['matricule_national'],
                if (item['sexe'] != null) item['sexe'],
                if (inscription?['classe'] is Map)
                  inscription!['classe']['code'],
                if (inscription != null)
                  inscription['statut'] == 'redoublant'
                      ? 'Redoublant'
                      : 'Régulier',
              ].where((v) => v != null && '$v'.isNotEmpty).join(' · ');
            },
    );
  }
}

/// Inscriptions : un élève n'en a qu'une par année — changer de classe en
/// cours d'année modifie celle-ci, il n'y en a pas deux.
class _InscriptionsTab extends StatelessWidget {
  final GlobalKey<AdminCrudScreenState> crudKey;
  const _InscriptionsTab({required this.crudKey});

  @override
  Widget build(BuildContext context) {
    return AdminCrudScreen(
      key: crudKey,
      publishChrome: false,
      title: '',
      resourcePath: '/inscriptions',
      cacheKey: 'admin_inscriptions',
      icon: Icons.how_to_reg_outlined,
      searchFields: const ['annee_scolaire', 'statut'],
      searchHint: 'Élève, classe, année…',
      fields: [
        AdminFieldSpec(
          key: 'eleve_id',
          label: 'Élève',
          type: AdminFieldType.select,
          required: true,
          optionsEndpoint: '/eleves',
          optionLabel: (e) =>
              '${e['nom_complet'] ?? e['nom']} · ${e['matricule_national'] ?? ''}',
        ),
        AdminFieldSpec(
          key: 'classe_id',
          label: 'Classe',
          type: AdminFieldType.select,
          required: true,
          optionsEndpoint: '/classes',
          optionLabel: (c) => '${c['code']} · ${c['nom']}',
        ),
        const AdminFieldSpec(
          key: 'annee_scolaire',
          label: 'Année scolaire',
          helperText: 'Laisser vide pour l’année en cours',
        ),
        const AdminFieldSpec(
          key: 'statut',
          label: 'Statut',
          type: AdminFieldType.select,
          options: [
            AdminFieldOption('regulier', 'Régulier'),
            AdminFieldOption('redoublant', 'Redoublant'),
          ],
        ),
      ],
      itemTitle: (item) =>
          '${item['eleve'] is Map ? (item['eleve']['nom_complet'] ?? '—') : '—'}',
      itemSubtitle: (item) => [
        if (item['eleve'] is Map && item['eleve']['matricule_national'] != null)
          item['eleve']['matricule_national'],
        if (item['classe'] is Map) item['classe']['code'],
        item['annee_scolaire'],
        item['statut'] == 'redoublant' ? 'Redoublant' : 'Régulier',
        if (item['actif'] == false) 'Inactive',
      ].where((v) => v != null && '$v'.isNotEmpty).join(' · '),
    );
  }
}
