import 'dart:async';
import 'package:material_symbols_icons/symbols.dart';
import 'package:auditron_x_app/widgets/auditron_loader.dart';

import 'package:flutter/material.dart';
import 'package:intl/intl.dart';

import '../../services/admin_api_client.dart';
import '../../services/api_client.dart';
import '../../services/offline/offline_cache.dart';
import '../../services/offline/pending_action.dart';
import '../../services/offline/pending_actions_queue.dart';
import '../../services/offline/sync_engine.dart';
import '../../theme.dart';
import 'admin_chrome.dart';
import 'admin_field_spec.dart';
import 'admin_select_field.dart';

/// Écran CRUD générique (liste + création + édition + suppression),
/// équivalent Flutter de `ResourceTable.jsx` côté web : piloté par une liste
/// de [AdminFieldSpec] plutôt que réécrit à la main pour chaque entité
/// simple (Accréditations, Classes, Disciplines, Fériés, Signalements...).
class AdminCrudScreen extends StatefulWidget {
  final String title;
  final String resourcePath;

  /// Chemin de lecture, quand la liste ne se lit pas sur [resourcePath] tel
  /// quel (ex. `/periodes-cours?type=pause` : les écritures restent sur
  /// `/periodes-cours`, qui seul accepte un identifiant). Défaut :
  /// [resourcePath].
  final String? listPath;

  /// Valeurs ajoutées au corps de chaque création/modification, en plus des
  /// champs du formulaire (ex. `est_pause: true` pour l'onglet des pauses).
  final Map<String, dynamic> extraBody;
  final String cacheKey;
  final List<AdminFieldSpec> fields;
  final String Function(Map<String, dynamic> item) itemTitle;
  final String? Function(Map<String, dynamic> item)? itemSubtitle;
  final IconData icon;
  final String idKey;

  /// Boutons additionnels affichés dans l'en-tête, à côté de "Nouveau"
  /// (ex : import/export XLSX).
  final List<Widget> Function(BuildContext context, VoidCallback refresh)?
  headerActions;

  /// Actions additionnelles par ligne, insérées avant "Éditer"/"Suppr."
  /// (ex : gestion de la photo pour Personnel).
  final List<Widget> Function(BuildContext context, Map<String, dynamic> item)?
  extraRowActions;

  /// Remplace l'icône fixe par un widget par élément (ex : miniature photo).
  final Widget Function(BuildContext context, Map<String, dynamic> item)?
  leadingBuilder;
  final Future<void> Function(BuildContext context, Map<String, dynamic> item)?
  onItemTap;
  final Widget Function(
    BuildContext context,
    List<dynamic> items,
    Future<void> Function(Map<String, dynamic> item) onEdit,
    Future<void> Function(Map<String, dynamic> item) onDelete,
  )?
  customListBuilder;

  /// Désactive la création/édition/suppression (utilisé pour des vues
  /// lecture seule qui n'ont pas besoin d'un écran dédié).
  final bool readOnly;

  /// Champs de l'élément (clés de la Map JSON) où chercher le texte tapé
  /// dans la barre de recherche, en plus de [itemTitle]/[itemSubtitle] —
  /// filtrage client, sur les éléments déjà chargés. `null` (défaut) :
  /// pas de barre de recherche affichée.
  final List<String>? searchFields;
  final String searchHint;
  final Duration? refreshInterval;

  /// Ouvre les filtres de l'écran (feuille), via un bouton « filtres » placé
  /// dans l'AppBar verte. `null` : pas de bouton filtres.
  final VoidCallback? onOpenFilters;

  /// Publie les boutons (filtres, import/export, « + ») dans l'AppBar verte.
  /// À mettre à `false` quand plusieurs AdminCrudScreen coexistent (onglets) et
  /// qu'un parent gère lui-même le chrome selon l'onglet actif.
  final bool publishChrome;

  const AdminCrudScreen({
    super.key,
    required this.title,
    required this.resourcePath,
    this.listPath,
    this.extraBody = const {},
    required this.cacheKey,
    required this.fields,
    required this.itemTitle,
    this.itemSubtitle,
    this.icon = Symbols.list_alt_rounded,
    this.idKey = 'id',
    this.headerActions,
    this.extraRowActions,
    this.leadingBuilder,
    this.onItemTap,
    this.customListBuilder,
    this.readOnly = false,
    this.searchFields,
    this.searchHint = 'Rechercher…',
    this.refreshInterval,
    this.onOpenFilters,
    this.publishChrome = true,
  });

