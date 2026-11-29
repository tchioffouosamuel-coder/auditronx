import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../../services/api_client.dart';
import '../../services/notes_api.dart';
import '../../theme.dart';

/// Grille de saisie d'un module pour un trimestre, en version téléphone.
///
/// Un élève par carte plutôt qu'un tableau : deux séquences de deux volets
/// ne tiennent pas en colonnes sur la largeur d'un écran. La note de chaque
/// séquence et la note trimestrielle se recalculent pendant la frappe.
///
/// Partagée par l'enseignant et par la direction ([NotesApi]) ; l'API refuse
/// à un enseignant un module qui ne lui est pas attribué.
class SaisieNotesScreen extends StatefulWidget {
  final NotesApi api;
  final NotesContexte contexte;
  final int classeModuleId;
  final String code;
  final String intitule;
  final String? classeLibelle;

  const SaisieNotesScreen({
    super.key,
    required this.api,
    required this.contexte,
    required this.classeModuleId,
    required this.code,
    required this.intitule,
    this.classeLibelle,
  });

  @override
  State<SaisieNotesScreen> createState() => _SaisieNotesScreenState();
}

class _SaisieNotesScreenState extends State<SaisieNotesScreen> {
  Map<String, dynamic>? _grille;
  List<Map<String, dynamic>> _lignes = [];
  final Map<String, TextEditingController> _champs = {};
  String? _erreur;
  bool _modifie = false;
  bool _busy = false;

  @override
  void initState() {
    super.initState();
    _charger();
  }

  @override
  void dispose() {
    for (final controleur in _champs.values) {
      controleur.dispose();
    }
    super.dispose();
  }

  Map<String, String> get _query => {
    ...widget.contexte.query,
    'classe_module_id': '${widget.classeModuleId}',
  };

  Future<void> _charger() async {
    setState(() => _erreur = null);
    try {
      final data = await widget.api.get('/notes', query: _query);
      _appliquer(data as Map<String, dynamic>);
    } on ApiException catch (e) {
      if (mounted) setState(() => _erreur = e.message);
    }
  }

  void _appliquer(Map<String, dynamic> data) {
    final lignes = (data['eleves'] as List)
        .map((e) => Map<String, dynamic>.from(e as Map))
        .toList();
    for (final ligne in lignes) {
      for (final champ in CalculNotes.champsSequences) {
        final controleur = _champs.putIfAbsent(
          '${ligne['inscription_id']}:$champ',
          TextEditingController.new,
        );
        final valeur = ligne[champ] as num?;
        controleur.text = valeur == null
            ? ''
            : CalculNotes.format(valeur).replaceAll('—', '');
      }
    }
    if (!mounted) return;
    setState(() {
      _grille = data;
      _lignes = lignes;
      _modifie = false;
    });
  }

  void _definir(Map<String, dynamic> ligne, String champ, String texte) {
    setState(() {
      ligne[champ] = CalculNotes.lire(texte);
      _modifie = true;
    });
  }

  /// Une ligne saisie par parts et non touchée repart par parts : l'envoyer
  /// par séquences — vides — la ferait effacer.
  Map<String, dynamic> _corps(Map<String, dynamic> ligne) {
    final parParts =
        !CalculNotes.aDesSequences(ligne) &&
        (ligne['moyenne_uea'] != null || ligne['note_integratrice'] != null);
    if (parParts) {
      return {
        'inscription_id': ligne['inscription_id'],
        'moyenne_uea': ligne['moyenne_uea'],
        'note_integratrice': ligne['note_integratrice'],
      };
    }
    return {
      'inscription_id': ligne['inscription_id'],
      for (final champ in CalculNotes.champsSequences) champ: ligne[champ],
    };
  }

