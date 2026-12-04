import 'package:flutter/material.dart';

import '../../services/admin_api_client.dart';
import '../../services/offline/offline_cache.dart';
import '../../theme.dart';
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
class AdminElevesScreen extends StatelessWidget {
  const AdminElevesScreen({super.key});

  @override
  Widget build(BuildContext context) {
    return DefaultTabController(
      length: 2,
      child: Column(
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 16, 16, 0),
            child: Text(
              'Élèves',
              style: Theme.of(context).textTheme.titleLarge,
            ),
          ),
          TabBar(
            labelColor: AuditronColors.brand700,
            unselectedLabelColor: AuditronColors.ink500,
            indicatorColor: AuditronColors.brand700,
            tabs: const [
              Tab(text: 'Fiches élèves'),
              Tab(text: 'Inscriptions'),
            ],
          ),
          const Expanded(
            child: TabBarView(children: [_FichesTab(), _InscriptionsTab()]),
          ),
        ],
      ),
    );
  }
}

/// Fiches élèves, filtrables par classe et par année : l'effectif affiché est
/// celui des inscriptions actives, pas la valeur saisie sur la fiche de
/// classe — c'est lui qu'imprimera le bulletin.
class _FichesTab extends StatefulWidget {
  const _FichesTab();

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
  int? _effectif;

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

  Future<void> _chargerEffectif() async {
    if (_classeId == null) {
      setState(() => _effectif = null);
      return;
    }
    try {
      final data = await AdminApiClient.instance.get(
        '/classes/$_classeId/eleves',
        query: {if (_annee.isNotEmpty) 'annee': _annee},
      );
      if (mounted) {
        setState(
          () => _effectif = data is Map
              ? (data['effectif'] as num?)?.toInt()
              : null,
        );
      }
    } catch (_) {
      if (mounted) setState(() => _effectif = null);
    }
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

    return Column(
      children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 12, 16, 0),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              AdminSelectField(
                field: _classeField,
                value: _classeId,
                onChanged: (v) {
                  setState(() => _classeId = v);
                  _chargerEffectif();
                },
              ),
              const SizedBox(height: 8),
              Row(
                children: [
                  Expanded(
                    child: AdminSearchableSelect(
                      label: 'Année scolaire',
                      value: _annee,
                      options: [
                        const AdminFieldOption('', 'En cours'),
                        for (final a in _annees) AdminFieldOption(a, a),
                      ],
                      onChanged: (v) {
                        setState(() => _annee = v == null ? '' : '$v');
                        _chargerEffectif();
                      },
                    ),
                  ),
                  if (_classeId != null || _annee.isNotEmpty)
                    IconButton(
                      tooltip: 'Retirer les filtres',
                      icon: const Icon(Icons.filter_alt_off_outlined),
                      onPressed: () {
                        setState(() {
                          _classeId = null;
                          _annee = '';
                          _effectif = null;
                        });
                      },
                    ),
                ],
              ),
              if (_effectif != null)
                Padding(
                  padding: const EdgeInsets.only(top: 6),
                  child: Text(
                    'Effectif inscrit : $_effectif',
                    style: const TextStyle(color: AuditronColors.ink500),
                  ),
                ),
            ],
          ),
        ),
        Expanded(
          child: AdminCrudScreen(
            key: ValueKey(_resource),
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
            headerActions: (context, refresh) => [
              SpreadsheetActionsBar(entity: 'eleves', onImported: refresh),
            ],
            fields: [
              const AdminFieldSpec(
                key: 'matricule',
                label: 'Matricule interne',
                required: true,
              ),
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
                item['matricule_national'] ?? item['matricule'],
                if (item['sexe'] != null) item['sexe'],
                if (inscription?['classe'] is Map)
                  inscription!['classe']['code'],
                if (inscription != null)
                  inscription['statut'] == 'redoublant'
                      ? 'Redoublant'
                      : 'Régulier',
              ].where((v) => v != null && '$v'.isNotEmpty).join(' · ');
            },
          ),
        ),
      ],
    );
  }
}

/// Inscriptions : un élève n'en a qu'une par année — changer de classe en
/// cours d'année modifie celle-ci, il n'y en a pas deux.
class _InscriptionsTab extends StatelessWidget {
  const _InscriptionsTab();

  @override
  Widget build(BuildContext context) {
    return AdminCrudScreen(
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
              '${e['nom_complet'] ?? e['nom']} · ${e['matricule'] ?? ''}',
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
        if (item['eleve'] is Map && item['eleve']['matricule'] != null)
          item['eleve']['matricule'],
        if (item['classe'] is Map) item['classe']['code'],
        item['annee_scolaire'],
        item['statut'] == 'redoublant' ? 'Redoublant' : 'Régulier',
        if (item['actif'] == false) 'Inactive',
      ].where((v) => v != null && '$v'.isNotEmpty).join(' · '),
    );
  }
}
