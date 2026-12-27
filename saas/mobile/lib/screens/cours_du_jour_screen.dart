import 'package:flutter/material.dart';
import 'package:material_symbols_icons/symbols.dart';
import 'package:auditron_x_app/widgets/auditron_loader.dart';
import '../services/api_client.dart';
import '../services/offline/offline_cache.dart';
import '../services/offline/pending_action.dart';
import '../services/offline/pending_actions_queue.dart';
import '../services/offline/sync_engine.dart';

class CoursDuJourScreen extends StatefulWidget {
  const CoursDuJourScreen({super.key});

  @override
  State<CoursDuJourScreen> createState() => _CoursDuJourScreenState();
}

class _CoursDuJourScreenState extends State<CoursDuJourScreen> {
  static const _cacheKey = 'teacher_courses_today';
  late Future<Map<String, dynamic>> _future;

  @override
  void initState() {
    super.initState();
    _future = _load();
  }

  Future<Map<String, dynamic>> _load() async {
    final data = await OfflineCache.instance.readThrough(
      _cacheKey,
      () => ApiClient.instance.get('/mes-cours-du-jour'),
    );
    return Map<String, dynamic>.from(data as Map);
  }

  Future<void> _refresh() async {
    setState(() => _future = _load());
    await _future;
  }

  Future<void> _toggle(
    Map<String, dynamic> cours,
    Map<String, dynamic> lecon,
  ) async {
    final faite = lecon['faite'] == true;
    setState(() => lecon['faite'] = !faite);
    await _cacheLessonState(cours, lecon, !faite);

    try {
      await ApiClient.instance.post('/mes-cours-du-jour/lecon-toggle', {
        'emploi_du_temps_id': cours['emploi_du_temps_id'],
        'progression_lecon_id': lecon['id'],
        'date': DateTime.now().toIso8601String().substring(0, 10),
      });
    } on ApiException catch (e) {
      if (e.statusCode == 0) {
        await PendingActionsQueue.instance.enqueue(
          authMode: AuthMode.teacher,
          path: '/mes-cours-du-jour/lecon-toggle',
          body: {
            'emploi_du_temps_id': cours['emploi_du_temps_id'],
            'progression_lecon_id': lecon['id'],
            'date': DateTime.now().toIso8601String().substring(0, 10),
          },
          label: 'Mettre à jour une leçon du jour',
        );
        await SyncEngine.instance.notifyEnqueued();
        return;
      }
      if (mounted) setState(() => lecon['faite'] = faite);
      await _cacheLessonState(cours, lecon, faite);
      rethrow;
    }
  }

  Future<void> _cacheLessonState(
    Map<String, dynamic> cours,
    Map<String, dynamic> lecon,
    bool faite,
  ) async {
    final cached = await OfflineCache.instance.read(_cacheKey);
    if (cached is! Map) return;

    final data = Map<String, dynamic>.from(cached);
    final coursList = data['cours'];
    if (coursList is! List) return;

    for (final rawCours in coursList) {
      if (rawCours is! Map) continue;
      if (rawCours['emploi_du_temps_id'] != cours['emploi_du_temps_id']) {
        continue;
      }
      final lecons = rawCours['lecons'];
      if (lecons is! List) continue;
      for (final rawLecon in lecons) {
        if (rawLecon is Map && rawLecon['id'] == lecon['id']) {
          rawLecon['faite'] = faite;
        }
      }
    }

    await OfflineCache.instance.overwrite(_cacheKey, data);
  }

