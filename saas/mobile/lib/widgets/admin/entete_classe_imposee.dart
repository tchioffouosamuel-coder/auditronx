import 'package:flutter/material.dart';
import 'package:material_symbols_icons/symbols.dart';

import '../../theme.dart';

/// En-tête affiché quand une classe a été choisie par l'aiguilleur (écran
/// unifié de saisie des notes / conseil) : un retour « Toutes les classes » et
/// le libellé de la classe, à la place du sélecteur de classe propre à l'écran.
class EnteteClasseImposee extends StatelessWidget {
  const EnteteClasseImposee({super.key, required this.classe, this.onRetour});

  final Map<String, dynamic> classe;
  final VoidCallback? onRetour;

  @override
  Widget build(BuildContext context) {
    final sous = [
      classe['niveau'],
      classe['specialite'] is Map ? (classe['specialite'] as Map)['code'] : null,
    ].where((v) => v != null && '$v'.isNotEmpty).join(' · ');

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Align(
          alignment: Alignment.centerLeft,
          child: TextButton.icon(
            onPressed: onRetour ?? () => Navigator.of(context).maybePop(),
            icon: const Icon(Symbols.arrow_back_rounded, size: 18),
            label: const Text('Toutes les classes'),
          ),
        ),
        Padding(
          padding: const EdgeInsets.fromLTRB(4, 0, 4, 4),
          child: Text(
            [classe['code'], classe['nom']].where((v) => v != null).join(' · '),
            style: Theme.of(context).textTheme.titleMedium,
          ),
        ),
        if (sous.isNotEmpty)
          Padding(
            padding: const EdgeInsets.fromLTRB(4, 0, 4, 4),
            child: Text(
              sous,
              style: const TextStyle(fontSize: 12, color: AuditronColors.ink500),
            ),
          ),
      ],
    );
  }
}