  Future<void> _enregistrer() async {
    FocusScope.of(context).unfocus();
    setState(() => _busy = true);
    try {
      final data =
          await widget.api.put('/notes/bulk', {
                ...widget.contexte.query.map(
                  (k, v) => MapEntry(k, int.tryParse(v) ?? v),
                ),
                'classe_module_id': widget.classeModuleId,
                'notes': _lignes
                    .where((l) => l['verrouillee'] != true)
                    .map(_corps)
                    .toList(),
              })
              as Map<String, dynamic>;
      _appliquer(data);
      _message(
        '${data['bilan']?['enregistrees'] ?? 0} note(s) enregistrée(s).',
      );
    } on ApiException catch (e) {
      _message(_texteErreur(e));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _releve(bool vierge) async {
    setState(() => _busy = true);
    try {
      await widget.api.partagerReleve(
        contexte: widget.contexte,
        classeModuleId: widget.classeModuleId,
        code: widget.code,
        vierge: vierge,
      );
    } catch (e) {
      _message('$e');
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  String _texteErreur(ApiException e) {
    final erreurs = e.errors;
    if (erreurs is Map && erreurs.isNotEmpty) {
      return erreurs.values
          .expand((v) => v is List ? v : [v])
          .map((v) => '$v')
          .join(' ');
    }
    return e.message;
  }

  void _message(String texte) {
    if (!mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(texte)));
  }

  Future<bool> _confirmerSortie() async {
    if (!_modifie) return true;
    final quitter = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Notes non enregistrées'),
        content: const Text('Quitter sans enregistrer les modifications ?'),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context, false),
            child: const Text('Rester'),
          ),
          TextButton(
            onPressed: () => Navigator.pop(context, true),
            child: const Text('Quitter'),
          ),
        ],
      ),
    );
    return quitter ?? false;
  }

  @override
  Widget build(BuildContext context) {
    final bareme = _grille?['bareme'] as Map?;

    return PopScope(
      canPop: !_modifie,
      onPopInvokedWithResult: (didPop, _) async {
        if (didPop) return;
        final navigator = Navigator.of(context);
        if (await _confirmerSortie()) navigator.pop();
      },
      child: Scaffold(
        appBar: AppBar(
          title: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                '${widget.code} · ${widget.intitule}',
                overflow: TextOverflow.ellipsis,
              ),
              Text(
                [
                  ?widget.classeLibelle,
                  'Trimestre ${widget.contexte.trimestre}',
                ].join(' · '),
                style: const TextStyle(fontSize: 12, color: Colors.white70),
              ),
            ],
          ),
          actions: [
            PopupMenuButton<bool>(
              tooltip: 'Relevé de notes',
              icon: const Icon(Icons.picture_as_pdf_outlined),
              enabled: !_busy,
              onSelected: _releve,
              itemBuilder: (_) => const [
                PopupMenuItem(
                  value: true,
                  child: ListTile(
                    leading: Icon(Icons.print_outlined),
                    title: Text('Relevé vierge (à remplir)'),
                    contentPadding: EdgeInsets.zero,
                  ),
                ),
                PopupMenuItem(
                  value: false,
                  child: ListTile(
                    leading: Icon(Icons.download_outlined),
                    title: Text('Relevé rempli'),
                    contentPadding: EdgeInsets.zero,
                  ),
                ),
              ],
            ),
          ],
        ),
        floatingActionButton: _grille == null
            ? null
            : FloatingActionButton.extended(
                onPressed: _busy || !_modifie ? null : _enregistrer,
                backgroundColor: _modifie
                    ? AuditronColors.orange500
                    : AuditronColors.ink100,
                foregroundColor: _modifie
                    ? Colors.white
                    : AuditronColors.ink500,
                icon: _busy
                    ? const SizedBox(
                        width: 18,
                        height: 18,
                        child: CircularProgressIndicator(strokeWidth: 2),
                      )
                    : const Icon(Icons.save_outlined),
                label: Text(_modifie ? 'Enregistrer' : 'Enregistré'),
              ),
        body: _erreur != null
            ? _Message(texte: _erreur!, onRetry: _charger)
            : _grille == null
            ? const Center(child: CircularProgressIndicator())
            : RefreshIndicator(
                onRefresh: _charger,
                child: ListView(
                  padding: const EdgeInsets.fromLTRB(12, 12, 12, 96),
                  children: [
                    Text(
                      'Chaque séquence : UEA / ${bareme?['uea']} + intégratrice / ${bareme?['integratrice']}. '
                      'Note trimestrielle = moyenne des deux séquences. Seuil ${CalculNotes.format(bareme?['seuil_reussite'] as num?)} / 100.',
                      style: const TextStyle(
                        fontSize: 12,
                        color: AuditronColors.ink500,
                      ),
                    ),
                    const SizedBox(height: 8),
                    if (_lignes.isEmpty)
                      const _Message(
                        texte:
                            'Aucun élève inscrit dans cette classe pour l’année.',
                      ),
                    for (final (index, ligne) in _lignes.indexed)
                      _CarteEleve(
                        numero: index + 1,
                        ligne: ligne,
                        bareme: bareme ?? const {},
                        controleur: (champ) =>
                            _champs['${ligne['inscription_id']}:$champ']!,
                        onChanged: (champ, texte) =>
                            _definir(ligne, champ, texte),
                      ),
                  ],
                ),
              ),
      ),
    );
  }
}

class _CarteEleve extends StatelessWidget {
  final int numero;
  final Map<String, dynamic> ligne;
  final Map bareme;
  final TextEditingController Function(String champ) controleur;
  final void Function(String champ, String texte) onChanged;

  const _CarteEleve({
    required this.numero,
    required this.ligne,
    required this.bareme,
    required this.controleur,
    required this.onChanged,
  });

