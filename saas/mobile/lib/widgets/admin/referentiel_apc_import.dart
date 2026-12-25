import 'dart:io';
import 'package:material_symbols_icons/symbols.dart';

import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';
import 'package:path_provider/path_provider.dart';
import 'package:share_plus/share_plus.dart';

import '../../services/admin_api_client.dart';
import '../../services/api_client.dart';
import '../../theme.dart';

/// Import du classeur d'organisation pédagogique (référentiel APC) —
/// équivalent mobile de `ReferentielApcImport.jsx`.
///
/// Distinct de `SpreadsheetActionsBar`, pour deux raisons de fond :
///
/// 1. **Un aperçu précède l'écriture.** Un classeur réécrit le référentiel de
///    filières entières ; le découvrir après coup coûte cher. L'écran lit
///    d'abord, montre ce qu'il a compris, et n'enregistre que sur
///    confirmation.
/// 2. **Les anomalies ne sont pas toutes des erreurs.** Ce qui bloque une
///    ligne et ce qui mérite seulement un coup d'œil sont montrés séparément.
///
/// Sur mobile, la tuile ouvre une feuille modale plutôt qu'un panneau
/// dépliant : le diagnostic d'un vrai classeur fait plusieurs écrans de haut,
/// et il lui faut sa propre surface défilante.
class ReferentielApcImport extends StatelessWidget {
  final VoidCallback onImported;

  const ReferentielApcImport({super.key, required this.onImported});

  @override
  Widget build(BuildContext context) {
    return Card(
      margin: const EdgeInsets.fromLTRB(16, 8, 16, 8),
      child: ListTile(
        leading: const Icon(
          Symbols.upload_file_rounded,
          color: AuditronColors.brand700,
        ),
        title: const Text('Importer le référentiel APC'),
        subtitle: const Text('Classeur de l’organisation pédagogique'),
        trailing: const Icon(Symbols.chevron_right_rounded),
        onTap: () => showModalBottomSheet<void>(
          context: context,
          isScrollControlled: true,
          showDragHandle: true,
          builder: (_) => _PanneauImport(onImported: onImported),
        ),
      ),
    );
  }
}

class _PanneauImport extends StatefulWidget {
  final VoidCallback onImported;

  const _PanneauImport({required this.onImported});

  @override
  State<_PanneauImport> createState() => _PanneauImportState();
}

class _PanneauImportState extends State<_PanneauImport> {
  final _niveauController = TextEditingController();
  PlatformFile? _fichier;
  Map<String, dynamic>? _resultat;
  bool _busy = false;

  @override
  void dispose() {
    _niveauController.dispose();
    super.dispose();
  }

