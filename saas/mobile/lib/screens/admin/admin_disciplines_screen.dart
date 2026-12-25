import 'package:flutter/material.dart';
import 'package:material_symbols_icons/symbols.dart';
import '../../widgets/admin/admin_crud_screen.dart';
import '../../widgets/admin/admin_field_spec.dart';
import '../../widgets/admin/admin_multi_select_field.dart';
import '../../widgets/admin/spreadsheet_actions.dart';

/// Gestion des disciplines (§admin-mobile) — équivalent mobile de
/// DisciplinesPage.jsx.
class AdminDisciplinesScreen extends StatelessWidget {
  const AdminDisciplinesScreen({super.key});

  @override
  Widget build(BuildContext context) {
    return AdminCrudScreen(
      title: 'Disciplines',
      resourcePath: '/disciplines',
      cacheKey: 'admin_disciplines',
      icon: Symbols.menu_book_rounded,
      fields: [
        const AdminFieldSpec(key: 'nom', label: 'Nom', required: true),
        const AdminFieldSpec(key: 'code', label: 'Code', required: true),
        const AdminFieldSpec(key: 'coefficient', label: 'Coefficient', type: AdminFieldType.number),
        AdminFieldSpec(
          key: 'specialites',
          label: 'Spécialités qui enseignent cette matière (vide = transversale)',
          type: AdminFieldType.custom,
          valueFrom: (item) =>
              ((item['specialites'] as List?) ?? []).map((s) => s['id']).toList(),
          customBuilder: (context, value, onChanged, _) => AdminMultiSelectField(
            label: 'Spécialités',
            optionsEndpoint: '/specialites',
            optionLabel: (o) => '${o['code']} · ${o['nom']}',
            value: (value as List?)?.toList() ?? const [],
            onChanged: onChanged,
          ),
        ),
      ],
      searchFields: const ['nom', 'code'],
      searchHint: 'Nom, code…',
      itemTitle: (item) => item['nom']?.toString() ?? '—',
      itemSubtitle: (item) => [
        if (item['code'] != null) item['code'],
        if (item['coefficient'] != null) 'Coef. ${item['coefficient']}',
        if ((item['specialites'] as List?)?.isNotEmpty ?? false)
          (item['specialites'] as List).map((s) => s['code']).join(', '),
      ].join(' · '),
      headerActions: (context, refresh) => [
        SpreadsheetActionsBar(entity: 'disciplines', onImported: refresh),
      ],
    );
  }
}
