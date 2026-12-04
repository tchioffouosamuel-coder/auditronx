import 'package:flutter/material.dart';

import '../../widgets/admin/admin_crud_screen.dart';
import '../../widgets/admin/admin_field_spec.dart';

/// Accréditations (§admin-mobile) — équivalent mobile de
/// `AccreditationsPage.jsx` : le périmètre d'un compte de direction, groupe
/// (section, ou `*` pour l'accès total) et niveau.
class AdminAccreditationsScreen extends StatelessWidget {
  const AdminAccreditationsScreen({super.key});

  @override
  Widget build(BuildContext context) {
    return AdminCrudScreen(
      title: 'Accréditations',
      resourcePath: '/accreditations',
      cacheKey: 'admin_accreditations',
      icon: Icons.verified_user_outlined,
      searchFields: const ['label', 'groupe'],
      searchHint: 'Libellé, groupe…',
      fields: const [
        AdminFieldSpec(key: 'label', label: 'Libellé', required: true),
        AdminFieldSpec(
          key: 'groupe',
          label: 'Groupe',
          helperText: 'Une section, ou « * » pour l’accès total',
        ),
        AdminFieldSpec(
          key: 'niveau',
          label: 'Niveau (1-4)',
          type: AdminFieldType.number,
        ),
        AdminFieldSpec(
          key: 'exclut_administration',
          label:
              'Exclure le personnel administratif (surveillance générale)',
          type: AdminFieldType.checkbox,
        ),
      ],
      itemTitle: (item) => item['label']?.toString() ?? '—',
      itemSubtitle: (item) => [
        if (item['groupe'] != null) 'Groupe ${item['groupe']}',
        if (item['niveau'] != null) 'Niveau ${item['niveau']}',
        item['exclut_administration'] == true
            ? 'Administration exclue'
            : 'Administration visible',
      ].join(' · '),
    );
  }
}
