import 'package:flutter/material.dart';

import '../../theme.dart';
import '../../widgets/admin/admin_chrome.dart';
import '../../widgets/admin/admin_crud_screen.dart';
import '../../widgets/admin/admin_field_spec.dart';

/// Départements et spécialités d'un établissement technique — équivalent
/// mobile de `StructurePage.jsx`.
///
/// Les spécialités apparaissent le plus souvent par l'import du référentiel,
/// qui les crée avec leur code pour libellé. L'écran sert alors à leur donner
/// leur nom complet et leur département : un onglet « F2 » ne dit pas s'il
/// s'agit d'électronique ou d'électrotechnique, et l'application ne l'invente
/// pas.
class AdminStructureScreen extends StatefulWidget {
  const AdminStructureScreen({super.key});

  @override
  State<AdminStructureScreen> createState() => _AdminStructureScreenState();
}

class _AdminStructureScreenState extends State<AdminStructureScreen>
    with SingleTickerProviderStateMixin {
  late final TabController _tab;
  final _specialitesKey = GlobalKey<AdminCrudScreenState>();
  final _departementsKey = GlobalKey<AdminCrudScreenState>();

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
  // AdminCrudScreen monté, c'est donc le parent qui publie, pour éviter qu'ils
  // se marchent dessus dans l'AppBar.
  List<Widget> _chromeActions() => _tab.index == 0
      ? [
          _plus(
            () => _specialitesKey.currentState?.createItem(),
            'Nouvelle spécialité',
          ),
        ]
      : [
          _plus(
            () => _departementsKey.currentState?.createItem(),
            'Nouveau département',
          ),
        ];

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
    // Pas de titre d'écran ici : l'en-tête vert porte déjà « Structure ».
    return Column(
      children: [
        TabBar(
          controller: _tab,
          labelColor: AuditronColors.brand700,
          unselectedLabelColor: AuditronColors.ink500,
          indicatorColor: AuditronColors.brand700,
          tabs: const [
            Tab(text: 'Spécialités'),
            Tab(text: 'Départements'),
          ],
        ),
        Expanded(
          child: TabBarView(
            controller: _tab,
            children: [
              AdminCrudScreen(
                key: _specialitesKey,
                publishChrome: false,
                title: '',
                resourcePath: '/specialites',
                cacheKey: 'admin_specialites',
                icon: Icons.account_tree_outlined,
                searchFields: const ['code', 'nom', 'cycle'],
                searchHint: 'Code, nom, cycle…',
                fields: [
                  const AdminFieldSpec(
                    key: 'code',
                    label: 'Code',
                    required: true,
                  ),
                  const AdminFieldSpec(
                    key: 'nom',
                    label: 'Nom',
                    required: true,
                  ),
                  AdminFieldSpec(
                    key: 'departement_id',
                    label: 'Département',
                    type: AdminFieldType.select,
                    optionsEndpoint: '/departements',
                    optionLabel: (d) => '${d['nom']}',
                  ),
                  const AdminFieldSpec(key: 'cycle', label: 'Cycle'),
                ],
                itemTitle: (item) => [item['code'], item['nom']]
                    .where((v) => v != null && '$v'.isNotEmpty)
                    .join(' — '),
                itemSubtitle: (item) => [
                  if (item['departement'] is Map) item['departement']['nom'],
                  item['cycle'],
                  if (item['modules_count'] != null)
                    '${item['modules_count']} module(s)',
                ].where((v) => v != null && '$v'.isNotEmpty).join(' · '),
              ),
              AdminCrudScreen(
                key: _departementsKey,
                publishChrome: false,
                title: '',
                resourcePath: '/departements',
                cacheKey: 'admin_departements',
                icon: Icons.domain_outlined,
                searchFields: const ['code', 'nom'],
                searchHint: 'Code, nom…',
                // Le nom suffit : le code se déduit côté API
                // (« Génie Électrique » -> GE).
                fields: const [
                  AdminFieldSpec(key: 'nom', label: 'Nom', required: true),
                ],
                itemTitle: (item) => item['nom']?.toString() ?? '—',
                itemSubtitle: (item) => [
                  item['code'],
                  if (item['specialites_count'] != null)
                    '${item['specialites_count']} spécialité(s)',
                ].where((v) => v != null && '$v'.isNotEmpty).join(' · '),
              ),
            ],
          ),
        ),
      ],
    );
  }
}
