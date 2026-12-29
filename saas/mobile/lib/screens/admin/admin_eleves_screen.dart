import 'package:auditron_x_app/utils/photo_picker.dart';
import 'package:material_symbols_icons/symbols.dart';
import 'package:auditron_x_app/widgets/auditron_loader.dart';
import 'package:flutter/material.dart';

import '../../services/admin_api_client.dart';
import '../../services/api_client.dart';
import '../../theme.dart';
import '../../widgets/admin/admin_chrome.dart';
import '../../widgets/admin/admin_crud_screen.dart';
import '../../widgets/admin/admin_field_spec.dart';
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
    icon: const Icon(Symbols.add_rounded),
    tooltip: tooltip,
    style: IconButton.styleFrom(
      backgroundColor: AuditronColors.orange700,
      foregroundColor: Colors.white,
    ),
  );

  // Chrome propre à l'onglet actif, dans l'en-tête vert. L'onglet « Fiches »
  // compose le sien lui-même (il dépend de sa sous-navigation classe → élèves),
  // le parent ne fait que le relayer et republier quand il change.
  List<Widget> _chromeActions() {
    if (_tab.index == 0) {
      return _fichesTabKey.currentState?.chromeActions() ?? const <Widget>[];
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
              _FichesTab(key: _fichesTabKey, onChromeChanged: _publishChrome),
              _InscriptionsTab(crudKey: _inscriptionsCrudKey),
            ],
          ),
        ),
      ],
    );
  }
}

/// Fiches élèves : on choisit d'abord une classe (comme sur le web), puis on
/// voit ses élèves ; taper un élève ouvre une feuille avec sa photo, toutes ses
/// infos et ses actions (modifier, photo, supprimer).
class _FichesTab extends StatefulWidget {
  final VoidCallback onChromeChanged;
  const _FichesTab({super.key, required this.onChromeChanged});

  @override
  State<_FichesTab> createState() => _FichesTabState();
}

class _FichesTabState extends State<_FichesTab> {
  final _crudKey = GlobalKey<AdminCrudScreenState>();

  List<Map<String, dynamic>> _classes = const [];
  bool _chargementClasses = true;
  String _rechercheClasses = '';

  // Classe ouverte (null = on montre la liste des classes).
  Map<String, dynamic>? _classe;

