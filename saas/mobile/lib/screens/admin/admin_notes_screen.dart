import 'package:file_picker/file_picker.dart';
import 'package:material_symbols_icons/symbols.dart';
import 'package:auditron_x_app/widgets/auditron_loader.dart';
import 'package:flutter/material.dart';

import '../../services/admin_api_client.dart';
import '../../services/api_client.dart';
import '../../services/notes_api.dart';
import '../../services/offline/offline_cache.dart';
import '../../theme.dart';
import '../../widgets/admin/admin_chrome.dart';
import '../../widgets/admin/admin_field_spec.dart';
import '../../widgets/admin/admin_select_field.dart';
import '../../widgets/admin/entete_classe_imposee.dart';
import '../notes/saisie_notes_screen.dart';

/// Saisie des notes (§bulletins APC) côté direction — équivalent mobile de
/// `NotesPage.jsx` : l'avancement d'une classe au trimestre, puis la grille
/// d'un module (les deux évaluations du trimestre), et les relevés vierges
/// ou remplis.
class AdminNotesScreen extends StatefulWidget {
  const AdminNotesScreen({super.key, this.classeImposee, this.onRetour});

  /// Classe choisie en amont par l'aiguilleur (écran unifié) : le sélecteur de
  /// classe laisse place à un simple en-tête, le reste de l'écran est identique.
  final Map<String, dynamic>? classeImposee;

  /// Retour à la liste des classes de l'aiguilleur (rendu inline).
  final VoidCallback? onRetour;

  @override
  State<AdminNotesScreen> createState() => _AdminNotesScreenState();
}

class _AdminNotesScreenState extends State<AdminNotesScreen> {
  static final _classeField = AdminFieldSpec(
    key: 'classe_id',
    label: 'Classe',
    type: AdminFieldType.select,
    optionsEndpoint: '/classes',
    optionLabel: (c) => '${c['code']} · ${c['nom']}',
  );

  final _api = NotesApi.direction;
  dynamic _classeId;
  int _trimestre = 1;
  String _annee = '';
  List<String> _annees = const [];
  Future<Map<String, dynamic>>? _future;
  bool _busy = false;

  // Bouton « Actions » dans l'AppBar verte (visible quand une classe est choisie).
  ValueNotifier<List<Widget>>? _chromeSlot;
  List<Widget>? _published;

  NotesContexte get _contexte => NotesContexte(
    classeId: _classeId is int ? _classeId as int : int.parse('$_classeId'),
    trimestre: _trimestre,
    annee: _annee.isEmpty ? null : _annee,
  );

