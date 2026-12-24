import 'package:flutter/widgets.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

import 'secure_storage_safe.dart';

/// Langue choisie par l'utilisateur, mémorisée d'un lancement à l'autre.
///
/// Tant qu'aucun choix n'a été fait ([chosen] vaut `false`), l'app affiche
/// l'écran de sélection de la langue avant toute autre chose — avant même le
/// code établissement. Le choix est conservé dans le stockage sécurisé, donc
/// il survit à la fermeture de l'app mais pas à une désinstallation.
class LocaleProvider extends ChangeNotifier {
  static const _storageKey = 'app_locale';
  static const List<String> _supported = ['fr', 'en'];

  final _storage = const FlutterSecureStorage();

  Locale? _locale;
  bool _loading = true;

  /// Langue active, ou `null` tant que l'utilisateur n'a pas choisi.
  Locale? get locale => _locale;

  /// `true` pendant la lecture initiale du choix mémorisé.
  bool get loading => _loading;

  /// `true` une fois qu'une langue a été choisie (ou restaurée).
  bool get chosen => _locale != null;

  Future<void> bootstrap() async {
    final code = await _storage.readOrNull(_storageKey);
    if (code != null && _supported.contains(code)) {
      _locale = Locale(code);
    }
    _loading = false;
    notifyListeners();
  }

  Future<void> setLocale(Locale locale) async {
    if (!_supported.contains(locale.languageCode)) return;
    _locale = locale;
    notifyListeners();
    await _storage.write(key: _storageKey, value: locale.languageCode);
  }
}
