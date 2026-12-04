import 'package:flutter/material.dart';

import '../../theme.dart';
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
class AdminStructureScreen extends StatelessWidget {
  const AdminStructureScreen({super.key});

  @override
  Widget build(BuildContext context) {
    return DefaultTabController(
      length: 2,
      child: Column(
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 16, 16, 0),
            child: Text(
              'Structure',
              style: Theme.of(context).textTheme.titleLarge,
            ),
          ),
          TabBar(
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
              children: [
                AdminCrudScreen(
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
                  itemTitle: (item) =>
                      [item['code'], item['nom']]
                          .where((v) => v != null && '$v'.isNotEmpty)
                          .join(' — '),
                  itemSubtitle: (item) => [
                    if (item['departement'] is Map)
                      item['departement']['nom'],
                    item['cycle'],
                    if (item['modules_count'] != null)
                      '${item['modules_count']} module(s)',
                  ].where((v) => v != null && '$v'.isNotEmpty).join(' · '),
                ),
                AdminCrudScreen(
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
      ),
    );
  }
}
