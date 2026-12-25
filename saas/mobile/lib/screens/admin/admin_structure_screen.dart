import 'package:flutter/material.dart';
import 'package:material_symbols_icons/symbols.dart';

import '../../widgets/admin/admin_crud_screen.dart';
import '../../widgets/admin/admin_field_spec.dart';

/// Spécialités de formation d'un établissement technique — équivalent mobile de
/// `StructurePage.jsx`.
///
/// Les spécialités apparaissent le plus souvent par l'import du référentiel,
/// qui les crée avec leur code pour libellé. L'écran sert alors à leur donner
/// leur nom complet : un onglet « F2 » ne dit pas s'il s'agit d'électronique ou
/// d'électrotechnique, et l'application ne l'invente pas.
///
/// L'ancienne entité « Département » a été retirée : le modèle est désormais
/// recentré sur la spécialité (matières et classes s'y rattachent directement).
class AdminStructureScreen extends StatelessWidget {
  const AdminStructureScreen({super.key});

  @override
  Widget build(BuildContext context) {
    return AdminCrudScreen(
      title: '',
      resourcePath: '/specialites',
      cacheKey: 'admin_specialites',
      icon: Symbols.account_tree_rounded,
      searchFields: const ['code', 'nom', 'cycle'],
      searchHint: 'Code, nom, cycle…',
      fields: const [
        AdminFieldSpec(key: 'code', label: 'Code', required: true),
        AdminFieldSpec(key: 'nom', label: 'Nom', required: true),
        AdminFieldSpec(key: 'cycle', label: 'Cycle'),
      ],
      itemTitle: (item) => [item['code'], item['nom']]
          .where((v) => v != null && '$v'.isNotEmpty)
          .join(' — '),
      itemSubtitle: (item) => [
        item['cycle'],
        if (item['modules_count'] != null) '${item['modules_count']} module(s)',
      ].where((v) => v != null && '$v'.isNotEmpty).join(' · '),
    );
  }
}
