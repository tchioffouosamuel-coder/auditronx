import 'dart:async';
import 'dart:convert';
import 'dart:io';
import 'package:connectivity_plus/connectivity_plus.dart';
import 'package:http/http.dart' as http;
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'secure_storage_safe.dart';
import 'api_client.dart';

/// Client API dédié à l'espace admin (§admin-mobile), distinct de [ApiClient]
/// (enseignant/kiosque) : authentification par email/mot de passe contre le
/// modèle `User` du backoffice (`POST /api/login`), token stocké sous des clés
/// séparées pour que les deux sessions (enseignant et admin) puissent
/// coexister sans se marcher dessus sur le même téléphone.
class AdminApiClient {
  AdminApiClient._();
  static final AdminApiClient instance = AdminApiClient._();

  final _storage = const FlutterSecureStorage();
  static const _tokenKey = 'auditron_admin_token';
  static const _lastEmailKey = 'auditron_admin_last_email';

  /// Jeton gardé en mémoire pour la session en cours. Quand « Rester connecté »
  /// est décoché, il n'est **que** là (pas écrit dans le stockage sécurisé) :
  /// il disparaît donc à la fermeture de l'app, qui redemandera la connexion.
  String? _memoryToken;

  Future<String?> get token async =>
      _memoryToken ?? await _storage.readOrNull(_tokenKey);

  Future<String?> get lastEmail => _storage.readOrNull(_lastEmailKey);

  Future<void> saveLastEmail(String email) =>
      _storage.write(key: _lastEmailKey, value: email);

  /// [persist] faux (« Rester connecté » décoché) : le jeton reste en mémoire
  /// pour la session en cours mais n'est pas écrit (et une éventuelle valeur
  /// persistée est effacée, pour ne pas ressusciter une ancienne session).
  Future<void> saveToken(String token, {bool persist = true}) async {
    _memoryToken = token;
    if (persist) {
      await _storage.write(key: _tokenKey, value: token);
    } else {
      await _storage.delete(key: _tokenKey);
    }
  }

  Future<void> clearToken() async {
    _memoryToken = null;
    await _storage.delete(key: _tokenKey);
  }

  Future<bool> get isLoggedIn async => (await token) != null;

  Future<Map<String, String>> _headers() async {
    final t = await token;
    // Même établissement que la session enseignant : l'app est unique, et
    // c'est [ApiClient] qui détient le code choisi à l'activation.
    final e = await ApiClient.instance.etablissement;
    return {
      'Accept': 'application/json',
      'Content-Type': 'application/json',
      if (t != null) 'Authorization': 'Bearer $t',
      if (e != null) ApiClient.enteteEtablissement: e,
    };
  }

  Future<dynamic> get(String path, {Map<String, String>? query}) async {
    final uri = Uri.parse(
      '${ApiClient.baseUrl}$path',
    ).replace(queryParameters: query);
    final response = await _guarded(
      () async => http.get(uri, headers: await _headers()),
    );
    return _decode(response);
  }

  /// Récupère toutes les pages Laravel d'une ressource paginée.
  Future<dynamic> getAllPages(String path, {Map<String, String>? query}) async {
    final uri = Uri.parse(path);
    final pageQuery = {...uri.queryParameters, ...?query};
    final first = await get(uri.path, query: pageQuery);
    if (first is! Map || first['data'] is! List) return first;

    final items = List<dynamic>.from(first['data'] as List);
    var page = (first['current_page'] as num?)?.toInt() ?? 1;
    final lastPage = (first['last_page'] as num?)?.toInt() ?? page;
    while (page < lastPage) {
      page++;
      final next = await get(uri.path, query: {...pageQuery, 'page': '$page'});
      if (next is! Map || next['data'] is! List) break;
      items.addAll(next['data'] as List);
    }

    return items;
  }

  Future<dynamic> post(String path, Map<String, dynamic> body) async {
    final uri = Uri.parse('${ApiClient.baseUrl}$path');
    final response = await _guarded(
      () async =>
          http.post(uri, headers: await _headers(), body: jsonEncode(body)),
    );
    return _decode(response);
  }

  Future<dynamic> put(String path, Map<String, dynamic> body) async {
    final uri = Uri.parse('${ApiClient.baseUrl}$path');
    final response = await _guarded(
      () async =>
          http.put(uri, headers: await _headers(), body: jsonEncode(body)),
    );
    return _decode(response);
  }

  Future<dynamic> patch(String path, Map<String, dynamic> body) async {
    final uri = Uri.parse('${ApiClient.baseUrl}$path');
    final response = await _guarded(
      () async =>
          http.patch(uri, headers: await _headers(), body: jsonEncode(body)),
    );
    return _decode(response);
  }