  static final List<AdminFieldSpec> _champs = [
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
      valueFrom: (item) => item['date_naissance'] == null
          ? null
          : '${item['date_naissance']}'.substring(0, 10),
    ),
    const AdminFieldSpec(key: 'lieu_naissance', label: 'Lieu de naissance'),
    const AdminFieldSpec(key: 'telephone', label: 'Téléphone'),
  ];

  @override
  void initState() {
    super.initState();
    _chargerClasses();
    // Une fois monté, publier le chrome de l'onglet (le parent le lit depuis
    // notre GlobalKey, encore nulle à son premier passage).
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) widget.onChromeChanged();
    });
  }

  Future<void> _chargerClasses() async {
    try {
      final data = await AdminApiClient.instance.get('/classes/effectifs');
      final liste = data is Map && data['classes'] is List
          ? data['classes'] as List
          : (data is List ? data : const []);
      if (!mounted) return;
      setState(() {
        _classes = liste.cast<Map>().map(Map<String, dynamic>.from).toList();
        _chargementClasses = false;
      });
    } catch (_) {
      if (mounted) setState(() => _chargementClasses = false);
    }
  }

  void _ouvrirClasse(Map<String, dynamic> c) {
    setState(() => _classe = c);
    widget.onChromeChanged();
  }

  void _retourClasses() {
    setState(() => _classe = null);
    widget.onChromeChanged();
    _chargerClasses(); // effectifs à jour après d'éventuels ajouts
  }

  /// Boutons d'AppBar (verte) selon la sous-vue : liste des classes ou élèves.
  List<Widget> chromeActions() {
    if (_classe == null) {
      return [
        SpreadsheetActionsBar(entity: 'eleves', onImported: _chargerClasses),
      ];
    }
    return [
      SpreadsheetActionsBar(
        entity: 'eleves',
        onImported: () => _crudKey.currentState?.refresh(),
      ),
      IconButton.filled(
        onPressed: () => _crudKey.currentState?.createItem(),
        icon: const Icon(Symbols.add_rounded),
        tooltip: 'Nouvel élève',
        style: IconButton.styleFrom(
          backgroundColor: AuditronColors.orange700,
          foregroundColor: Colors.white,
        ),
      ),
    ];
  }

  void _snack(String message) {
    if (mounted) {
      ScaffoldMessenger.of(
        context,
      ).showSnackBar(SnackBar(content: Text(message)));
    }
  }

  Future<void> _changerPhoto(Map<String, dynamic> item, SourcePhoto source) async {
    final photo = await recupererPhoto(source);
    if (photo == null) return;
    try {
      await AdminApiClient.instance.sendMultipart(
        '/eleves/${item['id']}/photo',
        fileField: 'photo',
        fileBytes: photo.bytes,
        filename: photo.name,
      );
      await _crudKey.currentState?.refresh();
    } on ApiException catch (e) {
      _snack(e.message);
    }
  }

  Future<void> _supprimerPhoto(Map<String, dynamic> item) async {
    try {
      await AdminApiClient.instance.delete('/eleves/${item['id']}/photo');
      await _crudKey.currentState?.refresh();
    } on ApiException catch (e) {
      _snack(e.message);
    }
  }

  Future<void> _gererPhoto(Map<String, dynamic> item) async {
    final choix = await showModalBottomSheet<String>(
      context: context,
      builder: (_) => SafeArea(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            ListTile(
              leading: const Icon(Symbols.photo_camera_rounded),
              title: const Text('Prendre une photo'),
              onTap: () => Navigator.pop(context, 'camera'),
            ),
            ListTile(
              leading: const Icon(Symbols.image_rounded),
              title: const Text('Choisir un fichier'),
              onTap: () => Navigator.pop(context, 'fichier'),
            ),
            if (item['photo_url'] != null)
              ListTile(
                leading: const Icon(Symbols.delete_rounded),
                title: const Text('Supprimer la photo'),
                onTap: () => Navigator.pop(context, 'delete'),
              ),
          ],
        ),
      ),
    );
    if (choix == 'camera') {
      await _changerPhoto(item, SourcePhoto.camera);
    } else if (choix == 'fichier') {
      await _changerPhoto(item, SourcePhoto.fichier);
    } else if (choix == 'delete') {
      await _supprimerPhoto(item);
    }
  }

  Future<void> _openDetails(
    BuildContext context,
    Map<String, dynamic> item,
  ) async {
    await showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      useSafeArea: true,
      showDragHandle: true,
      builder: (_) => _EleveDetailsSheet(
        item: item,
        onEdit: () async {
          Navigator.pop(context);
          await _crudKey.currentState?.editItem(item);
        },
        onDelete: () async {
          Navigator.pop(context);
          await _crudKey.currentState?.deleteItem(item);
        },
        onPhoto: () async {
          Navigator.pop(context);
          await _gererPhoto(item);
        },
      ),
    );
  }

  @override
  Widget build(BuildContext context) =>
      _classe == null ? _listeClasses() : _listeEleves();

  Widget _listeClasses() {
    final q = _rechercheClasses.trim().toLowerCase();
    final visibles = q.isEmpty
        ? _classes
        : _classes
              .where(
                (c) =>
                    '${c['code']} ${c['nom'] ?? ''} ${c['niveau'] ?? ''}'
                        .toLowerCase()
                        .contains(q),
              )
              .toList();

    return Column(
      children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 12, 16, 8),
          child: TextField(
            decoration: const InputDecoration(
              prefixIcon: Icon(Symbols.search_rounded, size: 20),
              hintText: 'Rechercher une classe',
              isDense: true,
            ),
            onChanged: (v) => setState(() => _rechercheClasses = v),
          ),
        ),
        if (_chargementClasses)
          const Expanded(child: Center(child: AuditronLoaderLogo(height: 64)))
        else if (_classes.isEmpty)
          const Expanded(child: Center(child: Text('Aucune classe.')))
        else if (visibles.isEmpty)
          const Expanded(
            child: Center(child: Text('Aucune classe pour cette recherche.')),
          )
        else
          Expanded(
            child: RefreshIndicator(
              onRefresh: _chargerClasses,
              child: ListView.separated(
                padding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
                itemCount: visibles.length,
                separatorBuilder: (_, _) => const SizedBox(height: 8),
                itemBuilder: (_, i) => _carteClasse(visibles[i]),
              ),
            ),
          ),
      ],
    );
  }

  Widget _carteClasse(Map<String, dynamic> c) {
    final total = (c['total'] as num?)?.toInt();
    final filles = (c['filles'] as num?)?.toInt();
    final garcons = (c['garcons'] as num?)?.toInt();
    final sous = [
      c['nom'],
      c['niveau'],
    ].where((v) => v != null && '$v'.isNotEmpty).join(' · ');

    return Card(
      margin: EdgeInsets.zero,
      child: ListTile(
        onTap: () => _ouvrirClasse(c),
        leading: const Icon(
          Symbols.school_rounded,
          color: AuditronColors.brand700,
        ),
        title: Text(
          '${c['code']}',
          style: const TextStyle(fontWeight: FontWeight.w700),
        ),
        subtitle: Text(
          [
            if (sous.isNotEmpty) sous,
            if (filles != null && garcons != null) '$filles F · $garcons G',
          ].join(' — '),
        ),
        trailing: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            if (total != null)
              Container(
                padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                decoration: BoxDecoration(
                  color: AuditronColors.brand50,
                  borderRadius: BorderRadius.circular(999),
                ),
                child: Text(
                  '$total',
                  style: const TextStyle(
                    fontSize: 12,
                    fontWeight: FontWeight.w700,
                    color: AuditronColors.brand700,
                  ),
                ),
              ),
            const SizedBox(width: 4),
            const Icon(Symbols.chevron_right_rounded, color: AuditronColors.ink500),
          ],
        ),
      ),
    );
  }

  Widget _listeEleves() {
    final c = _classe!;
    return Column(
      children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(8, 8, 16, 0),
          child: Row(
            children: [
              TextButton.icon(
                onPressed: _retourClasses,
                icon: const Icon(Symbols.arrow_back_rounded, size: 18),
                label: const Text('Classes'),
              ),
              const SizedBox(width: 4),
              Expanded(
                child: Text(
                  '${c['code']}${c['nom'] != null ? ' · ${c['nom']}' : ''}',
                  style: const TextStyle(fontWeight: FontWeight.w700),
                  overflow: TextOverflow.ellipsis,
                ),
              ),
            ],
          ),
        ),
        Expanded(
          child: AdminCrudScreen(
            key: _crudKey,
            publishChrome: false,
            title: '',
            resourcePath: '/eleves',
            listPath: '/eleves?classe_id=${c['id']}',
            cacheKey: 'admin_eleves_${c['id']}',
            icon: Symbols.person_rounded,
            searchFields: const [
              'matricule_national',
              'nom',
              'prenoms',
              'nom_complet',
            ],
            searchHint: 'Nom, matricule…',
            fields: _champs,
            itemTitle: (item) =>
                item['nom_complet']?.toString() ??
                [
                  item['nom'],
                  item['prenoms'],
                ].where((v) => v != null).join(' '),
            itemSubtitle: (item) => [
              item['matricule_national'],
              if (item['sexe'] != null) item['sexe'],
            ].where((v) => v != null && '$v'.isNotEmpty).join(' · '),
            customListBuilder: (context, items, onEdit, onDelete) =>
                ListView.separated(
                  physics: const AlwaysScrollableScrollPhysics(),
                  padding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
                  itemCount: items.length,
                  separatorBuilder: (_, _) => const SizedBox(height: 8),
                  itemBuilder: (context, index) {
                    final item = Map<String, dynamic>.from(items[index] as Map);
                    return Card(
                      clipBehavior: Clip.antiAlias,
                      child: ListTile(
                        onTap: () => _openDetails(context, item),
                        leading: _avatar(item),
                        title: Text(
                          item['nom_complet']?.toString() ?? '—',
                          overflow: TextOverflow.ellipsis,
                        ),
                        subtitle: Text(
                          [
                            item['matricule_national'],
                            if (item['sexe'] != null) item['sexe'],
                          ].where((v) => v != null && '$v'.isNotEmpty).join(' · '),
                          overflow: TextOverflow.ellipsis,
                        ),
                        trailing: const Icon(Symbols.chevron_right_rounded),
                      ),
                    );
                  },
                ),
          ),
        ),
      ],
    );
  }

  Widget _avatar(Map<String, dynamic> item) {
    final url = item['photo_url'];
    return CircleAvatar(
      radius: 20,
      backgroundColor: AuditronColors.brand50,
      foregroundImage: (url is String && url.isNotEmpty)
          ? NetworkImage(url)
          : null,
      child: const Icon(
        Symbols.person_rounded,
        color: AuditronColors.brand700,
        size: 20,
      ),
    );
  }
}

