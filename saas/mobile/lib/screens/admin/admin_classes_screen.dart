import 'package:flutter/material.dart';
import '../../widgets/admin/admin_crud_screen.dart';
import 'admin_maquette_screen.dart';
import '../../widgets/admin/admin_field_spec.dart';
import '../../widgets/admin/spreadsheet_actions.dart';

String _libelleSpecialite(Map<String, dynamic> s) => [
  s['code'],
  s['nom'],
].where((v) => v != null && '$v'.isNotEmpty).toSet().join(' — ');

/// Gestion des classes (§admin-mobile) — équivalent mobile de ClassesPage.jsx.
class AdminClassesScreen extends StatelessWidget {
  const AdminClassesScreen({super.key});

  @override
  Widget build(BuildContext context) {
    return AdminCrudScreen(
      title: 'Classes',
      resourcePath: '/classes',
      cacheKey: 'admin_classes',
      icon: Icons.school,
      fields: const [
        AdminFieldSpec(key: 'nom', label: 'Nom', required: true),
        AdminFieldSpec(key: 'code', label: 'Code', required: true),
        // Spécialité et niveau désignent ensemble les modules de la classe
        // dans le référentiel : une classe qui a les deux reçoit sa maquette.
        AdminFieldSpec(
          key: 'specialite_id',
          label: 'Spécialité (référentiel APC)',
          type: AdminFieldType.select,
          optionsEndpoint: '/specialites',
          optionLabel: _libelleSpecialite,
        ),
        AdminFieldSpec(
          key: 'niveau',
          label: 'Niveau',
          helperText: 'Écrit comme dans le référentiel (ex. Seconde, Première)',
        ),
        AdminFieldSpec(
          key: 'effectif',
          label: 'Effectif',
          type: AdminFieldType.number,
        ),
      ],
      itemTitle: (item) => item['nom']?.toString() ?? '—',
      itemSubtitle: (item) => [
        if (item['code'] != null) item['code'],
        if (item['niveau'] != null) item['niveau'],
        if (item['specialite_apc'] is Map)
          item['specialite_apc']['code']
        else if (item['specialite'] != null)
          item['specialite'],
        if ((item['maquette_count'] as num? ?? 0) > 0)
          '${item['maquette_count']} module(s)',
        if (item['effectif'] != null) '${item['effectif']} élèves',
      ].join(' · '),
      headerActions: (context, refresh) => [
        SpreadsheetActionsBar(entity: 'classes', onImported: refresh),
      ],
      // Toucher une classe ouvre sa maquette : les modules qu'elle suit, leurs
      // crédits et les trimestres où chacun est programmé (§bulletins APC).
      // L'édition de la fiche reste accessible par l'icône crayon.
      onItemTap: (context, item) => Navigator.of(context).push(
        MaterialPageRoute(
          builder: (_) => AdminMaquetteScreen(
            classeId: (item['id'] as num).toInt(),
            classeLibelle: item['code']?.toString(),
          ),
        ),
      ),
    );
  }
}