  Future<void> _telecharger(String action, String nom) async {
    setState(() => _busy = true);
    try {
      final bytes = await AdminApiClient.instance.getBytes(
        '/spreadsheet/referentiel/$action',
      );
      final dir = await getTemporaryDirectory();
      final file = File('${dir.path}/$nom');
      await file.writeAsBytes(bytes, flush: true);
      await Share.shareXFiles([XFile(file.path)]);
    } on ApiException catch (e) {
      if (mounted) setState(() => _resultat = {'erreur': e.message});
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _choisir() async {
    final result = await FilePicker.platform.pickFiles(
      type: FileType.custom,
      allowedExtensions: const ['xlsx', 'xls', 'csv'],
      withData: true,
    );
    final picked = result?.files.single;
    if (picked?.bytes == null) return;
    setState(() {
      _fichier = picked;
      _resultat = null;
    });
  }

  Future<void> _envoyer({required bool apercu}) async {
    final fichier = _fichier;
    if (fichier?.bytes == null) return;

    setState(() => _busy = true);
    try {
      final niveau = _niveauController.text.trim();
      final response = await AdminApiClient.instance.sendMultipart(
        '/spreadsheet/referentiel/import',
        fileField: 'file',
        fileBytes: fichier!.bytes!,
        filename: fichier.name,
        fields: {
          if (niveau.isNotEmpty) 'niveau': niveau,
          if (apercu) 'apercu': '1',
        },
      );
      if (!mounted) return;
      setState(() {
        _resultat = response is Map
            ? Map<String, dynamic>.from(response)
            : {'erreur': 'Réponse illisible du serveur.'};
      });
      if (!apercu) {
        setState(() => _fichier = null);
        widget.onImported();
      }
    } on ApiException catch (e) {
      if (mounted) setState(() => _resultat = {'erreur': e.message});
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return DraggableScrollableSheet(
      expand: false,
      initialChildSize: 0.75,
      maxChildSize: 0.95,
      builder: (context, scrollController) => ListView(
        controller: scrollController,
        padding: EdgeInsets.fromLTRB(
          16,
          0,
          16,
          MediaQuery.of(context).viewInsets.bottom + 24,
        ),
        children: [
          Text(
            'Importer le référentiel APC',
            style: Theme.of(context).textTheme.titleLarge,
          ),
          const SizedBox(height: 8),
          const Text(
            'Un onglet par spécialité, les modules rangés dans la colonne de '
            'leur bloc, le volume horaire et le crédit en regard — une colonne '
            '« CRÉDIT » est lue si l’onglet en porte une, sinon les crédits '
            'restent à saisir. Le niveau est lu dans la ligne « TOTAL … (h) » '
            'de chaque onglet ; le champ ci-dessous ne sert qu’aux classeurs '
            'qui n’en portent pas. Rien n’est supprimé : un module absent du '
            'fichier reste en place.',
            style: TextStyle(fontSize: 12, color: AuditronColors.ink500),
          ),
          const SizedBox(height: 12),
          TextField(
            controller: _niveauController,
            decoration: const InputDecoration(
              labelText: 'Niveau (si absent du classeur)',
              isDense: true,
            ),
          ),
          const SizedBox(height: 12),
          Wrap(
            spacing: 8,
            runSpacing: 8,
            children: [
              OutlinedButton.icon(
                onPressed: _busy
                    ? null
                    : () => _telecharger(
                        'template',
                        'referentiel-apc-modele.xlsx',
                      ),
                icon: const Icon(Symbols.description_rounded, size: 18),
                label: const Text('Modèle'),
              ),
              OutlinedButton.icon(
                onPressed: _busy
                    ? null
                    : () =>
                          _telecharger('export', 'referentiel-apc-export.xlsx'),
                icon: const Icon(Symbols.file_download_rounded, size: 18),
                label: const Text('Exporter'),
              ),
              OutlinedButton.icon(
                onPressed: _busy ? null : _choisir,
                icon: const Icon(Symbols.attach_file_rounded, size: 18),
                label: Text(
                  _fichier == null
                      ? 'Choisir un classeur'
                      : 'Fichier : ${_fichier!.name}',
                ),
              ),
              OutlinedButton.icon(
                onPressed: _busy || _fichier == null
                    ? null
                    : () => _envoyer(apercu: true),
                icon: const Icon(Symbols.visibility_rounded, size: 18),
                label: const Text('Analyser'),
              ),
              FilledButton.icon(
                onPressed: _busy || _fichier == null
                    ? null
                    : () => _envoyer(apercu: false),
                icon: const Icon(Symbols.save_alt_rounded, size: 18),
                label: const Text('Importer'),
              ),
            ],
          ),
          if (_busy)
            const Padding(
              padding: EdgeInsets.only(top: 12),
              child: LinearProgressIndicator(),
            ),
          if (_resultat != null)
            Padding(
              padding: const EdgeInsets.only(top: 12),
              child: _Diagnostic(resultat: _resultat!),
            ),
        ],
      ),
    );
  }
}

/// Ce que le serveur a compris du classeur : bilan par onglet, écarts avec
/// l'onglet « Contrôle », lignes rejetées et points à vérifier.
class _Diagnostic extends StatelessWidget {
  final Map<String, dynamic> resultat;

  const _Diagnostic({required this.resultat});

  static Widget _bloc({
    required Color fond,
    required Color texte,
    required List<Widget> enfants,
  }) => Container(
    width: double.infinity,
    margin: const EdgeInsets.only(bottom: 8),
    padding: const EdgeInsets.all(12),
    decoration: BoxDecoration(
      color: fond,
      borderRadius: BorderRadius.circular(10),
    ),
    child: DefaultTextStyle.merge(
      style: TextStyle(fontSize: 12, color: texte),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: enfants,
      ),
    ),
  );

  @override
  Widget build(BuildContext context) {
    if (resultat['erreur'] != null) {
      return _bloc(
        fond: const Color(0xFFFEE2E2),
        texte: const Color(0xFFB91C1C),
        enfants: [Text('${resultat['erreur']}')],
      );
    }

    final applique = resultat['applique'] == true;
    final bilan = resultat['bilan'] is Map ? resultat['bilan'] as Map : null;
    final specialites = resultat['specialites'] is List
        ? (resultat['specialites'] as List).whereType<Map>().toList()
        : const <Map>[];
    final controles = resultat['controles'] is List
        ? (resultat['controles'] as List)
              .whereType<Map>()
              .where((c) => c['ecart'] != null && (c['ecart'] as num) != 0)
              .toList()
        : const <Map>[];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        _bloc(
          fond: AuditronColors.brand50,
          texte: AuditronColors.brand800,
          enfants: [
            Text(
              applique
                  ? '${bilan?['modules_crees'] ?? 0} module(s) créé(s), '
                        '${bilan?['modules_mis_a_jour'] ?? 0} mis à jour.'
                  : 'Aperçu — rien n’a encore été enregistré.',
              style: const TextStyle(fontWeight: FontWeight.w600),
            ),
            const SizedBox(height: 4),
            if (specialites.isEmpty)
              const Text('Aucune spécialité lisible dans ce classeur.')
            else
              for (final s in specialites)
                Padding(
                  padding: const EdgeInsets.only(top: 4),
                  child: Text(
                    '${s['code']} · ${s['niveau'] ?? '—'} — '
                    '${s['modules'] ?? 0} module(s), '
                    '${s['total_volume_horaire'] ?? 0} h'
                    '${(s['codes_fabriques'] ?? 0) != 0 ? ' · ${s['codes_fabriques']} code(s) fabriqué(s)' : ''}'
                    '${(s['volumes_horaires_manquants'] ?? 0) != 0 ? ' · ${s['volumes_horaires_manquants']} VH à compléter' : ''}'
                    '${(s['credits_manquants'] ?? 0) != 0 ? ' · ${s['credits_manquants']} crédit(s) à compléter' : ''}',
                  ),
                ),
          ],
        ),
        if (controles.isNotEmpty)
          _bloc(
            fond: AuditronColors.gold100,
            texte: const Color(0xFF92400E),
            enfants: [
              const Text(
                'Écarts avec l’onglet « Contrôle »',
                style: TextStyle(fontWeight: FontWeight.w600),
              ),
              for (final c in controles)
                Text(
                  '${c['specialite']} : ${c['total_calcule']} h dans les lignes, '
                  '${c['total_annonce']} h annoncées '
                  '(${(c['ecart'] as num) > 0 ? '+' : ''}${c['ecart']} h)',
                ),
            ],
          ),
        _Lignes(
          titre: 'ligne(s) rejetée(s)',
          entrees: resultat['erreurs'],
          champ: 'erreur',
          erreur: true,
        ),
        _Lignes(
          titre: 'point(s) à vérifier',
          entrees: resultat['avertissements'],
          champ: 'avertissement',
          erreur: false,
        ),
      ],
    );
  }
}

