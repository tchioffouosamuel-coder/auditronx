import 'package:flutter/material.dart';

import '../../widgets/admin/admin_classe_picker.dart';
import 'admin_notes_classiques_screen.dart';
import 'admin_notes_screen.dart';

/// Saisie des notes — point d'entrée unique. On choisit d'abord la classe, puis
/// l'écran s'adapte à son système de notation : l'APC (modules) ou le classique
/// (matières, séquences /20). Une seule entrée de menu, deux calculs.
///
/// Rendu *inline* (pas de route poussée) : l'écran cible reste dans le body de
/// la coquille admin (AppBar verte + slot d'actions).
class AdminSaisieNotesScreen extends StatefulWidget {
  const AdminSaisieNotesScreen({super.key});

  @override
  State<AdminSaisieNotesScreen> createState() => _AdminSaisieNotesScreenState();
}

class _AdminSaisieNotesScreenState extends State<AdminSaisieNotesScreen> {
  Map<String, dynamic>? _classe;

  @override
  Widget build(BuildContext context) {
    final classe = _classe;
    if (classe == null) {
      return AdminClassePicker(
        titre: 'Saisie des notes',
        onPick: (c) => setState(() => _classe = c),
      );
    }
    void retour() => setState(() => _classe = null);
    return classe['systeme_notation'] == 'classique'
        ? AdminNotesClassiquesScreen(classeImposee: classe, onRetour: retour)
        : AdminNotesScreen(classeImposee: classe, onRetour: retour);
  }
}
