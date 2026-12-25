import 'package:flutter/material.dart';
import 'package:material_symbols_icons/symbols.dart';

import '../../services/admin_api_client.dart';
import '../../services/offline/offline_cache.dart';
import '../../widgets/admin/admin_crud_screen.dart';
import '../../widgets/admin/admin_field_spec.dart';
import '../../widgets/admin/admin_select_field.dart';
import '../../widgets/admin/referentiel_apc_import.dart';

/// Référentiel APC : les modules d'une spécialité, par niveau et par bloc —
/// équivalent mobile de `ReferentielPage.jsx`.
///
/// Deux usages se croisent ici. L'import du classeur de l'organisation
/// pédagogique pose le gros du référentiel d'un coup ; la liste sert ensuite à
/// reprendre ce que le classeur ne porte pas — **les crédits, surtout**, qui
/// n'y figurent pas et sans lesquels la moyenne générale d'un bulletin ne peut
/// pas se calculer — et à renommer les codes fabriqués à l'import.
class AdminReferentielScreen extends StatefulWidget {
  const AdminReferentielScreen({super.key});

  @override
  State<AdminReferentielScreen> createState() => _AdminReferentielScreenState();
}

class _AdminReferentielScreenState extends State<AdminReferentielScreen> {
  static final _specialiteField = AdminFieldSpec(
    key: 'specialite_id',
    label: 'Spécialité',
    type: AdminFieldType.select,
    optionsEndpoint: '/specialites',
    optionLabel: (s) => '${s['code']} · ${s['nom']}',
  );

  dynamic _specialiteId;
  String _niveau = '';
  String _bloc = '';

  /// Libellés des blocs, tels que l'API les nomme : la liste ne se devine pas
  /// côté client (elle suit le référentiel officiel).
  List<Map<String, dynamic>> _blocs = const [];

  /// Les niveaux proposés sont ceux pour lesquels un référentiel existe :
  /// offrir « Terminale » à un établissement qui n'a saisi que la Seconde
  /// n'aide personne.
  List<String> _niveaux = const [];

  int _refreshKey = 0;

  @override
  void initState() {
    super.initState();
    _chargerListes();
  }

  Future<void> _chargerListes() async {
    try {
      final blocs = await OfflineCache.instance.readThrough(
        'admin_modules_blocs',
        () => AdminApiClient.instance.get('/modules/blocs'),
      );
      final modules = await AdminApiClient.instance.getAllPages('/modules');
      if (!mounted) return;
      setState(() {
        _blocs = blocs is List
            ? blocs
                  .whereType<Map>()
                  .map((b) => Map<String, dynamic>.from(b))
                  .toList()
            : const [];
        _niveaux = modules is List
            ? (modules
                      .whereType<Map>()
                      .map((m) => '${m['niveau'] ?? ''}')
                      .where((n) => n.isNotEmpty)
                      .toSet()
                      .toList()
                  ..sort())
            : const [];
      });
    } catch (_) {
      // Listes indisponibles (hors ligne) : les filtres restent sur « tous ».
    }
  }

  String _libelleBloc(dynamic valeur) => _blocs
      .where((b) => b['valeur'] == valeur)
      .map((b) => '${b['libelle']}')
      .firstOrNull ??
      '${valeur ?? ''}';

  Map<String, String> get _filtres => {
    if (_specialiteId != null) 'specialite_id': '$_specialiteId',
    if (_niveau.isNotEmpty) 'niveau': _niveau,
    if (_bloc.isNotEmpty) 'bloc': _bloc,
  };

  String get _resource => _filtres.isEmpty
      ? '/modules'
      : '/modules?${Uri(queryParameters: _filtres).query}';

