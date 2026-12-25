import 'package:flutter/material.dart';
import 'package:material_symbols_icons/symbols.dart';
import '../../widgets/admin/admin_crud_screen.dart';
import 'admin_maquette_screen.dart';
import 'admin_matieres_screen.dart';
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
      icon: Symbols.school_rounded,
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
        // Système de notation : APC (modules + crédits, le défaut) ou classique
        // (matières + coefficients). Décide de l'écran ouvert au toucher —
        // Maquette pour l'APC, Matières pour le classique.
        AdminFieldSpec(
          key: 'systeme_notation',
          label: 'Système de notation',
          type: AdminFieldType.select,
          defaultValue: 'apc',
          options: [
            AdminFieldOption('apc', 'APC (modules et crédits)'),
            AdminFieldOption('classique', 'Classique (matières et coefficients)'),
          ],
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
      // Toucher une classe ouvre sa composition : la maquette (modules, crédits,
      // trimestres) pour une classe APC, l'écran Matières (disciplines,
      // coefficients, enseignant) pour une classe en système classique.
      // L'édition de la fiche reste accessible par l'icône crayon.
      onItemTap: (context, item) {
        final classeId = (item['id'] as num).toInt();
        final libelle = item['code']?.toString();
        final classique = item['systeme_notation'] == 'classique';
        return Navigator.of(context).push(
          MaterialPageRoute(
            builder: (_) => classique
                ? AdminMatieresScreen(classeId: classeId, classeLibelle: libelle)
                : AdminMaquetteScreen(classeId: classeId, classeLibelle: libelle),
          ),
        );
      },
    );
  }
}