  /// Exécute une action asynchrone en rafraîchissant l'écran et en signalant
  /// l'erreur éventuelle par un message.
  Future<void> _run(Future<void> Function() action) async {
    try {
      await action();
      if (mounted) setState(() {});
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('$e')));
      }
    }
  }

  static String get _aujourdhui =>
      DateTime.now().toIso8601String().substring(0, 10);

  /// Coche/décoche « achevée » pour une leçon du programme. « Achevée » implique
  /// « faite » : la ligne est créée au besoin côté serveur, et sa date fait foi.
  Future<void> _acheverLecon(
    Map<String, dynamic> cours,
    Map<String, dynamic> lecon,
    bool achevee,
  ) async {
    final avant = lecon['achevee'] == true;
    setState(() {
      lecon['achevee'] = achevee;
      if (achevee) lecon['faite'] = true;
    });
    final body = {
      'emploi_du_temps_id': cours['emploi_du_temps_id'],
      'progression_lecon_id': lecon['id'],
      'date': _aujourdhui,
      'achevee': achevee,
    };
    try {
      await ApiClient.instance.post('/mes-cours-du-jour/lecon-achever', body);
    } on ApiException catch (e) {
      if (e.statusCode == 0) {
        await PendingActionsQueue.instance.enqueue(
          authMode: AuthMode.teacher,
          path: '/mes-cours-du-jour/lecon-achever',
          body: body,
          label: 'Marquer une leçon achevée',
        );
        await SyncEngine.instance.notifyEnqueued();
        return;
      }
      if (mounted) setState(() => lecon['achevee'] = avant);
      rethrow;
    }
  }

  /// Saisit une leçon/activité hors fiche de progression (titre libre).
  Future<void> _ajouterManuelle(
    Map<String, dynamic> cours,
    String titre,
    bool achevee,
  ) async {
    final res = await ApiClient.instance.post(
      '/mes-cours-du-jour/lecon-manuelle',
      {
        'emploi_du_temps_id': cours['emploi_du_temps_id'],
        'date': _aujourdhui,
        'titre': titre,
        'achevee': achevee,
      },
    );
    final map = Map<String, dynamic>.from(res as Map);
    final liste = (cours['lecons_manuelles'] as List<dynamic>?) ?? [];
    cours['lecons_manuelles'] = [
      ...liste,
      {'id': map['id'], 'titre': map['titre'], 'achevee': map['achevee'] == true},
    ];
  }

  Future<void> _acheverManuelle(
    Map<String, dynamic> manuelle,
    bool achevee,
  ) async {
    setState(() => manuelle['achevee'] = achevee);
    await ApiClient.instance.post('/mes-cours-du-jour/lecon-manuelle-achever', {
      'id': manuelle['id'],
      'achevee': achevee,
    });
  }

  Future<void> _supprimerManuelle(
    Map<String, dynamic> cours,
    Map<String, dynamic> manuelle,
  ) async {
    await ApiClient.instance.post(
      '/mes-cours-du-jour/lecon-manuelle-supprimer',
      {'id': manuelle['id']},
    );
    final liste = (cours['lecons_manuelles'] as List<dynamic>?) ?? [];
    cours['lecons_manuelles'] =
        liste.where((m) => m['id'] != manuelle['id']).toList();
  }

  Future<void> _ouvrirDialogueManuelle(Map<String, dynamic> cours) async {
    final ctrl = TextEditingController();
    var achevee = false;
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setLocal) => AlertDialog(
          title: const Text('Leçon / activité hors progression'),
          content: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              TextField(
                controller: ctrl,
                autofocus: true,
                textCapitalization: TextCapitalization.sentences,
                decoration: const InputDecoration(
                  labelText: 'Intitulé de la leçon / activité',
                ),
              ),
              CheckboxListTile(
                contentPadding: EdgeInsets.zero,
                value: achevee,
                title: const Text('Achevée'),
                onChanged: (v) => setLocal(() => achevee = v ?? false),
              ),
            ],
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(ctx, false),
              child: const Text('Annuler'),
            ),
            FilledButton(
              onPressed: () => Navigator.pop(ctx, true),
              child: const Text('Valider'),
            ),
          ],
        ),
      ),
    );
    if (ok == true && ctrl.text.trim().isNotEmpty) {
      await _run(() => _ajouterManuelle(cours, ctrl.text.trim(), achevee));
    }
  }

  /// Ligne d'une leçon du programme : case « faite » et, si faite, case
  /// « achevée » (sa date devient la date de fin de la leçon).
  Widget _ligneLecon(Map<String, dynamic> cours, Map<String, dynamic> lecon) {
    final faite = lecon['faite'] == true;
    final achevee = lecon['achevee'] == true;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        CheckboxListTile(
          dense: true,
          value: faite,
          title: Text('${lecon['ordre']}. ${lecon['titre']}'),
          subtitle: lecon['unite_apprentissage'] == null
              ? null
              : Text('${lecon['unite_apprentissage']}'),
          onChanged: (_) => _run(() => _toggle(cours, lecon)),
        ),
        if (faite)
          Padding(
            padding: const EdgeInsets.only(left: 32, bottom: 6),
            child: InkWell(
              onTap: () => _run(() => _acheverLecon(cours, lecon, !achevee)),
              child: Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  SizedBox(
                    width: 24,
                    height: 24,
                    child: Checkbox(
                      value: achevee,
                      onChanged: (v) =>
                          _run(() => _acheverLecon(cours, lecon, v ?? false)),
                    ),
                  ),
                  const SizedBox(width: 8),
                  const Text('Achevée'),
                ],
              ),
            ),
          ),
      ],
    );
  }

  /// Ligne d'une leçon/activité saisie à la main (hors progression) : case
  /// « achevée » et suppression.
  Widget _ligneManuelle(Map<String, dynamic> cours, Map<String, dynamic> m) {
    return CheckboxListTile(
      dense: true,
      value: m['achevee'] == true,
      title: Text('${m['titre']}'),
      subtitle: const Text('Hors progression'),
      secondary: IconButton(
        tooltip: 'Supprimer',
        icon: const Icon(Symbols.delete_rounded, size: 20),
        onPressed: () => _run(() => _supprimerManuelle(cours, m)),
      ),
      onChanged: (v) => _run(() => _acheverManuelle(m, v ?? false)),
    );
  }

  @override
  Widget build(BuildContext context) {
    return RefreshIndicator(
      onRefresh: _refresh,
      child: FutureBuilder<Map<String, dynamic>>(
        future: _future,
        builder: (context, snapshot) {
          if (snapshot.connectionState != ConnectionState.done) {
            return const Center(child: AuditronLoaderLogo(height: 64));
          }
          if (snapshot.hasError) {
            return ListView(
              children: [
                Padding(
                  padding: const EdgeInsets.all(24),
                  child: Text('${snapshot.error}'),
                ),
              ],
            );
          }

          final data = snapshot.data!;
          // Pointage facultatif (réglé par l'établissement) : l'appel et le
          // cahier de texte restent accessibles même sans avoir pointé. Par
          // défaut (clé absente, ancienne API) le pointage reste requis.
          final pointageRequis = data['pointage_requis'] != false;
          if (pointageRequis && data['present'] != true) {
            return ListView(
              children: const [
                Padding(
                  padding: EdgeInsets.all(24),
                  child: Text(
                    'Pointez votre présence pour déclarer les leçons du jour.',
                  ),
                ),
              ],
            );
          }

          final cours = (data['cours'] as List<dynamic>?) ?? [];
          if (cours.isEmpty) {
            return ListView(
              children: const [
                Padding(
                  padding: EdgeInsets.all(24),
                  child: Text('Aucun cours prévu aujourd’hui.'),
                ),
              ],
            );
          }

          return ListView.separated(
            padding: const EdgeInsets.all(16),
            itemCount: cours.length,
            separatorBuilder: (_, _) => const SizedBox(height: 12),
            itemBuilder: (context, index) {
              final coursDuJour = Map<String, dynamic>.from(
                cours[index] as Map<String, dynamic>,
              );
              final lecons = (coursDuJour['lecons'] as List<dynamic>?) ?? [];
              final manuelles =
                  (coursDuJour['lecons_manuelles'] as List<dynamic>?) ?? [];
              return Card(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    ListTile(
                      title: Text(
                        '${coursDuJour['discipline']} - ${coursDuJour['classe']}',
                      ),
                      subtitle: Text(
                        '${coursDuJour['heure_debut']} - ${coursDuJour['heure_fin']}',
                      ),
                    ),
                    // L'appel d'abord, puis la validation des leçons en dessous.
                    Padding(
                      padding: const EdgeInsets.fromLTRB(8, 0, 8, 4),
                      child: Row(
                        children: [
                          TextButton.icon(
                            onPressed: () => _openAppelForm(coursDuJour),
                            icon: const Icon(Symbols.fact_check_rounded, size: 18),
                            label: const Text('Appel'),
                          ),
                          TextButton.icon(
                            onPressed: () => _openCahierTexteForm(coursDuJour),
                            icon: const Icon(Symbols.edit_note_rounded, size: 18),
                            label: const Text('Cahier de texte'),
                          ),
                        ],
                      ),
                    ),
                    const Divider(height: 1),
                    const Padding(
                      padding: EdgeInsets.fromLTRB(16, 10, 16, 2),
                      child: Text(
                        'LEÇONS DU JOUR',
                        style: TextStyle(
                          fontSize: 11,
                          fontWeight: FontWeight.w700,
                          letterSpacing: 0.5,
                          color: Colors.black54,
                        ),
                      ),
                    ),
                    ...lecons.map(
                      (item) =>
                          _ligneLecon(coursDuJour, item as Map<String, dynamic>),
                    ),
                    ...manuelles.map(
                      (m) =>
                          _ligneManuelle(coursDuJour, m as Map<String, dynamic>),
                    ),
                    if (lecons.isEmpty && manuelles.isEmpty)
                      const Padding(
                        padding: EdgeInsets.fromLTRB(16, 4, 16, 4),
                        child: Text(
                          'Aucune leçon dans la fiche de progression. '
                          'Ajoutez la leçon/activité faite ci-dessous.',
                          style: TextStyle(color: Colors.black54),
                        ),
                      ),
                    Align(
                      alignment: Alignment.centerLeft,
                      child: Padding(
                        padding: const EdgeInsets.fromLTRB(8, 0, 8, 6),
                        child: TextButton.icon(
                          onPressed: () => _ouvrirDialogueManuelle(coursDuJour),
                          icon: const Icon(Symbols.add_rounded, size: 18),
                          label: const Text('Ajouter une leçon / activité'),
                        ),
                      ),
                    ),
                  ],
                ),
              );
            },
          );
        },
      ),
    );
  }

  Future<void> _openCahierTexteForm(Map<String, dynamic> cours) async {
    final saved = await showModalBottomSheet<bool>(
      context: context,
      isScrollControlled: true,
      builder: (_) => _CahierTexteForm(cours: cours),
    );
    if (saved == true && mounted) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Entrée enregistrée dans le cahier de texte.')),
      );
    }
  }

  Future<void> _openAppelForm(Map<String, dynamic> cours) async {
    final saved = await showModalBottomSheet<bool>(
      context: context,
      isScrollControlled: true,
      builder: (_) => _AppelForm(cours: cours),
    );
    if (saved == true && mounted) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Appel enregistré.')),
      );
    }
  }
}