  @override
  State<AdminCrudScreen> createState() => AdminCrudScreenState();
}

class AdminCrudScreenState extends State<AdminCrudScreen> {
  late Future<List<dynamic>> _future;
  final _searchController = TextEditingController();
  String _query = '';
  Timer? _refreshTimer;
  bool _refreshing = false;

  // Emplacement des boutons d'AppBar (coquille admin) et la liste qu'on y a
  // publiée — pour ne retirer que la nôtre à la fermeture.
  ValueNotifier<List<Widget>>? _chromeSlot;
  List<Widget>? _published;

  @override
  void initState() {
    super.initState();
    _future = _load();
    if (widget.refreshInterval != null) {
      _refreshTimer = Timer.periodic(widget.refreshInterval!, (_) {
        refresh();
      });
    }
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    // Publié ici (et pas dans build) : une seule fois par montage, en dehors
    // de la phase de build — publier déclenche un setState de la coquille.
    _publishChrome();
  }

  @override
  void didUpdateWidget(AdminCrudScreen oldWidget) {
    super.didUpdateWidget(oldWidget);
    // La liste est chargée au montage : sans clé changeante, il faut recharger
    // quand la source change (ex. un filtre passe une nouvelle `listPath`).
    if (widget.listPath != oldWidget.listPath ||
        widget.resourcePath != oldWidget.resourcePath ||
        widget.cacheKey != oldWidget.cacheKey) {
      refresh();
    }
  }

  /// Ouvre le formulaire de création — exposé pour qu'un parent à onglets
  /// (ex. Élèves) puisse déclencher « + » depuis l'AppBar verte.
  Future<void> createItem() => _openForm();

  /// Boutons à placer dans l'AppBar verte : filtres, import/export, « + ».
  List<Widget> buildChromeActions() => [
    if (widget.onOpenFilters != null)
      IconButton(
        tooltip: 'Filtres',
        icon: const Icon(Symbols.filter_list_rounded),
        onPressed: widget.onOpenFilters,
      ),
    if (widget.headerActions != null)
      ...widget.headerActions!(context, () => refresh()),
    if (!widget.readOnly)
      IconButton.filled(
        onPressed: () => _openForm(),
        icon: const Icon(Symbols.add_rounded),
        tooltip: 'Nouveau',
        style: IconButton.styleFrom(
          backgroundColor: AuditronColors.orange700,
          foregroundColor: Colors.white,
        ),
      ),
  ];

