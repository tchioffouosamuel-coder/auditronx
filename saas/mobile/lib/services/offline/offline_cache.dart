import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:path_provider/path_provider.dart';

/// Cache de lecture générique (§offline-sync) — même principe "réseau d'abord,
/// secours sur le cache local" que [PresenceRepository] (historique
/// enseignant), généralisé pour tous les écrans plutôt que de réécrire ce
/// couple try/catch à chaque fois : dashboard admin, validation, alertes,
/// signalements, demandes d'activation, devices...
///
/// Ne mémorise que la dernière réponse par clé (pas d'historique de versions)
/// — cohérent avec la stratégie de sync "dernier écrit gagne" (§offline-sync).
///
/// Stockage : un fichier JSON par clé, dans le répertoire privé de support de
/// l'application. On n'utilise volontairement PAS `flutter_secure_storage` :
/// ce ne sont pas des secrets (réponses de lecture), et surtout son backend
/// Android ré-chiffre tout le magasin à chaque écriture — à mesure que le cache
/// s'accumule (dashboard, stats, personnel…), une écriture finissait par
/// saturer le tas et faire planter l'app (OutOfMemoryError). Un fichier par clé
/// n'a pas ce défaut.
class OfflineCache {
  OfflineCache({Directory? directory}) : _override = directory;

  static final OfflineCache instance = OfflineCache();

  final Directory? _override;
  Directory? _resolved;

  Future<Directory> _directory() async {
    if (_override != null) return _override;
    if (_resolved != null) return _resolved!;
    // Timeout défensif : sur certaines ROM, l'appel plateforme peut traîner —
    // le cache ne doit jamais faire attendre l'écran (voir readThrough).
    final base = await getApplicationSupportDirectory().timeout(const Duration(seconds: 3));
    final dir = Directory('${base.path}/offline_cache');
    if (!await dir.exists()) {
      await dir.create(recursive: true);
    }
    return _resolved = dir;
  }

  /// Nom de fichier sûr et unique pour une clé (les clés contiennent des « / »,
  /// ex. « admin_options_/specialites ») : base64url de la clé.
  String _fichier(String cacheKey) =>
      '${base64Url.encode(utf8.encode(cacheKey)).replaceAll('=', '_')}.json';

  Future<File> _file(String cacheKey) async =>
      File('${(await _directory()).path}/${_fichier(cacheKey)}');

  /// Tente `fetch()` ; en cas d'échec réseau, retombe sur la dernière réponse
  /// mise en cache sous `cacheKey` si elle existe (sinon relance l'erreur).
  /// `fetch` doit renvoyer une valeur JSON-sérialisable (Map/List/primitif).
  Future<dynamic> readThrough(String cacheKey, Future<dynamic> Function() fetch) async {
    try {
      final data = await fetch();
      // Écriture en arrière-plan : on ne fait JAMAIS attendre l'écran sur le
      // cache (une écriture disque lente/bloquée figeait l'écran alors que les
      // données étaient déjà prêtes).
      unawaited(_ecrire(cacheKey, data));
      return data;
    } catch (e) {
      final cached = await _lire(cacheKey);
      if (cached != null) return jsonDecode(cached);
      rethrow;
    }
  }

  /// Lit directement la dernière valeur locale, sans tenter le réseau.
  Future<dynamic> read(String cacheKey) async {
    final cached = await _lire(cacheKey);
    if (cached == null) return null;
    try {
      return jsonDecode(cached);
    } catch (_) {
      return null;
    }
  }

  /// Écrase le cache local sans appel réseau — mise à jour "optimiste" de l'UI
  /// après une action mise en file d'attente hors-ligne (§offline-sync).
  Future<void> overwrite(String cacheKey, dynamic data) => _ecrire(cacheKey, data);

  Future<void> _ecrire(String cacheKey, dynamic data) async {
    try {
      final f = await _file(cacheKey);
      await f.writeAsString(jsonEncode(data));
    } catch (_) {
      // Un échec d'écriture du cache ne doit jamais casser l'écran courant.
    }
  }

  Future<String?> _lire(String cacheKey) async {
    try {
      final f = await _file(cacheKey);
      if (!await f.exists()) return null;
      return await f.readAsString();
    } catch (_) {
      return null;
    }
  }
}
