import 'package:flutter/material.dart';

/// Passe l'« emplacement » des boutons d'AppBar de la coquille admin aux
/// écrans : l'écran actif y publie ses filtres / actions pour qu'ils
/// apparaissent dans l'en-tête vert au lieu d'encombrer le corps (et de
/// rogner la liste).
class AdminChrome extends InheritedWidget {
  final ValueNotifier<List<Widget>> appBarActions;

  const AdminChrome({
    required this.appBarActions,
    required super.child,
    super.key,
  });

  static ValueNotifier<List<Widget>>? of(BuildContext context) =>
      context.dependOnInheritedWidgetOfExactType<AdminChrome>()?.appBarActions;

  // Le notifier est stable sur la durée de vie de la coquille : aucun rebuild
  // des dépendants n'est nécessaire quand l'InheritedWidget est reconstruit.
  @override
  bool updateShouldNotify(AdminChrome oldWidget) => false;
}