  void _publishChrome() {
    if (!widget.publishChrome) return;
    final slot = AdminChrome.of(context);
    if (slot == null) return;
    _chromeSlot = slot;
    final actions = buildChromeActions();
    _published = actions;
    // Après le frame courant : on ne notifie pas un ValueNotifier pendant que
    // la coquille est en train de se construire.
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) slot.value = actions;
    });
  }

  void _clearChrome() {
    final slot = _chromeSlot;
    final mine = _published;
    if (slot == null || !identical(slot.value, mine)) return;
    // Déféré après le frame : appelé depuis dispose(), on ne notifie pas le
    // ValueNotifier pendant que l'arbre est verrouillé (sinon « setState called
    // when widget tree was locked »). On ne retire que notre propre lot, et
    // seulement s'il est toujours en place (un autre écran a pu publier depuis).
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (identical(slot.value, mine)) slot.value = const [];
    });
  }

  @override
  void dispose() {
    _searchController.dispose();
    _refreshTimer?.cancel();
    _clearChrome();
    super.dispose();
  }

  /// Filtrage client sur les éléments déjà chargés (§widget.searchFields) :
  /// pas d'appel réseau à chaque frappe, la liste est déjà en mémoire (et en
  /// cache offline) comme le reste de cet écran.
  List<dynamic> _filtered(List<dynamic> items) {
    final query = _query.trim().toLowerCase();
    if (widget.searchFields == null || query.isEmpty) return items;
    return items.where((raw) {
      final item = raw as Map<String, dynamic>;
      if (widget.itemTitle(item).toLowerCase().contains(query)) return true;
      final subtitle = widget.itemSubtitle?.call(item);
      if (subtitle != null && subtitle.toLowerCase().contains(query))
        return true;
      return widget.searchFields!.any(
        (f) => (item[f]?.toString() ?? '').toLowerCase().contains(query),
      );
    }).toList();
  }

  Future<List<dynamic>> _load() async {
    final data = await OfflineCache.instance.readThrough(
      widget.cacheKey,
      () => AdminApiClient.instance.getAllPages(
        widget.listPath ?? widget.resourcePath,
      ),
    );
    if (data is Map && data['data'] is List)
      return data['data'] as List<dynamic>;
    if (data is List) return data;
    return const [];
  }

  Future<void> refresh() async {
    if (_refreshing || !mounted) return;
    _refreshing = true;
    try {
      setState(() => _future = _load());
      await _future;
    } finally {
      _refreshing = false;
    }
  }

  Future<void> editItem(Map<String, dynamic> item) => _openForm(item: item);

  Future<void> deleteItem(Map<String, dynamic> item) => _delete(item);

  Future<void> _openForm({Map<String, dynamic>? item}) async {
    final saved = await showModalBottomSheet<Map<String, dynamic>>(
      context: context,
      isScrollControlled: true,
      builder: (_) => _AdminCrudForm(fields: widget.fields, initial: item),
    );
    if (saved == null) return;

    if (widget.extraBody.isNotEmpty) saved.addAll(widget.extraBody);

    final isEdit = item != null;
    final items = List<dynamic>.from(await _future);

    try {
      if (isEdit) {
        final updated = await AdminApiClient.instance.put(
          '${widget.resourcePath}/${item[widget.idKey]}',
          saved,
        );
        final merged = updated is Map<String, dynamic>
            ? updated
            : {...item, ...saved};
        final index = items.indexWhere(
          (e) => e[widget.idKey] == item[widget.idKey],
        );
        if (index != -1) items[index] = merged;
      } else {
        final created = await AdminApiClient.instance.post(
          widget.resourcePath,
          saved,
        );
        items.insert(0, created is Map<String, dynamic> ? created : saved);
      }
      await OfflineCache.instance.overwrite(widget.cacheKey, {'data': items});
      if (mounted) setState(() => _future = Future.value(items));
      if (mounted)
        _showSuccess(isEdit ? 'Modification réussie.' : 'Création réussie.');
    } on ApiException catch (e) {
      if (e.statusCode == 0) {
        // Hors-ligne (§offline-sync) : mise à jour optimiste + rejeu différé.
        if (isEdit) {
          final index = items.indexWhere(
            (el) => el[widget.idKey] == item[widget.idKey],
          );
          if (index != -1) items[index] = {...item, ...saved};
        } else {
          items.insert(0, {
            ...saved,
            widget.idKey: 'tmp-${DateTime.now().millisecondsSinceEpoch}',
          });
        }
        await OfflineCache.instance.overwrite(widget.cacheKey, {'data': items});
        if (mounted) setState(() => _future = Future.value(items));
        if (mounted)
          _showSuccess(
            '${isEdit ? 'Modification' : 'Création'} enregistrée hors ligne.',
          );
        await PendingActionsQueue.instance.enqueue(
          authMode: AuthMode.admin,
          method: isEdit ? 'PUT' : 'POST',
          path: isEdit
              ? '${widget.resourcePath}/${item[widget.idKey]}'
              : widget.resourcePath,
          body: saved,
          label:
              '${isEdit ? 'Modifier' : 'Créer'} ${widget.title.toLowerCase()}',
        );
        await SyncEngine.instance.notifyEnqueued();
        return;
      }
      if (mounted) _showError(e);
    }
  }

  Future<void> _delete(Map<String, dynamic> item) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (_) => AlertDialog(
        title: const Text('Confirmer la suppression ?'),
        content: Text(widget.itemTitle(item)),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context, false),
            child: const Text('Annuler'),
          ),
          TextButton(
            onPressed: () => Navigator.pop(context, true),
            child: const Text('Supprimer'),
          ),
        ],
      ),
    );
    if (confirmed != true) return;

    final previousItems = List<dynamic>.from(await _future);
    final items = List<dynamic>.from(previousItems)
      ..removeWhere((e) => e[widget.idKey] == item[widget.idKey]);
    await OfflineCache.instance.overwrite(widget.cacheKey, {'data': items});
    if (mounted) setState(() => _future = Future.value(items));

    try {
      await AdminApiClient.instance.delete(
        '${widget.resourcePath}/${item[widget.idKey]}',
      );
      if (mounted) _showSuccess('Suppression réussie.');
    } on ApiException catch (e) {
      if (e.statusCode != 0) {
        // Échec réel côté serveur (ex. 403/422/500) : on annule la
        // suppression optimiste pour ne pas laisser l'élément disparaître
        // silencieusement de la liste/cache alors qu'il existe toujours.
        await OfflineCache.instance.overwrite(widget.cacheKey, {
          'data': previousItems,
        });
        if (mounted) setState(() => _future = Future.value(previousItems));
        if (mounted) _showError(e);
        return;
      }
      await PendingActionsQueue.instance.enqueue(
        authMode: AuthMode.admin,
        method: 'DELETE',
        path: '${widget.resourcePath}/${item[widget.idKey]}',
        body: const {},
        label: 'Supprimer ${widget.itemTitle(item)}',
      );
      await SyncEngine.instance.notifyEnqueued();
      if (mounted) _showSuccess('Suppression enregistrée hors ligne.');
    }
  }

  void _showError(ApiException e) {
    String message = e.message;
    if (e.errors is Map && (e.errors as Map).isNotEmpty) {
      final firstFieldErrors = (e.errors as Map).values.first;
      if (firstFieldErrors is List && firstFieldErrors.isNotEmpty) {
        message = firstFieldErrors.first.toString();
      }
    }
    ScaffoldMessenger.of(
      context,
    ).showSnackBar(SnackBar(content: Text(message)));
  }

  void _showSuccess(String message) {
    ScaffoldMessenger.of(context)
      ..hideCurrentSnackBar()
      ..showSnackBar(
        SnackBar(
          content: Text(message),
          backgroundColor: AuditronColors.brand700,
        ),
      );
  }

  @override
  Widget build(BuildContext context) {
    return Column(
      children: [
        // Seule la recherche reste dans le corps : titre, filtres, import/export
        // et « + » sont remontés dans l'en-tête vert (voir buildChromeActions /
        // AdminChrome), pour laisser le maximum de hauteur à la liste.
        if (widget.searchFields != null)
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 12, 16, 8),
            child: TextField(
              controller: _searchController,
              onChanged: (v) => setState(() => _query = v),
              decoration: InputDecoration(
                hintText: widget.searchHint,
                isDense: true,
                prefixIcon: const Icon(Symbols.search_rounded, size: 20),
                suffixIcon: _query.isEmpty
                    ? null
                    : IconButton(
                        icon: const Icon(Symbols.clear_rounded, size: 18),
                        onPressed: () {
                          _searchController.clear();
                          setState(() => _query = '');
                        },
                      ),
                contentPadding: const EdgeInsets.symmetric(vertical: 10),
                border: OutlineInputBorder(
                  borderRadius: BorderRadius.circular(10),
                ),
              ),
            ),
          ),
        Expanded(
          child: RefreshIndicator(
            onRefresh: refresh,
            child: FutureBuilder<List<dynamic>>(
              future: _future,
              builder: (context, snapshot) {
                if (snapshot.connectionState != ConnectionState.done) {
                  return const Center(child: AuditronLoaderLogo(height: 64));
                }
                if (snapshot.hasError) {
                  return ListView(
                    children: [
                      Padding(
                        padding: const EdgeInsets.all(24),
                        child: Text('Erreur : ${snapshot.error}'),
                      ),
                    ],
                  );
                }

                final items = _filtered(snapshot.data ?? []);
                if (items.isEmpty) {
                  final message = _query.trim().isEmpty
                      ? 'Aucun élément.'
                      : 'Aucun résultat pour « ${_query.trim()} ».';
                  return ListView(
                    children: [
                      Padding(
                        padding: const EdgeInsets.all(24),
                        child: Text(message),
                      ),
                    ],
                  );
                }

                if (widget.customListBuilder != null) {
                  return widget.customListBuilder!(
                    context,
                    items,
                    (item) => _openForm(item: item),
                    _delete,
                  );
                }

                return ListView.separated(
                  padding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
                  itemCount: items.length,
                  separatorBuilder: (_, _) => const SizedBox(height: 8),
                  itemBuilder: (context, i) {
                    final item = items[i] as Map<String, dynamic>;
                    return Card(
                      child: ListTile(
                        onTap: widget.onItemTap == null
                            ? null
                            : () => widget.onItemTap!(context, item),
                        leading:
                            widget.leadingBuilder?.call(context, item) ??
                            Icon(widget.icon, color: AuditronColors.brand700),
                        title: Text(
                          widget.itemTitle(item),
                          overflow: TextOverflow.ellipsis,
                        ),
                        subtitle: widget.itemSubtitle != null
                            ? Text(
                                widget.itemSubtitle!(item) ?? '',
                                overflow: TextOverflow.ellipsis,
                              )
                            : null,
                        trailing: widget.readOnly
                            ? null
                            : Row(
                                mainAxisSize: MainAxisSize.min,
                                children: [
                                  if (widget.extraRowActions != null)
                                    ...widget.extraRowActions!(context, item),
                                  IconButton(
                                    icon: const Icon(Symbols.edit_rounded, size: 20),
                                    onPressed: () => _openForm(item: item),
                                  ),
                                  IconButton(
                                    icon: const Icon(
                                      Symbols.delete_rounded,
                                      size: 20,
                                    ),
                                    onPressed: () => _delete(item),
                                  ),
                                ],
                              ),
                      ),
                    );
                  },
                );
              },
            ),
          ),
        ),
      ],
    );
  }
}

