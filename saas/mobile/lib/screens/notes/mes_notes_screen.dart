import 'package:flutter/material.dart';
import 'package:auditron_x_app/widgets/auditron_loader.dart';

import '../../services/api_client.dart';
import '../../services/notes_api.dart';
import '../../theme.dart';
import 'saisie_notes_screen.dart';

/// Les notes de l'enseignant : ses modules, classe par classe, avec
/// l'avancement du trimestre, la saisie et les relevés.
///
/// Ne liste que les modules qui lui sont attribués par l'administration
/// (`GET /api/mes-modules`) : c'est le périmètre que l'API applique aussi à
/// la saisie.
class MesNotesScreen extends StatefulWidget {
  const MesNotesScreen({super.key});

  @override
  State<MesNotesScreen> createState() => _MesNotesScreenState();
}

class _MesNotesScreenState extends State<MesNotesScreen> {
  final _api = NotesApi.enseignant;
  int _trimestre = 1;
  Future<Map<String, dynamic>>? _future;
  bool _busy = false;

  @override
  void initState() {
    super.initState();
    _future = _charger();
  }

  Future<Map<String, dynamic>> _charger() async {
    final data = await _api.get(
      '/mes-modules',
      query: {'trimestre': '$_trimestre'},
    );
    return Map<String, dynamic>.from(data as Map);
  }

  Future<void> _rafraichir() async {
    setState(() => _future = _charger());
    await _future;
  }

  void _changerTrimestre(int trimestre) {
    setState(() {
      _trimestre = trimestre;
      _future = _charger();
    });
  }

  Future<void> _ouvrir(Map classe, Map module, String? annee) async {
    await Navigator.of(context).push(
      MaterialPageRoute(
        builder: (_) => SaisieNotesScreen(
          api: _api,
          contexte: NotesContexte(
            classeId: classe['id'] as int,
            trimestre: _trimestre,
            annee: annee,
          ),
          classeModuleId: module['classe_module_id'] as int,
          code: '${module['code'] ?? ''}',
          intitule: '${module['intitule'] ?? ''}',
          classeLibelle: '${classe['code']}',
        ),
      ),
    );
    if (mounted) _rafraichir();
  }

  Future<void> _releve(
    Map classe,
    Map module,
    String? annee,
    bool vierge,
  ) async {
    setState(() => _busy = true);
    try {
      await _api.partagerReleve(
        contexte: NotesContexte(
          classeId: classe['id'] as int,
          trimestre: _trimestre,
          annee: annee,
        ),
        classeModuleId: module['classe_module_id'] as int,
        code: '${module['code'] ?? ''}',
        vierge: vierge,
      );
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(
          context,
        ).showSnackBar(SnackBar(content: Text('$e')));
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Mes notes')),
      body: FutureBuilder<Map<String, dynamic>>(
        future: _future,
        builder: (context, snapshot) {
          final data = snapshot.data;
          final nombreTrimestres =
              (data?['nombre_trimestres'] as num?)?.toInt() ?? 3;

          return RefreshIndicator(
            onRefresh: _rafraichir,
            child: ListView(
              padding: const EdgeInsets.fromLTRB(12, 12, 12, 24),
              children: [
                SegmentedButton<int>(
                  segments: [
                    for (var t = 1; t <= nombreTrimestres; t++)
                      ButtonSegment(value: t, label: Text('Trim. $t')),
                  ],
                  selected: {_trimestre},
                  showSelectedIcon: false,
                  onSelectionChanged: (s) => _changerTrimestre(s.first),
                ),
                const SizedBox(height: 12),
                if (snapshot.connectionState != ConnectionState.done)
                  const Padding(
                    padding: EdgeInsets.all(32),
                    child: Center(child: AuditronLoaderLogo(height: 64)),
                  )
                else if (snapshot.hasError)
                  _Info(
                    texte: snapshot.error is ApiException
                        ? (snapshot.error as ApiException).message
                        : 'Impossible de charger vos modules.',
                    onRetry: _rafraichir,
                  )
                else if ((data?['classes'] as List?)?.isEmpty ?? true)
                  const _Info(
                    texte:
                        'Aucun module ne vous est attribué pour le moment. '
                        'L’administration attribue les modules aux enseignants classe par classe.',
                  )
                else
                  for (final groupe in (data!['classes'] as List).cast<Map>())
                    _CarteClasse(
                      groupe: groupe,
                      trimestre: _trimestre,
                      busy: _busy,
                      onSaisir: (module) => _ouvrir(
                        groupe['classe'] as Map,
                        module,
                        data['annee_scolaire'] as String?,
                      ),
                      onReleve: (module, vierge) => _releve(
                        groupe['classe'] as Map,
                        module,
                        data['annee_scolaire'] as String?,
                        vierge,
                      ),
                    ),
              ],
            ),
          );
        },
      ),
    );
  }
}

