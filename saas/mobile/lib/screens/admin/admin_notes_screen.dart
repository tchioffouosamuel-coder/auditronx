import 'package:flutter/material.dart';

import '../../services/api_client.dart';
import '../../services/notes_api.dart';
import '../../theme.dart';
import '../../widgets/admin/admin_field_spec.dart';
import '../../widgets/admin/admin_select_field.dart';
import '../notes/saisie_notes_screen.dart';

/// Saisie des notes (§bulletins APC) côté direction — équivalent mobile de
/// `NotesPage.jsx` : l'avancement d'une classe au trimestre, puis la grille
/// d'un module (les deux évaluations du trimestre), et les relevés vierges
/// ou remplis.
class AdminNotesScreen extends StatefulWidget {
  const AdminNotesScreen({super.key});

  @override
  State<AdminNotesScreen> createState() => _AdminNotesScreenState();
}

class _AdminNotesScreenState extends State<AdminNotesScreen> {
  static final _classeField = AdminFieldSpec(
    key: 'classe_id',
    label: 'Classe',
    type: AdminFieldType.select,
    optionsEndpoint: '/classes',
    optionLabel: (c) => '${c['code']} · ${c['nom']}',
  );

  final _api = NotesApi.direction;
  dynamic _classeId;
  int _trimestre = 1;
  Future<Map<String, dynamic>>? _future;
  bool _busy = false;

  NotesContexte get _contexte => NotesContexte(
    classeId: _classeId is int ? _classeId as int : int.parse('$_classeId'),
    trimestre: _trimestre,
  );

  Future<Map<String, dynamic>> _charger() async {
    final data = await _api.get('/notes/avancement', query: _contexte.query);
    return Map<String, dynamic>.from(data as Map);
  }

  void _recharger() {
    setState(() => _future = _classeId == null ? null : _charger());
  }

  Future<void> _releve({Map? module, required bool vierge}) async {
    setState(() => _busy = true);
    try {
      await _api.partagerReleve(
        contexte: _contexte,
        classeModuleId: module?['classe_module_id'] as int?,
        code: module?['code'] as String?,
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

  Future<void> _ouvrir(Map module, Map? classe) async {
    await Navigator.of(context).push(
      MaterialPageRoute(
        builder: (_) => SaisieNotesScreen(
          api: _api,
          contexte: _contexte,
          classeModuleId: module['classe_module_id'] as int,
          code: '${module['code'] ?? ''}',
          intitule: '${module['intitule'] ?? ''}',
          classeLibelle: classe?['code'] as String?,
        ),
      ),
    );
    _recharger();
  }

  @override
  Widget build(BuildContext context) {
    return ListView(
      padding: const EdgeInsets.all(16),
      children: [
        Text('Saisie des notes', style: Theme.of(context).textTheme.titleLarge),
        const SizedBox(height: 12),
        AdminSelectField(
          field: _classeField,
          value: _classeId,
          onChanged: (value) {
            _classeId = value;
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
        if (_classeId != null)
          Wrap(
            spacing: 8,
            runSpacing: 8,
            children: [
              OutlinedButton.icon(
                onPressed: _busy ? null : () => _releve(vierge: true),
                icon: const Icon(Icons.print_outlined, size: 18),
                label: const Text('Relevés vierges'),
              ),
              OutlinedButton.icon(
                onPressed: _busy ? null : () => _releve(vierge: false),
                icon: const Icon(Icons.download_outlined, size: 18),
                label: const Text('Relevés remplis'),
              ),
            ],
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
                  child: Center(child: CircularProgressIndicator()),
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
                    trailing: IconButton(
                      icon: const Icon(Icons.refresh),
                      onPressed: _recharger,
                    ),
                  ),
                );
              }
              final data = snapshot.data!;
              final modules = (data['modules'] as List).cast<Map>();
              return Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Text(
                    'Effectif ${data['effectif']} · ${data['modules_complets']} / ${modules.length} module(s) complet(s)'
                    '${data['prete'] == true ? ' · prête pour le conseil' : ''}',
                    style: const TextStyle(color: AuditronColors.ink700),
                  ),
                  const SizedBox(height: 8),
                  if (modules.isEmpty)
                    const Card(
                      child: Padding(
                        padding: EdgeInsets.all(20),
                        child: Text(
                          'Aucun module programmé à ce trimestre dans la maquette de la classe.',
                        ),
                      ),
                    ),
                  for (final module in modules)
                    Card(
                      margin: const EdgeInsets.only(bottom: 8),
                      child: ListTile(
                        onTap: () => _ouvrir(module, data['classe'] as Map?),
                        title: Text(
                          '${module['code']} · ${module['intitule']}',
                        ),
                        subtitle: Text(
                          '${module['enseignant'] ?? 'Non attribué'} · '
                          '${module['saisies']} / ${module['attendus']} note(s)',
                          style: TextStyle(
                            color: module['complet'] == true
                                ? AuditronColors.brand700
                                : AuditronColors.orange700,
                          ),
                        ),
                        trailing: PopupMenuButton<String>(
                          enabled: !_busy,
                          onSelected: (v) => switch (v) {
                            'saisir' => _ouvrir(module, data['classe'] as Map?),
                            'vierge' => _releve(module: module, vierge: true),
                            _ => _releve(module: module, vierge: false),
                          },
                          itemBuilder: (_) => const [
                            PopupMenuItem(
                              value: 'saisir',
                              child: Text('Saisir les notes'),
                            ),
                            PopupMenuItem(
                              value: 'vierge',
                              child: Text('Relevé vierge (PDF)'),
                            ),
                            PopupMenuItem(
                              value: 'rempli',
                              child: Text('Relevé rempli (PDF)'),
                            ),
                          ],
                        ),
                      ),
                    ),
                ],
              );
            },
          ),
      ],
    );
  }
}
