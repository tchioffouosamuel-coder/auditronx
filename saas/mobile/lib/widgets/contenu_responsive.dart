import 'package:flutter/material.dart';

/// Centre le contenu et plafonne sa largeur sur les grands écrans (tablettes) :
/// l'UI pensée pour téléphone s'étirait sur toute la largeur, rendant les
/// formulaires et les listes illisibles. En dessous du seuil (téléphones), le
/// contenu occupe toute la largeur comme avant.
class ContenuResponsive extends StatelessWidget {
  const ContenuResponsive({
    required this.child,
    this.largeurMax = 720,
    super.key,
  });

  final Widget child;
  final double largeurMax;

  @override
  Widget build(BuildContext context) {
    return LayoutBuilder(
      builder: (context, constraints) {
        if (constraints.maxWidth <= largeurMax) {
          return child;
        }
        return Align(
          alignment: Alignment.topCenter,
          child: ConstrainedBox(
            constraints: BoxConstraints(maxWidth: largeurMax),
            child: child,
          ),
        );
      },
    );
  }
}