  Future<dynamic> delete(String path) async {
    final uri = Uri.parse('${ApiClient.baseUrl}$path');
    final response = await _guarded(
      () async => http.delete(uri, headers: await _headers()),
    );
    return _decode(response);
  }

  /// Envoi multipart (photo, import XLSX). [method] : 'POST' (par défaut) ou 'PUT'.
  Future<dynamic> sendMultipart(
    String path, {
    required String fileField,
    required List<int> fileBytes,
    required String filename,
    Map<String, String>? fields,
    String method = 'POST',
  }) async {
    final uri = Uri.parse('${ApiClient.baseUrl}$path');
    final response = await _guarded(() async {
      final request = http.MultipartRequest(method, uri);
      final t = await token;
      final e = await ApiClient.instance.etablissement;
      request.headers['Accept'] = 'application/json';
      if (t != null) request.headers['Authorization'] = 'Bearer $t';
      // Sans l'en-tête d'établissement, l'envoi atterrit sur la base
      // centrale : les requêtes JSON le portent déjà (voir _headers).
      if (e != null) request.headers[ApiClient.enteteEtablissement] = e;
      request.fields.addAll(fields ?? {});
      request.files.add(
        http.MultipartFile.fromBytes(fileField, fileBytes, filename: filename),
      );
      final streamed = await request.send();
      return http.Response.fromStream(streamed);
    });
    return _decode(response);
  }

  /// Récupère une réponse binaire (export XLSX, PDF bilan) sous forme d'octets bruts.
  Future<List<int>> getBytes(String path, {Map<String, String>? query}) async {
    final uri = Uri.parse(
      '${ApiClient.baseUrl}$path',
    ).replace(queryParameters: query);
    final response = await _guarded(
      () async => http.get(uri, headers: await _headers()),
    );
    if (response.statusCode == 401) {
      clearToken();
      throw ApiException(
        'Session expirée, merci de vous reconnecter.',
        response.statusCode,
      );
    }
    if (response.statusCode >= 400) {
      throw ApiException('Une erreur est survenue.', response.statusCode);
    }
    return response.bodyBytes;
  }

  Future<http.Response> _guarded(
    Future<http.Response> Function() request,
  ) async {
    try {
      final results = await Connectivity().checkConnectivity();
      if (results.contains(ConnectivityResult.none)) {
        throw ApiException(
          "Pas de connexion internet. Vérifiez votre réseau et réessayez.",
          0,
        );
      }
      return await request().timeout(const Duration(seconds: 20));
    } on ApiException {
      rethrow;
    } on TimeoutException {
      throw ApiException(
        "Connexion au serveur trop lente. L'action sera synchronisée dès que possible.",
        0,
      );
    } on SocketException {
      final hasConnection = !((await Connectivity().checkConnectivity())
          .contains(ConnectivityResult.none));
      if (hasConnection) {
        throw ApiException(
          "Le serveur est temporairement inaccessible. Vérifiez votre connexion et réessayez.",
          0,
        );
      }
      throw ApiException(
        "Pas de connexion internet. Vérifiez votre réseau et réessayez.",
        0,
      );
    } on HttpException {
      throw ApiException(
        "Le serveur n'a pas répondu correctement. Réessayez.",
        0,
      );
    } on http.ClientException {
      final hasConnection = !((await Connectivity().checkConnectivity())
          .contains(ConnectivityResult.none));
      if (hasConnection) {
        throw ApiException(
          "Le serveur est temporairement inaccessible. Vérifiez votre connexion et réessayez.",
          0,
        );
      }
      throw ApiException(
        "Impossible de contacter le serveur. Vérifiez votre connexion et réessayez.",
        0,
      );
    }
  }

  dynamic _decode(http.Response response) {
    dynamic body;
    if (response.body.isNotEmpty) {
      try {
        body = jsonDecode(response.body);
      } catch (_) {
        // Réponse non-JSON (page d'erreur HTML, réponse tronquée par une
        // connexion instable, portail captif…) : on lève une ApiException
        // propre plutôt qu'un FormatException brut, que les appelants ne
        // rattrapent pas — un décodage raté bloquait le démarrage (bootstrap).
        throw ApiException(
          'Réponse inattendue du serveur. Vérifiez votre connexion et réessayez.',
          response.statusCode,
        );
      }
    }

    if (response.statusCode == 401) {
      clearToken();
      throw ApiException(
        'Session expirée, merci de vous reconnecter.',
        response.statusCode,
      );
    }

    if (response.statusCode >= 400) {
      final message = body is Map && body['message'] != null
          ? body['message'] as String
          : 'Une erreur est survenue.';
      throw ApiException(
        message,
        response.statusCode,
        errors: body is Map ? body['errors'] : null,
      );
    }

    return body;
  }
}