  /// Filtres (spécialité, niveau, bloc) en feuille, ouverte par le bouton
  /// « filtres » de l'AppBar verte. Chaque choix recharge la liste (setState de
  /// l'écran) et rafraîchit la feuille (setSheet).
  void _openFiltres() {
    showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      builder: (sheetContext) => StatefulBuilder(
        builder: (sheetContext, setSheet) {
          void apply(VoidCallback fn) {
            setState(fn);
            setSheet(() {});
          }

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
                  Text(
                    'Filtrer les modules',
                    style: Theme.of(sheetContext).textTheme.titleLarge,
                  ),
                  const SizedBox(height: 16),
                  AdminSelectField(
                    field: _specialiteField,
                    value: _specialiteId,
                    onChanged: (v) => apply(() => _specialiteId = v),
                  ),
                  const SizedBox(height: 8),
                  Row(
                    children: [
                      Expanded(
                        child: AdminSearchableSelect(
                          label: 'Niveau',
                          value: _niveau,
                          options: [
                            const AdminFieldOption('', 'Tous'),
                            for (final n in _niveaux) AdminFieldOption(n, n),
                          ],
                          onChanged: (v) =>
                              apply(() => _niveau = v == null ? '' : '$v'),
                        ),
                      ),
                      const SizedBox(width: 8),
                      Expanded(
                        child: AdminSearchableSelect(
                          label: 'Bloc',
                          value: _bloc,
                          options: [
                            const AdminFieldOption('', 'Tous'),
                            for (final b in _blocs)
                              AdminFieldOption(b['valeur'], '${b['libelle']}'),
                          ],
                          onChanged: (v) =>
                              apply(() => _bloc = v == null ? '' : '$v'),
                        ),
                      ),
                    ],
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

  @override
  Widget build(BuildContext context) {
    final suffixe = _filtres.isEmpty ? '' : '_${_filtres.values.join('_')}';

    return Column(
      children: [
        // Pas de titre ni de filtres ici : la barre verte porte « Référentiel
        // APC » et un bouton « filtres » (voir _openFiltres), la hauteur gagnée
        // revient à la liste.
        ReferentielApcImport(
          onImported: () {
            _chargerListes();
            setState(() => _refreshKey++);
          },
        ),
        Expanded(
          child: AdminCrudScreen(
            key: ValueKey('$_resource|$_refreshKey'),
            title: 'Modules',
            resourcePath: '/modules',
            listPath: _resource,
            cacheKey: 'admin_modules$suffixe',
            icon: Symbols.view_module_rounded,
            onOpenFilters: _openFiltres,
            searchFields: const ['code', 'intitule', 'niveau'],
            searchHint: 'Code, intitulé…',
            fields: [
              _specialiteField.copie(required: true),
              const AdminFieldSpec(
                key: 'niveau',
                label: 'Niveau',
                required: true,
              ),
              const AdminFieldSpec(key: 'code', label: 'Code', required: true),
              const AdminFieldSpec(
                key: 'intitule',
                label: 'Intitulé',
                required: true,
              ),
              AdminFieldSpec(
                key: 'bloc',
                label: 'Bloc',
                type: AdminFieldType.select,
                required: true,
                options: [
                  for (final b in _blocs)
                    AdminFieldOption(b['valeur'], '${b['libelle']}'),
                ],
              ),
              const AdminFieldSpec(
                key: 'volume_horaire',
                label: 'Volume horaire (h)',
                type: AdminFieldType.number,
              ),
              const AdminFieldSpec(
                key: 'credit',
                label: 'Crédit',
                type: AdminFieldType.number,
                helperText:
                    'Absent du classeur de l’organisation pédagogique : '
                    'il conditionne la moyenne générale',
              ),
              const AdminFieldSpec(
                key: 'ordre',
                label: 'Ordre',
                type: AdminFieldType.number,
              ),
            ],
            itemTitle: (item) => '${item['code']} · ${item['intitule']}',
            itemSubtitle: (item) => [
              _libelleBloc(item['bloc']),
              if (item['specialite'] is Map) item['specialite']['code'],
              item['niveau'],
              if (item['volume_horaire'] != null) '${item['volume_horaire']} h',
              item['credit'] == null
                  ? 'crédit à saisir'
                  : '${item['credit']} crédit(s)',
            ].where((v) => v != null && '$v'.isNotEmpty).join(' · '),
          ),
        ),
      ],
    );
  }
}

extension on AdminFieldSpec {
  /// Même champ, rendu obligatoire : le filtre et le formulaire partagent le
  /// sélecteur de spécialité, mais seul le formulaire l'exige.
  AdminFieldSpec copie({bool? required}) => AdminFieldSpec(
    key: key,
    label: label,
    type: type,
    required: required ?? this.required,
    options: options,
    optionsEndpoint: optionsEndpoint,
    optionValue: optionValue,
    optionLabel: optionLabel,
    unknownOptionLabel: unknownOptionLabel,
    helperText: helperText,
    customBuilder: customBuilder,
    expandValue: expandValue,
    valueFrom: valueFrom,
    defaultValue: defaultValue,
    recomputeFrom: recomputeFrom,
    compute: compute,
  );
}
