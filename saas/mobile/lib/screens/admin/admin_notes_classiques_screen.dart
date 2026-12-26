import 'dart:io';
import 'package:material_symbols_icons/symbols.dart';
import 'package:auditron_x_app/widgets/auditron_loader.dart';

import 'package:flutter/material.dart';
import 'package:path_provider/path_provider.dart';
import 'package:share_plus/share_plus.dart';

import '../../services/admin_api_client.dart';
import '../../services/api_client.dart';
import '../../services/offline/offline_cache.dart';
import '../../theme.dart';
import '../../widgets/admin/admin_field_spec.dart';
import '../../widgets/admin/admin_select_field.dart';
import '../../widgets/admin/entete_classe_imposee.dart';
import '../../widgets/auditron_app_bar.dart';

/// Saisie des notes de l'ancien système (classique) côté direction —
/// équivalent mobile de `NotesClassiquesPage.jsx` : avancement d'une classe
/// classique par matière et séquence, grille d'une matière (note /20), et
/// téléchargement des bulletins PDF.
class AdminNotesClassiquesScreen extends StatefulWidget {
  const AdminNotesClassiquesScreen({super.key, this.classeImposee, this.onRetour});

  /// Classe choisie en amont par l'aiguilleur (écran unifié).
  final Map<String, dynamic>? classeImposee;

  /// Retour à la liste des classes de l'aiguilleur (rendu inline).
  final VoidCallback? onRetour;

  @override
  State<AdminNotesClassiquesScreen> createState() => _AdminNotesClassiquesScreenState();
}

class _AdminNotesClassiquesScreenState extends State<AdminNotesClassiquesScreen> {
  List<Map<String, dynamic>> _classes = const [];
  List<String> _annees = const [];
  dynamic _classeId;
  int _trimestre = 1;
  int _sequence = 1;
  String _annee = '';
  int _nbSequences = 2;
  Future<Map<String, dynamic>>? _future;
  bool _busy = false;

  Map<String, String> get _query => {
    'classe_id': '$_classeId',
    'trimestre': '$_trimestre',
    if (_annee.isNotEmpty) 'annee': _annee,
  };

  @override
  void initState() {
    super.initState();
    final imposee = widget.classeImposee;
    if (imposee != null) {
      _classes = [imposee];
      _classeId = imposee['id'];
      _future = _charger();
    } else {
      _chargerClasses();
    }
    _chargerAnnees();
    _chargerBareme();
  }

  Future<void> _chargerClasses() async {
    try {
      final data = await OfflineCache.instance.readThrough(
        'admin_classes',
        () => AdminApiClient.instance.get('/classes'),
      );
      final liste = data is Map && data['data'] is List
          ? data['data'] as List
          : (data is List ? data : const []);
      final classiques = liste
          .whereType<Map>()
          .where((c) => c['systeme_notation'] == 'classique')
          .map((c) => Map<String, dynamic>.from(c))
          .toList();
      if (mounted) setState(() => _classes = classiques);
    } catch (_) {
      // Liste indisponible hors ligne : l'écran reste utilisable une fois en ligne.
    }
  }

  Future<void> _chargerAnnees() async {
    try {
      final data = await OfflineCache.instance.readThrough(
        'admin_eleves_annees',
        () => AdminApiClient.instance.get('/eleves/annees'),
      );
      final liste = data is Map && data['data'] is List
          ? data['data'] as List
          : (data is List ? data : const []);
      if (mounted) setState(() => _annees = liste.map((a) => '$a').toList());
    } catch (_) {}
  }

  Future<void> _chargerBareme() async {
    try {
      final data = await OfflineCache.instance.readThrough(
        'admin_bareme_classique',
        () => AdminApiClient.instance.get('/parametres/bareme-classique'),
      );
      if (data is Map && data['nombre_sequences'] != null && mounted) {
        setState(() => _nbSequences = (data['nombre_sequences'] as num).toInt());
      }
    } catch (_) {}
  }

  Future<Map<String, dynamic>> _charger() async {
    final data = await AdminApiClient.instance.get('/notes-classiques/avancement', query: _query);
    final map = Map<String, dynamic>.from(data as Map);
    if ((map['nombre_sequences'] as num?) != null) {
      _nbSequences = (map['nombre_sequences'] as num).toInt();
      if (_sequence > _nbSequences) _sequence = 1;
    }
    return map;
  }

  void _recharger() {
    setState(() => _future = _classeId == null ? null : _charger());
  }