/// Feuille détail d'un élève : photo, toutes ses infos, et ses actions
/// (modifier, gérer la photo, supprimer).
class _EleveDetailsSheet extends StatelessWidget {
  final Map<String, dynamic> item;
  final Future<void> Function() onEdit;
  final Future<void> Function() onDelete;
  final Future<void> Function() onPhoto;

  const _EleveDetailsSheet({
    required this.item,
    required this.onEdit,
    required this.onDelete,
    required this.onPhoto,
  });

  @override
  Widget build(BuildContext context) {
    final inscription =
        item['inscriptions'] is List && (item['inscriptions'] as List).isNotEmpty
        ? (item['inscriptions'] as List).first as Map
        : null;
    final details =
        <(String, Object?)>[
          ('Matricule national', item['matricule_national']),
          (
            'Sexe',
            item['sexe'] == 'F'
                ? 'Féminin'
                : item['sexe'] == 'M'
                ? 'Masculin'
                : item['sexe'],
          ),
          (
            'Né(e) le',
            item['date_naissance'] == null
                ? null
                : '${item['date_naissance']}'.substring(0, 10),
          ),
          ('Lieu de naissance', item['lieu_naissance']),
          ('Téléphone', item['telephone']),
          (
            'Classe',
            inscription?['classe'] is Map ? inscription!['classe']['code'] : null,
          ),
          (
            'Statut',
            inscription == null
                ? null
                : inscription['statut'] == 'redoublant'
                ? 'Redoublant'
                : 'Régulier',
          ),
        ].where((e) => e.$2 != null && e.$2.toString().isNotEmpty).toList();

    final url = item['photo_url'];

    return SafeArea(
      child: Padding(
        padding: const EdgeInsets.fromLTRB(20, 12, 20, 20),
        child: SingleChildScrollView(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  ClipRRect(
                    borderRadius: BorderRadius.circular(10),
                    child: (url is String && url.isNotEmpty)
                        ? Image.network(
                            url,
                            width: 72,
                            height: 72,
                            fit: BoxFit.cover,
                            errorBuilder: (_, _, _) => _placeholder(),
                          )
                        : _placeholder(),
                  ),
                  const SizedBox(width: 14),
                  Expanded(
                    child: Padding(
                      padding: const EdgeInsets.only(top: 4),
                      child: Text(
                        item['nom_complet']?.toString() ?? '—',
                        style: Theme.of(context).textTheme.headlineSmall,
                      ),
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 16),
              Wrap(
                spacing: 12,
                runSpacing: 12,
                children: [
                  SizedBox.square(
                    dimension: 48,
                    child: IconButton.filled(
                      onPressed: onEdit,
                      tooltip: 'Modifier',
                      style: IconButton.styleFrom(
                        backgroundColor: AuditronColors.orange700,
                        foregroundColor: Colors.white,
                      ),
                      icon: const Icon(Symbols.edit_rounded),
                    ),
                  ),
                  SizedBox.square(
                    dimension: 48,
                    child: IconButton.outlined(
                      onPressed: onPhoto,
                      tooltip: 'Gérer la photo',
                      icon: const Icon(Symbols.photo_camera_rounded),
                    ),
                  ),
                  SizedBox.square(
                    dimension: 48,
                    child: IconButton.outlined(
                      onPressed: onDelete,
                      tooltip: 'Supprimer',
                      style: IconButton.styleFrom(
                        foregroundColor: Colors.red.shade700,
                      ),
                      icon: const Icon(Symbols.delete_rounded),
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 12),
              ...details.map(
                (entry) => ListTile(
                  contentPadding: EdgeInsets.zero,
                  dense: true,
                  title: Text(
                    entry.$1,
                    style: const TextStyle(
                      fontSize: 12,
                      fontWeight: FontWeight.w700,
                      color: AuditronColors.brand700,
                      letterSpacing: 0.3,
                    ),
                  ),
                  subtitle: Text(
                    entry.$2.toString(),
                    style: const TextStyle(
                      fontSize: 16,
                      fontWeight: FontWeight.w600,
                      color: AuditronColors.ink900,
                    ),
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _placeholder() => const SizedBox(
    width: 72,
    height: 72,
    child: ColoredBox(
      color: AuditronColors.brand50,
      child: Icon(Symbols.person_rounded, color: AuditronColors.brand700, size: 36),
    ),
  );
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
      icon: Symbols.how_to_reg_rounded,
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