class _AdminCrudForm extends StatefulWidget {
  final List<AdminFieldSpec> fields;
  final Map<String, dynamic>? initial;

  const _AdminCrudForm({required this.fields, this.initial});

  @override
  State<_AdminCrudForm> createState() => _AdminCrudFormState();
}

class _AdminCrudFormState extends State<_AdminCrudForm> {
  final _formKey = GlobalKey<FormState>();
  final Map<String, dynamic> _values = {};
  final Map<String, TextEditingController> _controllers = {};
  final Map<String, bool> _obscure = {};

  /// Champs à recalculer quand la clé change — construit à partir de
  /// [AdminFieldSpec.recomputeFrom] de tous les champs, pour que la source
  /// puisse être aussi bien un champ texte (contrôleur) qu'un `select` (ex.
  /// l'heure de début d'un créneau, limitée aux périodes configurées).
  final Map<String, List<AdminFieldSpec>> _dependents = {};

  @override
  void initState() {
    super.initState();
    for (final f in widget.fields) {
      final initialValue = widget.initial != null
          ? (f.valueFrom != null ? f.valueFrom!(widget.initial!) : widget.initial?[f.key])
          : f.defaultValue;
      _values[f.key] = f.type == AdminFieldType.checkbox
          ? (initialValue == true)
          : initialValue;
      if (f.type != AdminFieldType.select &&
          f.type != AdminFieldType.checkbox &&
          f.type != AdminFieldType.custom) {
        // Une colonne SQL `time` revient en « 08:10:00 » alors que l'API
        // n'accepte que « 08:10 » : sans cette coupe, rouvrir une fiche pour
        // la modifier la renvoyait en 422 sans y avoir touché.
        final texte = initialValue?.toString() ?? '';
        _controllers[f.key] = TextEditingController(
          text: f.type == AdminFieldType.time && texte.length >= 5
              ? texte.substring(0, 5)
              : texte,
        );
      }
      if (f.type == AdminFieldType.password) _obscure[f.key] = true;
    }

    for (final f in widget.fields) {
      for (final cle in f.recomputeFrom ?? const <String>[]) {
        _dependents.putIfAbsent(cle, () => []).add(f);
      }
    }

    // Deuxième passe : les champs calculés (ex. l'heure de fin, déduite du
    // début et d'un nombre de périodes) ont besoin que TOUS les contrôleurs
    // existent déjà, y compris ceux des champs déclarés après eux.
    for (final f in widget.fields) {
      if (f.compute != null) _recompute(f);
    }
    for (final cle in _dependents.keys) {
      _controllers[cle]?.addListener(() => _onFieldChanged(cle));
    }
  }