  Future<void> _ouvrir(Map matiere, Map? classe) async {
    await Navigator.of(context).push(
      MaterialPageRoute(
        builder: (_) => _GrilleMatiereScreen(
          query: _query,
          trimestre: _trimestre,
          sequence: _sequence,
          matiere: Map<String, dynamic>.from(matiere),
          classeLibelle: classe?['code'] as String?,
        ),
      ),
    );
    _recharger();
  }

  Future<void> _telechargerBulletins(String periode) async {
    setState(() => _busy = true);
    try {
      final bytes = await AdminApiClient.instance.getBytes(
        '/bulletins-classiques/classe/$_classeId/pdf',
        query: {'periode': periode, if (_annee.isNotEmpty) 'annee': _annee},
      );
      final directory = await getTemporaryDirectory();
      final file = File('${directory.path}/bulletins-$_classeId-$periode.pdf');
      await file.writeAsBytes(bytes, flush: true);
      await Share.shareXFiles([XFile(file.path)]);
    } on ApiException catch (e) {
      _signaler(e.message);
    } catch (_) {
      _signaler('Le téléchargement des bulletins a échoué.');
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  void _signaler(String message) {
    if (!mounted) return;
    ScaffoldMessenger.of(context)
      ..hideCurrentSnackBar()
      ..showSnackBar(SnackBar(content: Text(message)));
  }

  @override
  Widget build(BuildContext context) {
    return ListView(
      padding: const EdgeInsets.all(16),
      children: [
        if (widget.classeImposee != null)
          EnteteClasseImposee(classe: widget.classeImposee!, onRetour: widget.onRetour)
        else if (_classes.isEmpty)
          const Card(
            child: Padding(
              padding: EdgeInsets.all(16),
              child: Text(
                'Aucune classe en système classique. Basculez une classe en « classique » '
                'dans la configuration pour y saisir des notes.',
              ),
            ),
          )
        else
          AdminSearchableSelect(
            label: 'Classe',
            value: _classeId,
            options: [
              for (final c in _classes) AdminFieldOption(c['id'], '${c['code']} · ${c['nom']}'),
            ],
            onChanged: (v) {
              _classeId = v;
              _recharger();
            },
          ),
        const SizedBox(height: 12),
        SegmentedButton<int>(
          segments: const [
            ButtonSegment(value: 1, label: Text('Trim. 1')),
            ButtonSegment(value: 2, label: Text('Trim. 2')),
            ButtonSegment(value: 3, label: Text('Trim. 3')),
          ],
          selected: {_trimestre},
          showSelectedIcon: false,
          onSelectionChanged: (s) {
            _trimestre = s.first;
            _recharger();
          },
        ),
        const SizedBox(height: 12),
        SegmentedButton<int>(
          segments: [
            for (var s = 1; s <= _nbSequences; s++)
              ButtonSegment(value: s, label: Text('Séq. $s')),
          ],
          selected: {_sequence},
          showSelectedIcon: false,
          onSelectionChanged: (s) => setState(() => _sequence = s.first),
        ),
        const SizedBox(height: 12),
        AdminSearchableSelect(
          label: 'Année',
          value: _annee,
          options: [
            const AdminFieldOption('', 'En cours'),
            for (final a in _annees) AdminFieldOption(a, a),
          ],
          onChanged: (v) {
            _annee = v == null ? '' : '$v';
            _recharger();
          },
        ),
        const SizedBox(height: 12),
        if (_future == null)
          const Card(
            child: Padding(
              padding: EdgeInsets.all(20),
              child: Text('Choisissez une classe pour commencer.'),
            ),
          )
        else
          FutureBuilder<Map<String, dynamic>>(
            future: _future,
            builder: (context, snapshot) {
              if (snapshot.connectionState != ConnectionState.done) {
                return const Padding(
                  padding: EdgeInsets.all(24),
                  child: Center(child: AuditronLoaderLogo(height: 64)),
                );
              }
              if (snapshot.hasError) {
                return Card(
                  child: ListTile(
                    title: Text(
                      snapshot.error is ApiException
                          ? (snapshot.error as ApiException).message
                          : 'Chargement impossible.',
                    ),
                    trailing: IconButton(icon: const Icon(Symbols.refresh_rounded), onPressed: _recharger),
                  ),
                );
              }
              final data = snapshot.data!;
              final matieres = (data['matieres'] as List).cast<Map>();
              return Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Text(
                    'Effectif ${data['effectif']} · '
                    '${data['matieres_completes']} / ${matieres.length} matière(s) complète(s)'
                    '${data['prete'] == true ? ' · prête' : ''}',
                    style: const TextStyle(color: AuditronColors.ink700),
                  ),
                  if (data['trimestre_ouvert'] == false)
                    const Padding(
                      padding: EdgeInsets.only(top: 4),
                      child: Text(
                        'Trimestre fermé — la Direction peut encore corriger.',
                        style: TextStyle(color: AuditronColors.orange700),
                      ),
                    ),
                  const SizedBox(height: 8),
                  Wrap(
                    spacing: 8,
                    children: [
                      OutlinedButton.icon(
                        onPressed: _busy ? null : () => _telechargerBulletins('$_trimestre'),
                        icon: const Icon(Symbols.picture_as_pdf_rounded, size: 18),
                        label: Text('Bulletins T$_trimestre'),
                      ),
                      OutlinedButton.icon(
                        onPressed: _busy ? null : () => _telechargerBulletins('annuel'),
                        icon: const Icon(Symbols.picture_as_pdf_rounded, size: 18),
                        label: const Text('Bulletins annuels'),
                      ),
                    ],
                  ),
                  const SizedBox(height: 8),
                  if (matieres.isEmpty)
                    const Card(
                      child: Padding(
                        padding: EdgeInsets.all(20),
                        child: Text(
                          'Aucune matière attribuée à cette classe. Renseignez ses matières '
                          '(coefficients et enseignants) depuis la fiche de la classe.',
                        ),
                      ),
                    ),
                  for (final matiere in matieres)
                    Card(
                      margin: const EdgeInsets.only(bottom: 8),
                      child: ListTile(
                        onTap: () => _ouvrir(matiere, data['classe'] as Map?),
                        title: Text('${matiere['code']} · ${matiere['nom']}'),
                        subtitle: Text(
                          'Coef ${matiere['coefficient']} · '
                          '${matiere['enseignant'] ?? 'non attribué'} · '
                          '${_resumeSequences(matiere)}',
                        ),
                        trailing: const Icon(Symbols.chevron_right_rounded),
                      ),
                    ),
                ],
              );
            },
          ),
      ],
    );
  }