class _CarteClasse extends StatelessWidget {
  final Map groupe;
  final int trimestre;
  final bool busy;
  final ValueChanged<Map> onSaisir;
  final void Function(Map module, bool vierge) onReleve;

  const _CarteClasse({
    required this.groupe,
    required this.trimestre,
    required this.busy,
    required this.onSaisir,
    required this.onReleve,
  });

  @override
  Widget build(BuildContext context) {
    final classe = groupe['classe'] as Map;
    final modules = (groupe['modules'] as List).cast<Map>();
    final specialite = classe['specialite'] as Map?;

    return Card(
      margin: const EdgeInsets.only(bottom: 12),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 14, 16, 4),
            child: Text(
              '${classe['code']} · ${classe['nom']}',
              style: Theme.of(context).textTheme.titleMedium,
            ),
          ),
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 0, 16, 6),
            child: Text(
              [
                ?(classe['niveau'] as String?),
                ?(specialite?['code'] as String?),
                '${groupe['effectif']} élève(s)',
              ].join(' · '),
              style: const TextStyle(
                fontSize: 12,
                color: AuditronColors.ink500,
              ),
            ),
          ),
          for (final module in modules)
            _LigneModule(
              module: module,
              trimestre: trimestre,
              busy: busy,
              onSaisir: () => onSaisir(module),
              onReleve: (vierge) => onReleve(module, vierge),
            ),
        ],
      ),
    );
  }
}

class _LigneModule extends StatelessWidget {
  final Map module;
  final int trimestre;
  final bool busy;
  final VoidCallback onSaisir;
  final ValueChanged<bool> onReleve;

  const _LigneModule({
    required this.module,
    required this.trimestre,
    required this.busy,
    required this.onSaisir,
    required this.onReleve,
  });

  @override
  Widget build(BuildContext context) {
    final programme = module['programme'] == true;
    final saisies = (module['saisies'] as num?)?.toInt() ?? 0;
    final attendus = (module['attendus'] as num?)?.toInt() ?? 0;
    final complet = attendus > 0 && saisies >= attendus;

    return ListTile(
      enabled: programme,
      onTap: programme ? onSaisir : null,
      title: Text('${module['code']} · ${module['intitule']}'),
      subtitle: Text(
        programme
            ? '$saisies / $attendus note(s) trimestrielle(s)'
            : 'Non programmé au trimestre $trimestre',
        style: TextStyle(
          color: !programme
              ? AuditronColors.ink500
              : complet
              ? AuditronColors.brand700
              : AuditronColors.orange700,
        ),
      ),
      trailing: programme
          ? PopupMenuButton<String>(
              enabled: !busy,
              tooltip: 'Actions',
              onSelected: (valeur) => switch (valeur) {
                'saisir' => onSaisir(),
                'vierge' => onReleve(true),
                _ => onReleve(false),
              },
              itemBuilder: (_) => const [
                PopupMenuItem(value: 'saisir', child: Text('Saisir les notes')),
                PopupMenuItem(
                  value: 'vierge',
                  child: Text('Relevé vierge (PDF)'),
                ),
                PopupMenuItem(
                  value: 'rempli',
                  child: Text('Relevé rempli (PDF)'),
                ),
              ],
            )
          : null,
    );
  }
}

class _Info extends StatelessWidget {
  final String texte;
  final VoidCallback? onRetry;

  const _Info({required this.texte, this.onRetry});

  @override
  Widget build(BuildContext context) {
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(20),
        child: Column(
          children: [
            Text(texte, textAlign: TextAlign.center),
            if (onRetry != null) ...[
              const SizedBox(height: 12),
              OutlinedButton(
                onPressed: onRetry,
                child: const Text('Réessayer'),
              ),
            ],
          ],
        ),
      ),
    );
  }
}