  @override
  void initState() {
    super.initState();
    _chargerAnnees();
    final imposee = widget.classeImposee;
    if (imposee != null) {
      _classeId = imposee['id'];
      _future = _charger();
    }
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    _chromeSlot = AdminChrome.of(context);
    if (_classeId != null) {
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (mounted) _publierActions();
      });
    }
  }

  @override
  void dispose() {
    _effacerChrome();
    super.dispose();
  }

  /// Bouton « Actions » (en-tête vert) : classeur, relevés — selon le contexte.
  void _publierActions() {
    final slot = _chromeSlot;
    if (slot == null) return;
    final actions = [_boutonActions()];
    _published = actions;
    slot.value = actions;
  }

  void _effacerChrome() {
    final slot = _chromeSlot;
    if (slot != null && identical(slot.value, _published)) {
      slot.value = const [];
    }
  }

  Widget _boutonActions() => PopupMenuButton<String>(
    tooltip: 'Actions',
    position: PopupMenuPosition.under,
    onSelected: _onAction,
    itemBuilder: (_) => [
      _menuItem('classeur', Symbols.table_view_rounded, 'Classeur de saisie'),
      _menuItem('reimport', Symbols.file_upload_rounded, 'Réimporter le classeur'),
      _menuItem('releve_vierge', Symbols.print_rounded, 'Relevés vierges'),
      _menuItem('releve_rempli', Symbols.download_rounded, 'Relevés remplis'),
    ],
    child: const Padding(
      padding: EdgeInsets.symmetric(horizontal: 12),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Text(
            'Actions',
            style: TextStyle(color: Colors.white, fontWeight: FontWeight.w600),
          ),
          Icon(Symbols.arrow_drop_down_rounded, color: Colors.white),
        ],
      ),
    ),
  );

  PopupMenuItem<String> _menuItem(String value, IconData icon, String label) =>
      PopupMenuItem<String>(
        value: value,
        child: Row(
          children: [
            Icon(icon, size: 20, color: AuditronColors.brand700),
            const SizedBox(width: 12),
            Text(label),
          ],
        ),
      );

  void _onAction(String value) {
    if (_busy) return;
    switch (value) {
      case 'classeur':
        _exporterClasseur();
      case 'reimport':
        _importerClasseur();
      case 'releve_vierge':
        _releve(vierge: true);
      case 'releve_rempli':
        _releve(vierge: false);
    }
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
      // Liste d'années indisponible : la saisie porte sur l'année en cours.
    }
  }

  Future<Map<String, dynamic>> _charger() async {
    final data = await _api.get('/notes/avancement', query: _contexte.query);
    return Map<String, dynamic>.from(data as Map);
  }

  void _recharger() {
    setState(() => _future = _classeId == null ? null : _charger());
  }

  Future<void> _releve({Map? module, required bool vierge}) async {
    setState(() => _busy = true);
    try {
      await _api.partagerReleve(
        contexte: _contexte,
        classeModuleId: module?['classe_module_id'] as int?,
        code: module?['code'] as String?,
        vierge: vierge,
      );
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(
          context,
        ).showSnackBar(SnackBar(content: Text('$e')));
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  /// Classeur de saisie : l'export part en partage, le réimport remplace les
  /// notes de toute la classe pour ce trimestre — d'où le compte rendu des
  /// lignes refusées, qui dit lesquelles n'ont pas été reprises.
  Future<void> _exporterClasseur() async {
    setState(() => _busy = true);
    try {
      await _api.partagerClasseur(_contexte);
    } on ApiException catch (e) {
      _signaler(e.message);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _importerClasseur() async {
    final result = await FilePicker.platform.pickFiles(
      type: FileType.custom,
      allowedExtensions: const ['xlsx', 'xls', 'csv'],
      withData: true,
    );
    final picked = result?.files.single;
    if (picked?.bytes == null) return;

    setState(() => _busy = true);
    try {
      final response = await AdminApiClient.instance.sendMultipart(
        '/notes/classeur/import',
        fileField: 'file',
        fileBytes: picked!.bytes!,
        filename: picked.name,
        fields: {
          'classe_id': '$_classeId',
          'trimestre': '$_trimestre',
          if (_annee.isNotEmpty) 'annee': _annee,
        },
      );
      final lues = response is Map ? response['lues'] : null;
      final erreurs = response is Map && response['erreurs'] is List
          ? (response['erreurs'] as List)
          : const [];
      final premiere = erreurs.isEmpty
          ? null
          : (erreurs.first is Map ? erreurs.first['erreur'] : erreurs.first);
      _signaler(
        '$lues note(s) importée(s)'
        '${erreurs.isEmpty ? '.' : ', ${erreurs.length} ligne(s) refusée(s) : $premiere'}',
        succes: erreurs.isEmpty,
      );
      _recharger();
    } on ApiException catch (e) {
      _signaler(e.message);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  void _signaler(String message, {bool succes = false}) {
    if (!mounted) return;
    ScaffoldMessenger.of(context)
      ..hideCurrentSnackBar()
      ..showSnackBar(
        SnackBar(
          content: Text(message),
          backgroundColor: succes ? AuditronColors.brand700 : null,
        ),
      );
  }

  Future<void> _ouvrir(Map module, Map? classe) async {
    await Navigator.of(context).push(
      MaterialPageRoute(
        builder: (_) => SaisieNotesScreen(
          api: _api,
          contexte: _contexte,
          classeModuleId: module['classe_module_id'] as int,
          code: '${module['code'] ?? ''}',
          intitule: '${module['intitule'] ?? ''}',
          classeLibelle: classe?['code'] as String?,
        ),
      ),
    );
    _recharger();
  }

  @override
  Widget build(BuildContext context) {
    return ListView(
      padding: const EdgeInsets.all(16),
      children: [
        // Pas de titre d'écran ici : l'en-tête vert porte déjà « Saisie des
        // notes », et les actions (classeur, relevés) y vivent aussi.
        if (widget.classeImposee != null)
          EnteteClasseImposee(classe: widget.classeImposee!, onRetour: widget.onRetour)
        else
          AdminSelectField(
            field: _classeField,
            value: _classeId,
            onChanged: (value) {
              _classeId = value;
              _recharger();
              if (value == null) {
                _effacerChrome();
              } else {
                _publierActions();
              }
            },
          ),
        const SizedBox(height: 12),
        SegmentedButton<int>(
          segments: const [
            ButtonSegment(value: 1, label: Text('Trim. 1')),
            ButtonSegment(value: 2, label: Text('Trim. 2')),
            ButtonSegment(value: 3, label: Text('Trim. 3')),
          ],
          selected: {_trimestre},
          showSelectedIcon: false,
          onSelectionChanged: (s) {
            _trimestre = s.first;
            _recharger();
          },
        ),
        const SizedBox(height: 12),
        AdminSearchableSelect(
          label: 'Année',
          value: _annee,
          options: [
            const AdminFieldOption('', 'En cours'),
            for (final a in _annees) AdminFieldOption(a, a),
          ],
          onChanged: (v) {
            _annee = v == null ? '' : '$v';
            _recharger();
          },
        ),
        const SizedBox(height: 12),
        if (_future == null)
          const Card(
            child: Padding(
              padding: EdgeInsets.all(20),
              child: Text('Choisissez une classe pour commencer.'),
            ),
          )
        else
          FutureBuilder<Map<String, dynamic>>(
            future: _future,
            builder: (context, snapshot) {
              if (snapshot.connectionState != ConnectionState.done) {
                return const Padding(
                  padding: EdgeInsets.all(24),
                  child: Center(child: AuditronLoaderLogo(height: 64)),
                );
              }
              if (snapshot.hasError) {
                return Card(
                  child: ListTile(
                    title: Text(
                      snapshot.error is ApiException
                          ? (snapshot.error as ApiException).message
                          : 'Chargement impossible.',
                    ),
                    trailing: IconButton(
                      icon: const Icon(Symbols.refresh_rounded),
                      onPressed: _recharger,
                    ),
                  ),
                );
              }
              final data = snapshot.data!;
              final modules = (data['modules'] as List).cast<Map>();
              return Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Text(
                    'Effectif ${data['effectif']} · ${data['modules_complets']} / ${modules.length} module(s) complet(s)'
                    '${data['prete'] == true ? ' · prête pour le conseil' : ''}',
                    style: const TextStyle(color: AuditronColors.ink700),
                  ),
                  const SizedBox(height: 8),
                  if (modules.isEmpty)
                    const Card(
                      child: Padding(
                        padding: EdgeInsets.all(20),
                        child: Text(
                          'Aucun module programmé à ce trimestre dans la maquette de la classe.',
                        ),
                      ),
                    ),
                  for (final module in modules)
                    Card(
                      margin: const EdgeInsets.only(bottom: 8),
                      child: ListTile(
                        onTap: () => _ouvrir(module, data['classe'] as Map?),
                        title: Text(
                          '${module['code']} · ${module['intitule']}',
                        ),
                        subtitle: Text(
                          '${module['enseignant'] ?? 'Non attribué'} · '
                          '${module['saisies']} / ${module['attendus']} note(s)',
                          style: TextStyle(
                            color: module['complet'] == true
                                ? AuditronColors.brand700
                                : AuditronColors.orange700,
                          ),
                        ),
                        trailing: PopupMenuButton<String>(
                          enabled: !_busy,
                          onSelected: (v) => switch (v) {
                            'saisir' => _ouvrir(module, data['classe'] as Map?),
                            'vierge' => _releve(module: module, vierge: true),
                            _ => _releve(module: module, vierge: false),
                          },
                          itemBuilder: (_) => const [
                            PopupMenuItem(
                              value: 'saisir',
                              child: Text('Saisir les notes'),
                            ),
                            PopupMenuItem(
                              value: 'vierge',
                              child: Text('Relevé vierge (PDF)'),
                            ),
                            PopupMenuItem(
                              value: 'rempli',
                              child: Text('Relevé rempli (PDF)'),
                            ),
                          ],
                        ),
                      ),
                    ),
                ],
              );
            },
          ),
      ],
    );
  }
}