  String _resumeSequences(Map matiere) {
    final seqs = (matiere['par_sequence'] as List? ?? const []);
    return seqs
        .map((s) => 'S${s['sequence']} ${s['saisies']}/${s['attendus']}')
        .join(' · ');
  }
}

/// Grille d'une matière pour une séquence : une note /20 par élève et une
/// appréciation facultative, enregistrées en un envoi.
class _GrilleMatiereScreen extends StatefulWidget {
  final Map<String, String> query;
  final int trimestre;
  final int sequence;
  final Map<String, dynamic> matiere;
  final String? classeLibelle;

  const _GrilleMatiereScreen({
    required this.query,
    required this.trimestre,
    required this.sequence,
    required this.matiere,
    this.classeLibelle,
  });

  @override
  State<_GrilleMatiereScreen> createState() => _GrilleMatiereScreenState();
}

class _GrilleMatiereScreenState extends State<_GrilleMatiereScreen> {
  List<Map<String, dynamic>> _lignes = [];
  double _noteMaximale = 20;
  bool _modifie = false;
  bool _busy = false;
  String? _erreur;

  Map<String, String> get _query => {
    ...widget.query,
    'sequence': '${widget.sequence}',
  };

  @override
  void initState() {
    super.initState();
    _charger();
  }

  Future<void> _charger() async {
    setState(() => _erreur = null);
    try {
      final data = await AdminApiClient.instance.get(
        '/notes-classiques',
        query: {..._query, 'classe_discipline_id': '${widget.matiere['classe_discipline_id']}'},
      );
      if (!mounted) return;
      final map = Map<String, dynamic>.from(data as Map);
      setState(() {
        _lignes = (map['eleves'] as List? ?? const [])
            .whereType<Map>()
            .map((e) => Map<String, dynamic>.from(e))
            .toList();
        _noteMaximale = ((map['bareme']?['note_maximale']) as num?)?.toDouble() ?? 20;
        _modifie = false;
      });
    } on ApiException catch (e) {
      if (mounted) setState(() => _erreur = e.message);
    }
  }

  void _definir(dynamic inscriptionId, String champ, dynamic valeur) {
    setState(() {
      for (final l in _lignes) {
        if (l['inscription_id'] == inscriptionId) l[champ] = valeur;
      }
      _modifie = true;
    });
  }

