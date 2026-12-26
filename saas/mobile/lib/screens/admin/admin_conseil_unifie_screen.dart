import 'package:flutter/material.dart';

import '../../widgets/admin/admin_classe_picker.dart';
import 'admin_conseil_classique_screen.dart';
import 'admin_conseil_screen.dart';

/// Conseil de classe — point d'entrée unique. On choisit d'abord la classe,
/// puis l'écran s'adapte à son système de notation : l'APC (bulletins par
/// crédits) ou le classique (moyennes pondérées par coefficient).
///
/// Rendu *inline* : l'écran cible reste dans le body de la coquille admin.
class AdminConseilUnifieScreen extends StatefulWidget {
  const AdminConseilUnifieScreen({super.key});

  @override
  State<AdminConseilUnifieScreen> createState() => _AdminConseilUnifieScreenState();
}

class _AdminConseilUnifieScreenState extends State<AdminConseilUnifieScreen> {
  Map<String, dynamic>? _classe;

  @override
  Widget build(BuildContext context) {
    final classe = _classe;
    if (classe == null) {
      return AdminClassePicker(
        titre: 'Conseil de classe',
        onPick: (c) => setState(() => _classe = c),
      );
    }
    void retour() => setState(() => _classe = null);
    return classe['systeme_notation'] == 'classique'
        ? AdminConseilClassiqueScreen(classeImposee: classe, onRetour: retour)
        : AdminConseilScreen(classeImposee: classe, onRetour: retour);
  }
}
