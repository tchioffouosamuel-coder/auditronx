import 'dart:io';

import 'package:path_provider/path_provider.dart';
import 'package:share_plus/share_plus.dart';

import 'admin_api_client.dart';
import 'api_client.dart';

typedef NotesGet =
    Future<dynamic> Function(String path, {Map<String, String>? query});
typedef NotesPut =
    Future<dynamic> Function(String path, Map<String, dynamic> body);
typedef NotesGetBytes =
    Future<List<int>> Function(String path, {Map<String, String>? query});

/// Accès aux notes (§bulletins APC) pour les deux espaces de l'app.
///
/// Les écrans de saisie sont les mêmes pour l'enseignant et pour la
/// direction : seul change le client — et donc le jeton — qui parle à l'API.
/// C'est l'API qui applique le périmètre (un enseignant ne voit que les
/// modules qui lui sont attribués), l'écran n'a rien à filtrer.
class NotesApi {
  final NotesGet get;
  final NotesPut put;
  final NotesGetBytes getBytes;

  const NotesApi({
    required this.get,
    required this.put,
    required this.getBytes,
  });

  static NotesApi get enseignant => NotesApi(
    get: ApiClient.instance.get,
    put: ApiClient.instance.put,
    getBytes: ApiClient.instance.getBytes,
  );

  static NotesApi get direction => NotesApi(
    get: AdminApiClient.instance.get,
    put: AdminApiClient.instance.put,
    getBytes: AdminApiClient.instance.getBytes,
  );

  /// Télécharge le classeur de saisie pré-rempli et ouvre la feuille de
  /// partage. C'est la voie hors ligne : on remplit le classeur sur un poste
  /// sans réseau, puis on le réimporte depuis l'écran de direction — le
  /// réimport écrit sur toute la classe d'un coup, l'API le réserve au
  /// backoffice.
  Future<void> partagerClasseur(NotesContexte contexte) async {
    final bytes = await getBytes(
      '/notes/classeur/export',
      query: contexte.query,
    );
    final directory = await getTemporaryDirectory();
    final file = File('${directory.path}/notes-T${contexte.trimestre}.xlsx');
    await file.writeAsBytes(bytes, flush: true);
    await Share.shareXFiles([XFile(file.path)]);
  }

  /// Télécharge le relevé de notes trimestriel (vierge ou rempli) et ouvre
  /// la feuille de partage : l'enseignant l'imprime, l'enregistre ou
  /// l'envoie d'ici.
  Future<void> partagerReleve({
    required NotesContexte contexte,
    int? classeModuleId,
    String? code,
    required bool vierge,
  }) async {
    final bytes = await getBytes(
      '/notes/releve',
      query: {
        ...contexte.query,
        if (classeModuleId != null) 'classe_module_id': '$classeModuleId',
        if (vierge) 'vierge': '1',
      },
    );
    final directory = await getTemporaryDirectory();
    final nom = [
      vierge ? 'releve-vierge' : 'releve-notes',
      ?code,
      'T${contexte.trimestre}',
    ].join('-').replaceAll(RegExp(r'[^A-Za-z0-9_-]'), '_');
    final file = File('${directory.path}/$nom.pdf');
    await file.writeAsBytes(bytes, flush: true);
    await Share.shareXFiles([XFile(file.path)]);
  }
}

/// Une classe, un trimestre, une année : ce qui situe une grille de notes.
class NotesContexte {
  final int classeId;
  final int trimestre;
  final String? annee;

  const NotesContexte({
    required this.classeId,
    required this.trimestre,
    this.annee,
  });

  Map<String, String> get query => {
    'classe_id': '$classeId',
    'trimestre': '$trimestre',
    if (annee != null && annee!.isNotEmpty) 'annee': annee!,
  };
}

/// Calculs d'affichage, mêmes règles que `BaremeApc` côté serveur. Le
/// chiffre qui fait foi reste celui que l'API renvoie après enregistrement.
class CalculNotes {
  /// Les deux évaluations d'un trimestre : les cases saisies de la grille.
  static const champsEvaluations = ['moyenne_uea', 'note_integratrice'];

  static double _arrondir(double note) => (note * 10).roundToDouble() / 10;

  /// Note sur 100 du trimestre : la somme de ses deux évaluations, ou `null`
  /// tant qu'il en manque une — une épreuve absente ne vaut pas zéro.
  static double? noteTrimestre(Map<String, dynamic> ligne) {
    final uea = ligne['moyenne_uea'] as num?;
    final integratrice = ligne['note_integratrice'] as num?;
    if (uea == null || integratrice == null) return null;
    return _arrondir(uea.toDouble() + integratrice.toDouble());
  }

  /// « 87 », « 86,5 » : la virgule décimale du bulletin, sans zéro inutile.
  static String format(num? note) {
    if (note == null) return '—';
    final texte = note == note.roundToDouble()
        ? note.toInt().toString()
        : note.toStringAsFixed(2).replaceAll(RegExp(r'0+$'), '');
    return texte.replaceAll('.', ',');
  }

  /// Saisie clavier → nombre : virgule acceptée, vide = `null`.
  static num? lire(String texte) {
    final propre = texte.trim().replaceAll(',', '.');
    if (propre.isEmpty) return null;
    return num.tryParse(propre);
  }
}