  Future<void> _enregistrer() async {
    setState(() => _busy = true);
    try {
      final data = await AdminApiClient.instance.put(
        '/notes-classiques/bulk?${Uri(queryParameters: _query).query}',
        {
          'classe_discipline_id': widget.matiere['classe_discipline_id'],
          'notes': [
            for (final l in _lignes)
              {
                'inscription_id': l['inscription_id'],
                'note': l['note'],
                'appreciation': l['appreciation'],
              },
          ],
        },
      );
      if (!mounted) return;
      final map = Map<String, dynamic>.from(data as Map);
      setState(() {
        _lignes = (map['eleves'] as List? ?? const [])
            .whereType<Map>()
            .map((e) => Map<String, dynamic>.from(e))
            .toList();
        _modifie = false;
      });
      final bilan = map['bilan'] is Map ? map['bilan'] as Map : null;
      _signaler(
        '${bilan?['enregistrees'] ?? 0} note(s) enregistrée(s), ${bilan?['effacees'] ?? 0} effacée(s).',
        succes: true,
      );
    } on ApiException catch (e) {
      _signaler(e.message);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  void _signaler(String message, {bool succes = false}) {
    if (!mounted) return;
    ScaffoldMessenger.of(context)
      ..hideCurrentSnackBar()
      ..showSnackBar(
        SnackBar(
          content: Text(message),
          backgroundColor: succes ? AuditronColors.brand700 : null,
        ),
      );
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: buildAuditronAppBar(
        context,
        title: '${widget.matiere['code']} · ${widget.matiere['nom']}',
        subtitle: 'Trim. ${widget.trimestre} · Séq. ${widget.sequence} · /${_noteMaximale.toInt()}',
      ),
      floatingActionButton: FloatingActionButton.extended(
        onPressed: _busy || !_modifie ? null : _enregistrer,
        icon: const Icon(Symbols.save_rounded),
        label: Text(_busy ? 'Enregistrement…' : 'Enregistrer'),
        backgroundColor: _busy || !_modifie ? AuditronColors.ink500 : null,
      ),
      body: _erreur != null
          ? ListView(children: [Padding(padding: const EdgeInsets.all(24), child: Text(_erreur!))])
          : _lignes.isEmpty
          ? const Center(child: AuditronLoaderLogo(height: 64))
          : ListView.separated(
              padding: const EdgeInsets.fromLTRB(12, 12, 12, 96),
              itemCount: _lignes.length,
              separatorBuilder: (_, _) => const Divider(height: 1),
              itemBuilder: (context, i) => _LigneNote(
                ligne: _lignes[i],
                noteMaximale: _noteMaximale,
                onChanged: (champ, valeur) => _definir(_lignes[i]['inscription_id'], champ, valeur),
              ),
            ),
    );
  }
}

class _LigneNote extends StatefulWidget {
  final Map<String, dynamic> ligne;
  final double noteMaximale;
  final void Function(String champ, dynamic valeur) onChanged;

  const _LigneNote({required this.ligne, required this.noteMaximale, required this.onChanged});

  @override
  State<_LigneNote> createState() => _LigneNoteState();
}

class _LigneNoteState extends State<_LigneNote> {
  late final TextEditingController _note = TextEditingController(
    text: widget.ligne['note']?.toString() ?? '',
  );
  late final TextEditingController _appr = TextEditingController(
    text: widget.ligne['appreciation']?.toString() ?? '',
  );

  @override
  void dispose() {
    _note.dispose();
    _appr.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final verrouillee = widget.ligne['verrouillee'] == true;

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 8),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            '${widget.ligne['nom_complet']}${verrouillee ? '  🔒' : ''}',
            style: const TextStyle(fontWeight: FontWeight.w600),
          ),
          const SizedBox(height: 4),
          Row(
            children: [
              SizedBox(
                width: 110,
                child: TextField(
                  controller: _note,
                  enabled: !verrouillee,
                  keyboardType: const TextInputType.numberWithOptions(decimal: true),
                  decoration: InputDecoration(
                    labelText: 'Note /${widget.noteMaximale.toInt()}',
                    isDense: true,
                  ),
                  onChanged: (v) {
                    final t = v.trim().replaceAll(',', '.');
                    widget.onChanged('note', t.isEmpty ? null : num.tryParse(t));
                  },
                ),
              ),
              const SizedBox(width: 8),
              Expanded(
                child: TextField(
                  controller: _appr,
                  enabled: !verrouillee,
                  decoration: const InputDecoration(labelText: 'Appréciation', isDense: true),
                  onChanged: (v) => widget.onChanged('appreciation', v.trim().isEmpty ? null : v.trim()),
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }
}