/// Saisie d'une entrée de cahier de texte par l'enseignant, pour son propre
/// créneau (§pédagogie) — l'admin n'a plus qu'un rôle de visualisation sur ce
/// module, la saisie se fait désormais ici, côté mobile.
class _CahierTexteForm extends StatefulWidget {
  final Map<String, dynamic> cours;

  const _CahierTexteForm({required this.cours});

  @override
  State<_CahierTexteForm> createState() => _CahierTexteFormState();
}

class _CahierTexteFormState extends State<_CahierTexteForm> {
  final _formKey = GlobalKey<FormState>();
  final _contenuCtrl = TextEditingController();
  final _referenceCtrl = TextEditingController();
  bool _busy = false;

  @override
  void dispose() {
    _contenuCtrl.dispose();
    _referenceCtrl.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (!_formKey.currentState!.validate()) return;
    setState(() => _busy = true);
    try {
      await ApiClient.instance.post('/cahier-texte', {
        'emploi_du_temps_id': widget.cours['emploi_du_temps_id'],
        'date': DateTime.now().toIso8601String().substring(0, 10),
        'contenu': _contenuCtrl.text.trim(),
        if (_referenceCtrl.text.trim().isNotEmpty) 'reference_programme': _referenceCtrl.text.trim(),
      });
      if (mounted) Navigator.pop(context, true);
    } on ApiException catch (error) {
      if (error.statusCode == 0) {
        await PendingActionsQueue.instance.enqueue(
          authMode: AuthMode.teacher,
          path: '/cahier-texte',
          body: {
            'emploi_du_temps_id': widget.cours['emploi_du_temps_id'],
            'date': DateTime.now().toIso8601String().substring(0, 10),
            'contenu': _contenuCtrl.text.trim(),
            if (_referenceCtrl.text.trim().isNotEmpty)
              'reference_programme': _referenceCtrl.text.trim(),
          },
          label: 'Créer une entrée de cahier de texte',
        );
        await SyncEngine.instance.notifyEnqueued();
        if (mounted) Navigator.pop(context, true);
        return;
      }
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('$error')));
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: EdgeInsets.only(
        left: 16,
        right: 16,
        top: 16,
        bottom: MediaQuery.of(context).viewInsets.bottom + 16,
      ),
      child: SingleChildScrollView(
        child: Form(
          key: _formKey,
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text('Cahier de texte', style: Theme.of(context).textTheme.titleLarge),
              Text(
                '${widget.cours['discipline']} - ${widget.cours['classe']}',
                style: const TextStyle(color: Colors.black54),
              ),
              const SizedBox(height: 16),
              TextFormField(
                controller: _contenuCtrl,
                maxLines: 3,
                decoration: const InputDecoration(labelText: 'Contenu de la séance *'),
                validator: (v) => (v == null || v.trim().isEmpty) ? 'Champ requis' : null,
              ),
              const SizedBox(height: 12),
              TextFormField(
                controller: _referenceCtrl,
                decoration: const InputDecoration(labelText: 'Référence programme'),
              ),
              const SizedBox(height: 16),
              SizedBox(
                width: double.infinity,
                child: FilledButton(
                  onPressed: _busy ? null : _submit,
                  child: _busy
                      ? const SizedBox(width: 18, height: 18, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white))
                      : const Text('Enregistrer'),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// Appel des élèves d'une séance (un créneau + une date), pris par l'enseignant
/// sur son propre cours. Le cumul des absences alimente le bloc CONDUITE du
/// bulletin, côté serveur. Hors ligne, l'enregistrement est mis en file.
class _AppelForm extends StatefulWidget {
  final Map<String, dynamic> cours;

  const _AppelForm({required this.cours});

  @override
  State<_AppelForm> createState() => _AppelFormState();
}

class _AppelFormState extends State<_AppelForm> {
  // « Renvoyé » existe côté API (compté comme absence) mais reste hors de cet
  // écran, volontairement simple.
  static const List<List<String>> _statuts = [
    ['present', 'Présent'],
    ['retard', 'Retard'],
    ['absent', 'Absent'],
  ];

  // Motif d'absence : vide = non justifié ; les autres justifient.
  static const List<List<String>> _motifs = [
    ['', 'Non justifié'],
    ['maladie', 'Maladie'],
    ['permission', 'Permission'],
    ['scolarite', 'Scolarité'],
    ['infirmerie', 'Infirmerie'],
  ];

  String get _date => DateTime.now().toIso8601String().substring(0, 10);

  bool _loading = true;
  bool _busy = false;
  String? _error;
  List<Map<String, dynamic>> _eleves = [];
  int? _periodes;
  // inscription_id -> {'statut': ..., 'motif': ...}
  final Map<dynamic, Map<String, String>> _etat = {};

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final data = await ApiClient.instance.get(
        '/mes-cours-du-jour/appel',
        query: {
          'emploi_du_temps_id': '${widget.cours['emploi_du_temps_id']}',
          'date': _date,
        },
      );
      final map = Map<String, dynamic>.from(data as Map);
      final eleves = ((map['eleves'] as List?) ?? [])
          .map((e) => Map<String, dynamic>.from(e as Map))
          .toList();
      _etat.clear();
      for (final e in eleves) {
        _etat[e['inscription_id']] = {
          'statut': (e['statut'] as String?) ?? 'present',
          'motif': (e['motif'] as String?) ?? '',
        };
      }
      if (!mounted) return;
      setState(() {
        _eleves = eleves;
        _periodes = map['periodes'] as int?;
        _loading = false;
      });
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() {
        _error = e.message;
        _loading = false;
      });
    }
  }

  Map<String, dynamic> _body() => {
    'emploi_du_temps_id': widget.cours['emploi_du_temps_id'],
    'date': _date,
    'lignes': _eleves.map((e) {
      final s = _etat[e['inscription_id']]!;
      final absent = s['statut'] == 'absent';
      return {
        'inscription_id': e['inscription_id'],
        'statut': s['statut'],
        'motif': absent && s['motif']!.isNotEmpty ? s['motif'] : null,
      };
    }).toList(),
  };

  Future<void> _save() async {
    setState(() => _busy = true);
    try {
      await ApiClient.instance.post('/mes-cours-du-jour/appel', _body());
      if (mounted) Navigator.pop(context, true);
    } on ApiException catch (error) {
      if (error.statusCode == 0) {
        await PendingActionsQueue.instance.enqueue(
          authMode: AuthMode.teacher,
          path: '/mes-cours-du-jour/appel',
          body: _body(),
          label: 'Enregistrer un appel',
        );
        await SyncEngine.instance.notifyEnqueued();
        if (mounted) Navigator.pop(context, true);
        return;
      }
      if (mounted) {
        ScaffoldMessenger.of(
          context,
        ).showSnackBar(SnackBar(content: Text('$error')));
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final absents = _etat.values.where((s) => s['statut'] == 'absent').length;
    final retards = _etat.values.where((s) => s['statut'] == 'retard').length;

    return ConstrainedBox(
      constraints: BoxConstraints(
        maxHeight: MediaQuery.of(context).size.height * 0.85,
      ),
      child: Padding(
        padding: EdgeInsets.only(
          left: 16,
          right: 16,
          top: 16,
          bottom: MediaQuery.of(context).viewInsets.bottom + 16,
        ),
        child: _loading
            ? const SizedBox(
                height: 180,
                child: Center(child: AuditronLoaderLogo(height: 64)),
              )
            : _error != null
            ? SizedBox(height: 180, child: Center(child: Text(_error!)))
            : Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text('Appel', style: Theme.of(context).textTheme.titleLarge),
                  Text(
                    '${widget.cours['discipline']} - ${widget.cours['classe']} · ${widget.cours['heure_debut']} - ${widget.cours['heure_fin']}',
                    style: const TextStyle(color: Colors.black54),
                  ),
                  const SizedBox(height: 4),
                  Text(
                    '$absents absent(s) · $retards en retard'
                    '${_periodes != null ? ' · $_periodes période(s)/absence' : ''}',
                    style: const TextStyle(fontSize: 12, color: Colors.black45),
                  ),
                  const SizedBox(height: 12),
                  Flexible(
                    child: _eleves.isEmpty
                        ? const Padding(
                            padding: EdgeInsets.all(16),
                            child: Text('Aucun élève inscrit dans cette classe.'),
                          )
                        : ListView.separated(
                            shrinkWrap: true,
                            itemCount: _eleves.length,
                            separatorBuilder: (_, _) =>
                                const Divider(height: 1),
                            itemBuilder: (context, i) {
                              final e = _eleves[i];
                              final s = _etat[e['inscription_id']]!;
                              return Padding(
                                padding: const EdgeInsets.symmetric(vertical: 8),
                                child: Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                    Text(
                                      '${e['nom_complet']}',
                                      style: const TextStyle(
                                        fontWeight: FontWeight.w600,
                                      ),
                                    ),
                                    if (e['matricule'] != null)
                                      Text(
                                        '${e['matricule']}',
                                        style: const TextStyle(
                                          fontSize: 11,
                                          color: Colors.black45,
                                        ),
                                      ),
                                    const SizedBox(height: 6),
                                    Wrap(
                                      spacing: 6,
                                      children: _statuts.map((st) {
                                        return ChoiceChip(
                                          label: Text(st[1]),
                                          selected: s['statut'] == st[0],
                                          onSelected: (_) => setState(() {
                                            s['statut'] = st[0];
                                            if (st[0] != 'absent') {
                                              s['motif'] = '';
                                            }
                                          }),
                                        );
                                      }).toList(),
                                    ),
                                    if (s['statut'] == 'absent') ...[
                                      const SizedBox(height: 6),
                                      DropdownButton<String>(
                                        value: s['motif'],
                                        isDense: true,
                                        items: _motifs
                                            .map(
                                              (m) => DropdownMenuItem(
                                                value: m[0],
                                                child: Text(m[1]),
                                              ),
                                            )
                                            .toList(),
                                        onChanged: (v) =>
                                            setState(() => s['motif'] = v ?? ''),
                                      ),
                                    ],
                                  ],
                                ),
                              );
                            },
                          ),
                  ),
                  const SizedBox(height: 12),
                  SizedBox(
                    width: double.infinity,
                    child: FilledButton(
                      onPressed: _busy || _eleves.isEmpty ? null : _save,
                      child: _busy
                          ? const SizedBox(
                              width: 18,
                              height: 18,
                              child: CircularProgressIndicator(
                                strokeWidth: 2,
                                color: Colors.white,
                              ),
                            )
                          : const Text('Enregistrer l’appel'),
                    ),
                  ),
                ],
              ),
      ),
    );
  }
}