  @override
  Widget build(BuildContext context) {
    final seuil = (bareme['seuil_reussite'] as num?) ?? 70;
    final trimestre = CalculNotes.noteTrimestre(ligne);
    final verrouillee = ligne['verrouillee'] == true;
    final parParts =
        !CalculNotes.aDesSequences(ligne) && ligne['moyenne_uea'] != null;

    return Card(
      margin: const EdgeInsets.only(bottom: 8),
      child: Padding(
        padding: const EdgeInsets.fromLTRB(12, 10, 12, 12),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        '$numero. ${ligne['nom_complet'] ?? ''}',
                        style: const TextStyle(fontWeight: FontWeight.w600),
                      ),
                      Text(
                        [
                          '${ligne['matricule'] ?? ''}',
                          if (verrouillee) 'verrouillée',
                          if (parParts) 'saisie par parts',
                        ].join(' · '),
                        style: const TextStyle(
                          fontSize: 12,
                          color: AuditronColors.ink500,
                        ),
                      ),
                    ],
                  ),
                ),
                _Pastille(
                  libelle: 'Trim.',
                  note: trimestre,
                  rouge: trimestre != null && trimestre < seuil,
                  fort: true,
                ),
              ],
            ),
            const SizedBox(height: 8),
            for (final s in [1, 2])
              Padding(
                padding: const EdgeInsets.only(top: 6),
                child: Row(
                  children: [
                    SizedBox(
                      width: 52,
                      child: Text(
                        'Séq. $s',
                        style: const TextStyle(
                          fontSize: 13,
                          color: AuditronColors.ink700,
                        ),
                      ),
                    ),
                    Expanded(
                      child: _ChampNote(
                        controleur: controleur('seq${s}_uea'),
                        libelle: 'UEA /${bareme['uea'] ?? 60}',
                        maximum: (bareme['uea'] as num?) ?? 60,
                        actif: !verrouillee,
                        onChanged: (t) => onChanged('seq${s}_uea', t),
                      ),
                    ),
                    const SizedBox(width: 8),
                    Expanded(
                      child: _ChampNote(
                        controleur: controleur('seq${s}_integratrice'),
                        libelle: 'Intég. /${bareme['integratrice'] ?? 40}',
                        maximum: (bareme['integratrice'] as num?) ?? 40,
                        actif: !verrouillee,
                        onChanged: (t) => onChanged('seq${s}_integratrice', t),
                      ),
                    ),
                    const SizedBox(width: 8),
                    Builder(
                      builder: (context) {
                        final note = CalculNotes.noteSequence(
                          ligne['seq${s}_uea'] as num?,
                          ligne['seq${s}_integratrice'] as num?,
                        );
                        return _Pastille(
                          libelle: '/100',
                          note: note,
                          rouge: note != null && note < seuil,
                        );
                      },
                    ),
                  ],
                ),
              ),
          ],
        ),
      ),
    );
  }
}

class _ChampNote extends StatelessWidget {
  final TextEditingController controleur;
  final String libelle;
  final num maximum;
  final bool actif;
  final ValueChanged<String> onChanged;

  const _ChampNote({
    required this.controleur,
    required this.libelle,
    required this.maximum,
    required this.actif,
    required this.onChanged,
  });

  @override
  Widget build(BuildContext context) {
    final valeur = CalculNotes.lire(controleur.text);
    final horsBareme =
        controleur.text.trim().isNotEmpty &&
        (valeur == null || valeur < 0 || valeur > maximum);

    return TextField(
      controller: controleur,
      enabled: actif,
      keyboardType: const TextInputType.numberWithOptions(decimal: true),
      inputFormatters: [FilteringTextInputFormatter.allow(RegExp(r'[0-9.,]'))],
      textInputAction: TextInputAction.next,
      onChanged: onChanged,
      decoration: InputDecoration(
        isDense: true,
        labelText: libelle,
        errorText: horsBareme ? '0 à $maximum' : null,
        contentPadding: const EdgeInsets.symmetric(
          horizontal: 10,
          vertical: 10,
        ),
      ),
    );
  }
}

class _Pastille extends StatelessWidget {
  final String libelle;
  final double? note;
  final bool rouge;
  final bool fort;

  const _Pastille({
    required this.libelle,
    required this.note,
    this.rouge = false,
    this.fort = false,
  });

  @override
  Widget build(BuildContext context) {
    return Container(
      constraints: const BoxConstraints(minWidth: 56),
      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 6),
      decoration: BoxDecoration(
        color: fort ? AuditronColors.gold100 : AuditronColors.ink50,
        borderRadius: BorderRadius.circular(10),
        border: Border.all(color: AuditronColors.ink100),
      ),
      child: Column(
        children: [
          Text(
            CalculNotes.format(note),
            style: TextStyle(
              fontWeight: fort ? FontWeight.w800 : FontWeight.w600,
              fontSize: fort ? 16 : 14,
              color: rouge ? Colors.red.shade700 : AuditronColors.ink900,
            ),
          ),
          Text(
            libelle,
            style: const TextStyle(fontSize: 10, color: AuditronColors.ink500),
          ),
        ],
      ),
    );
  }
}

class _Message extends StatelessWidget {
  final String texte;
  final VoidCallback? onRetry;

  const _Message({required this.texte, this.onRetry});

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.all(24),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Text(texte, textAlign: TextAlign.center),
          if (onRetry != null) ...[
            const SizedBox(height: 12),
            OutlinedButton(onPressed: onRetry, child: const Text('Réessayer')),
          ],
        ],
      ),
    );
  }
}
