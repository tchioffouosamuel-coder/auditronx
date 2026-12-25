import 'package:flutter/material.dart';
import 'package:material_symbols_icons/symbols.dart';

import '../../widgets/admin/admin_crud_screen.dart';
import '../../widgets/admin/admin_field_spec.dart';
import '../../widgets/admin/admin_multi_select_field.dart';

/// Accréditations (§admin-mobile) — équivalent mobile de
/// `AccreditationsPage.jsx` : la portée d'un compte de direction, désormais
/// par accès total, par spécialités (animateur / censeur) et/ou par classes
/// (surveillant général).
class AdminAccreditationsScreen extends StatelessWidget {
  const AdminAccreditationsScreen({super.key});

  static int _compte(Map<String, dynamic> item, String cle) =>
      (item[cle] as List?)?.length ?? 0;

  @override
  Widget build(BuildContext context) {
    return AdminCrudScreen(
      title: 'Accréditations',
      resourcePath: '/accreditations',
      cacheKey: 'admin_accreditations',
      icon: Symbols.verified_user_rounded,
      searchFields: const ['label', 'groupe'],
      searchHint: 'Libellé…',
      fields: [
        const AdminFieldSpec(key: 'label', label: 'Libellé', required: true),
        const AdminFieldSpec(
          key: 'acces_total',
          label: 'Accès total (Direction) — voit et gère tout',
          type: AdminFieldType.checkbox,
        ),
        AdminFieldSpec(
          key: 'specialites',
          label: 'Spécialités suivies (animateur / censeur)',
          type: AdminFieldType.custom,
          valueFrom: (item) =>
              ((item['specialites'] as List?) ?? []).map((s) => s['id']).toList(),
          customBuilder: (context, value, onChanged, _) => AdminMultiSelectField(
            label: 'Spécialités suivies',
            optionsEndpoint: '/specialites',
            optionLabel: (o) => '${o['code']} · ${o['nom']}',
            value: (value as List?)?.toList() ?? const [],
            onChanged: onChanged,
          ),
        ),
        AdminFieldSpec(
          key: 'classes',
          label: 'Classes confiées (surveillant général)',
          type: AdminFieldType.custom,
          valueFrom: (item) =>
              ((item['classes'] as List?) ?? []).map((c) => c['id']).toList(),
          customBuilder: (context, value, onChanged, _) => AdminMultiSelectField(
            label: 'Classes confiées',
            optionsEndpoint: '/classes',
            optionLabel: (o) => '${o['code']} · ${o['nom']}',
            value: (value as List?)?.toList() ?? const [],
            onChanged: onChanged,
          ),
        ),
        const AdminFieldSpec(
          key: 'exclut_administration',
          label: 'Exclure le personnel administratif (surveillance générale)',
          type: AdminFieldType.checkbox,
        ),
        const AdminFieldSpec(
          key: 'groupe',
          label: 'Groupe texte (hérité, optionnel)',
          helperText: 'Ancien périmètre par section — laissé le temps de la transition',
        ),
      ],
      itemTitle: (item) => item['label']?.toString() ?? '—',
      itemSubtitle: (item) => [
        if (item['acces_total'] == true)
          'Accès total'
        else ...[
          if (_compte(item, 'specialites') > 0)
            '${_compte(item, 'specialites')} spécialité(s)',
          if (_compte(item, 'classes') > 0) '${_compte(item, 'classes')} classe(s)',
        ],
        if (item['exclut_administration'] == true) 'Administration exclue',
      ].where((v) => v.toString().isNotEmpty).join(' · '),
    );
  }
}