  /// Un champ source a changé — contrôleur texte ou `select` (voir
  /// [_buildField]) : recalcule tout champ qui le déclare dans
  /// [AdminFieldSpec.recomputeFrom].
  void _onFieldChanged(String key) {
    for (final f in _dependents[key] ?? const <AdminFieldSpec>[]) {
      _recompute(f);
    }
  }

  /// Valeurs texte courantes de tous les champs, contrôleur ou `select`
  /// confondus — c'est sur cette vue unifiée que [AdminFieldSpec.compute] lit
  /// ses entrées.
  Map<String, String> _texteValeurs() => {
    for (final entry in _controllers.entries) entry.key: entry.value.text,
    for (final f in widget.fields)
      if (f.type == AdminFieldType.select) f.key: _values[f.key]?.toString() ?? '',
  };

  /// Relit les valeurs texte courantes des autres champs et met à jour le
  /// contrôleur de [f] — voir [AdminFieldSpec.compute].
  void _recompute(AdminFieldSpec f) {
    final calcule = f.compute!(_texteValeurs());
    if (_controllers[f.key]!.text != calcule) {
      _controllers[f.key]!.text = calcule;
    }
  }

  @override
  void dispose() {
    for (final c in _controllers.values) {
      c.dispose();
    }
    super.dispose();
  }