/// Les lignes signalées, onglet et numéro de ligne en tête : c'est ainsi
/// qu'on les retrouve dans le classeur pour les corriger.
class _Lignes extends StatelessWidget {
  final String titre;
  final dynamic entrees;
  final String champ;
  final bool erreur;

  const _Lignes({
    required this.titre,
    required this.entrees,
    required this.champ,
    required this.erreur,
  });

  @override
  Widget build(BuildContext context) {
    final liste = entrees is List
        ? (entrees as List).whereType<Map>().toList()
        : const <Map>[];
    if (liste.isEmpty) return const SizedBox.shrink();

    final couleur = erreur ? const Color(0xFFB91C1C) : const Color(0xFF92400E);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Padding(
          padding: const EdgeInsets.symmetric(vertical: 4),
          child: Text(
            '${liste.length} $titre',
            style: TextStyle(
              fontSize: 12,
              fontWeight: FontWeight.w600,
              color: couleur,
            ),
          ),
        ),
        for (final entree in liste)
          Container(
            width: double.infinity,
            margin: const EdgeInsets.only(bottom: 6),
            padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 8),
            decoration: BoxDecoration(
              color: Colors.white,
              border: Border.all(color: AuditronColors.ink100),
              borderRadius: BorderRadius.circular(8),
            ),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  'Onglet ${entree['feuille']} · Ligne ${entree['ligne']}',
                  style: const TextStyle(
                    fontSize: 10,
                    fontWeight: FontWeight.w600,
                    color: AuditronColors.ink500,
                  ),
                ),
                Text(
                  '${entree[champ]}',
                  style: TextStyle(fontSize: 12, color: couleur),
                ),
              ],
            ),
          ),
      ],
    );
  }
}