  Map<String, dynamic> _buildBody() {
    final body = <String, dynamic>{};
    for (final f in widget.fields) {
      switch (f.type) {
        case AdminFieldType.select:
        case AdminFieldType.checkbox:
        case AdminFieldType.custom:
          if (_values[f.key] != null) {
            if (f.expandValue != null) {
              body.addAll(f.expandValue!(_values[f.key]));
            } else {
              body[f.key] = _values[f.key];
            }
          }
          break;
        case AdminFieldType.number:
          final text = _controllers[f.key]!.text.trim();
          body[f.key] = text.isEmpty ? null : num.tryParse(text);
          break;
        case AdminFieldType.password:
          final text = _controllers[f.key]!.text;
          if (text.isNotEmpty) body[f.key] = text;
          break;
        case AdminFieldType.date:
        case AdminFieldType.time:
        case AdminFieldType.text:
          final text = _controllers[f.key]!.text.trim();
          body[f.key] = text.isEmpty ? null : text;
          break;
      }
    }
    return body;
  }

  /// Sélecteur d'heure rendant toujours « HH:MM » — le format attendu par
  /// l'API (`date_format:H:i`), et non le « 8:05 AM » d'une locale anglaise.
  Future<void> _pickTime(AdminFieldSpec f) async {
    final texte = _controllers[f.key]!.text;
    final parts = texte.split(':');
    final courant = parts.length >= 2
        ? TimeOfDay(
            hour: int.tryParse(parts[0]) ?? 8,
            minute: int.tryParse(parts[1]) ?? 0,
          )
        : const TimeOfDay(hour: 8, minute: 0);

    final picked = await showTimePicker(context: context, initialTime: courant);

    if (picked != null) {
      setState(() {
        _controllers[f.key]!.text =
            '${picked.hour.toString().padLeft(2, '0')}:'
            '${picked.minute.toString().padLeft(2, '0')}';
      });
    }
  }

  Future<void> _pickDate(AdminFieldSpec f) async {
    final now = DateTime.now();
    final current = DateTime.tryParse(_controllers[f.key]!.text);
    final picked = await showDatePicker(
      context: context,
      initialDate: current ?? now,
      firstDate: DateTime(now.year - 5),
      lastDate: DateTime(now.year + 5),
    );
    if (picked != null) {
      setState(
        () =>
            _controllers[f.key]!.text = DateFormat('yyyy-MM-dd').format(picked),
      );
    }
  }

  @override
  Widget build(BuildContext context) {
    final isEdit = widget.initial != null;
    return Padding(
      padding: EdgeInsets.only(
        left: 16,
        right: 16,
        top: 16,
        bottom: MediaQuery.of(context).viewInsets.bottom + 16,
      ),
      child: SingleChildScrollView(
        child: Form(
          key: _formKey,
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                isEdit ? 'Modifier' : 'Nouveau',
                style: Theme.of(context).textTheme.titleLarge,
              ),
              const SizedBox(height: 16),
              for (final f in widget.fields) ...[
                _buildField(f),
                const SizedBox(height: 12),
              ],
              const SizedBox(height: 8),
              SizedBox(
                width: double.infinity,
                child: FilledButton(
                  onPressed: () {
                    if (_formKey.currentState!.validate()) {
                      Navigator.pop(context, _buildBody());
                    }
                  },
                  child: const Text('Enregistrer'),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _buildField(AdminFieldSpec f) {
    switch (f.type) {
      case AdminFieldType.custom:
        return f.customBuilder!(
          context,
          _values[f.key],
          (v) {
            setState(() => _values[f.key] = v);
            _onFieldChanged(f.key);
          },
          _texteValeurs,
        );
      case AdminFieldType.select:
        return AdminSelectField(
          field: f,
          value: _values[f.key],
          onChanged: (v) {
            setState(() => _values[f.key] = v);
            _onFieldChanged(f.key);
          },
        );
      case AdminFieldType.checkbox:
        return CheckboxListTile(
          contentPadding: EdgeInsets.zero,
          controlAffinity: ListTileControlAffinity.leading,
          title: Text(f.label),
          value: _values[f.key] == true,
          onChanged: (v) => setState(() => _values[f.key] = v ?? false),
        );
      case AdminFieldType.date:
        return TextFormField(
          controller: _controllers[f.key],
          readOnly: true,
          onTap: () => _pickDate(f),
          decoration: InputDecoration(
            labelText: f.label + (f.required ? ' *' : ''),
            suffixIcon: const Icon(Symbols.calendar_today_rounded, size: 18),
          ),
          validator: f.required
              ? (v) => (v == null || v.isEmpty) ? 'Champ requis' : null
              : null,
        );
      case AdminFieldType.time:
        final calcule = f.compute != null;
        return TextFormField(
          controller: _controllers[f.key],
          readOnly: true,
          enabled: !calcule,
          onTap: calcule ? null : () => _pickTime(f),
          decoration: InputDecoration(
            labelText: f.label + (f.required ? ' *' : ''),
            helperText: f.helperText ?? (calcule ? 'Calculée automatiquement' : null),
            suffixIcon: Icon(calcule ? Symbols.calculate_rounded : Symbols.schedule_rounded, size: 18),
          ),
          validator: f.required
              ? (v) => (v == null || v.isEmpty) ? 'Champ requis' : null
              : null,
        );
      case AdminFieldType.password:
        return TextFormField(
          controller: _controllers[f.key],
          obscureText: _obscure[f.key] ?? true,
          decoration: InputDecoration(
            labelText: f.label,
            helperText: f.helperText,
            suffixIcon: IconButton(
              icon: Icon(
                (_obscure[f.key] ?? true)
                    ? Symbols.visibility_off_rounded
                    : Symbols.visibility_rounded,
                size: 18,
              ),
              onPressed: () =>
                  setState(() => _obscure[f.key] = !(_obscure[f.key] ?? true)),
            ),
          ),
        );
      case AdminFieldType.number:
        return TextFormField(
          controller: _controllers[f.key],
          keyboardType: TextInputType.number,
          decoration: InputDecoration(
            labelText: f.label + (f.required ? ' *' : ''),
          ),
          validator: f.required
              ? (v) => (v == null || v.isEmpty) ? 'Champ requis' : null
              : null,
        );
      case AdminFieldType.text:
        return TextFormField(
          controller: _controllers[f.key],
          decoration: InputDecoration(
            labelText: f.label + (f.required ? ' *' : ''),
            helperText: f.helperText,
          ),
          validator: f.required
              ? (v) => (v == null || v.isEmpty) ? 'Champ requis' : null
              : null,
        );
    }
  }
}
