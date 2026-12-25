import 'package:flutter/material.dart';
import 'package:material_symbols_icons/symbols.dart';
import 'package:auditron_x_app/widgets/auditron_loader.dart';

import '../../services/admin_api_client.dart';
import '../../services/api_client.dart';
import '../../theme.dart';
import '../../widgets/admin/admin_field_spec.dart';
import '../../widgets/admin/admin_select_field.dart';
import '../../widgets/auditron_app_bar.dart';

/// Matières d'une classe sous l'ancien système (classique) — équivalent mobile
/// de `MatieresClassePage.jsx` : les disciplines qu'elle suit, avec leur
/// coefficient et l'enseignant chargé.
///
/// Équivalent classique de la maquette APC : le coefficient et l'enseignant
/// vivent sur le couple (classe, discipline), jamais sur la discipline — deux
/// classes partagent une matière sans partager son coefficient. Les lignes sont
/// modifiées en mémoire puis enregistrées en un envoi (l'envoi remplace la
/// liste).
class AdminMatieresScreen extends StatefulWidget {
  final int classeId;
  final String? classeLibelle;

  const AdminMatieresScreen({
    super.key,
    required this.classeId,
    this.classeLibelle,
  });

  @override
  State<AdminMatieresScreen> createState() => _AdminMatieresScreenState();
}

class _AdminMatieresScreenState extends State<AdminMatieresScreen> {
  static final _enseignantField = AdminFieldSpec(
    key: 'enseignant_id',
    label: 'Enseignant chargé',
    type: AdminFieldType.select,
    optionsEndpoint: '/personnel',
    optionLabel: (e) => '${e['nom']}',
  );

  Map<String, dynamic>? _donnees;
  List<Map<String, dynamic>> _lignes = [];
  List<Map<String, dynamic>> _disciplines = [];
  bool _modifie = false;
  bool _busy = false;
  String? _erreur;

  @override
  void initState() {
    super.initState();
    _charger();
  }

  Future<void> _charger() async {
    setState(() => _erreur = null);
    try {
      final data = await AdminApiClient.instance.get(
        '/classes/${widget.classeId}/matieres',
      );
      if (!mounted) return;
      setState(() => _appliquer(Map<String, dynamic>.from(data as Map)));
    } on ApiException catch (e) {
      if (mounted) setState(() => _erreur = e.message);
    }
  }

  void _appliquer(Map<String, dynamic> data) {
    _donnees = data;
    _lignes = (data['lignes'] as List? ?? const [])
        .whereType<Map>()
        .map((l) => Map<String, dynamic>.from(l))
        .toList();
    _disciplines = (data['disciplines'] as List? ?? const [])
        .whereType<Map>()
        .map((d) => Map<String, dynamic>.from(d))
        .toList();
    _modifie = false;
  }

  void _definir(dynamic disciplineId, String champ, dynamic valeur) {
    setState(() {
      for (final ligne in _lignes) {
        if (ligne['discipline_id'] == disciplineId) ligne[champ] = valeur;
      }
      _modifie = true;
    });
  }

  void _ajouter(Map<String, dynamic> discipline) {
    setState(() {
      _lignes.add({
        'discipline_id': discipline['id'],
        'code': discipline['code'],
        'nom': discipline['nom'],
        'coefficient': (discipline['coefficient'] as num?)?.toDouble() ?? 1,
        'enseignant_id': null,
        'ordre': _lignes.length,
      });
      _modifie = true;
    });
  }

  void _retirer(dynamic disciplineId) {
    setState(() {
      _lignes.removeWhere((l) => l['discipline_id'] == disciplineId);
      _modifie = true;
    });
  }

  Future<void> _initialiser() async {
    setState(() => _busy = true);
    try {
      final data = await AdminApiClient.instance.post(
        '/classes/${widget.classeId}/matieres/initialiser',
        const {},
      );
      if (!mounted) return;
      setState(() => _appliquer(Map<String, dynamic>.from(data as Map)));
      _signaler('Matières reprises de la spécialité.', succes: true);
    } on ApiException catch (e) {
      _signaler(e.message);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _enregistrer() async {
    setState(() => _busy = true);
    try {
      final data = await AdminApiClient.instance.put(
        '/classes/${widget.classeId}/matieres',
        {
          'lignes': [
            for (var i = 0; i < _lignes.length; i++)
              {
                'discipline_id': _lignes[i]['discipline_id'],
                'coefficient': _lignes[i]['coefficient'] ?? 1,
                'enseignant_id': _lignes[i]['enseignant_id'],
                'ordre': i,
              },
          ],
        },
      );
      if (!mounted) return;
      setState(() => _appliquer(Map<String, dynamic>.from(data as Map)));
      _signaler('Matières enregistrées.', succes: true);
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

  Future<void> _choisirDiscipline() async {
    final pris = _lignes.map((l) => l['discipline_id']).toSet();
    final disponibles = _disciplines
        .where((d) => !pris.contains(d['id']))
        .toList();
    if (disponibles.isEmpty) {
      _signaler('Toutes les matières sont déjà attribuées.');
      return;
    }
    final choix = await showModalBottomSheet<Map<String, dynamic>>(
      context: context,
      showDragHandle: true,
      builder: (_) => ListView(
        shrinkWrap: true,
        children: [
          for (final d in disponibles)
            ListTile(
              title: Text('${d['code']} — ${d['nom']}'),
              onTap: () => Navigator.pop(context, d),
            ),
        ],
      ),
    );
    if (choix != null) _ajouter(choix);
  }

  @override
  Widget build(BuildContext context) {
    final classe = _donnees?['classe'] is Map
        ? _donnees!['classe'] as Map
        : null;
    final estClassique = classe?['systeme_notation'] == 'classique';
    final total = _lignes.fold<double>(
      0,
      (s, l) => s + ((l['coefficient'] as num?)?.toDouble() ?? 0),
    );

    return Scaffold(
      appBar: buildAuditronAppBar(
        context,
        title:
            'Matières · ${classe?['code'] ?? widget.classeLibelle ?? ''}'.trim(),
        subtitle: [
          classe?['nom'],
          classe?['niveau'],
          if (classe?['specialite'] is Map) classe!['specialite']['code'],
        ].where((v) => v != null && '$v'.isNotEmpty).join(' · '),
      ),
      floatingActionButton: _donnees == null || _erreur != null
          ? null
          : FloatingActionButton.extended(
              onPressed: _busy ? null : _choisirDiscipline,
              icon: const Icon(Symbols.add_rounded),
              label: const Text('Matière'),
            ),
      body: _erreur != null
          ? ListView(
              children: [
                Padding(padding: const EdgeInsets.all(24), child: Text(_erreur!)),
              ],
            )
          : _donnees == null
          ? const Center(child: AuditronLoaderLogo(height: 64))
          : RefreshIndicator(
              onRefresh: _charger,
              child: ListView(
                padding: const EdgeInsets.fromLTRB(16, 12, 16, 88),
                children: [
                  if (!estClassique)
                    Card(
                      color: AuditronColors.gold100,
                      child: const Padding(
                        padding: EdgeInsets.all(12),
                        child: Text(
                          'Cette classe est en système APC (modules et crédits). '
                          'Les matières et coefficients ne s\'appliquent qu\'aux '
                          'classes en système classique — à changer dans la '
                          'configuration ou l\'édition de la classe.',
                          style: TextStyle(color: Color(0xFF92400E)),
                        ),
                      ),
                    ),
                  Wrap(
                    spacing: 8,
                    runSpacing: 8,
                    children: [
                      OutlinedButton.icon(
                        onPressed: _busy ? null : _initialiser,
                        icon: const Icon(Symbols.playlist_add_rounded, size: 18),
                        label: const Text('Reprendre la spécialité'),
                      ),
                      FilledButton.icon(
                        onPressed: _busy || !_modifie ? null : _enregistrer,
                        icon: const Icon(Symbols.save_rounded, size: 18),
                        label: Text(_busy ? 'Enregistrement…' : 'Enregistrer'),
                      ),
                    ],
                  ),
                  if (_modifie)
                    const Padding(
                      padding: EdgeInsets.only(top: 8),
                      child: Text(
                        'Modifications non enregistrées',
                        style: TextStyle(color: AuditronColors.orange700),
                      ),
                    ),
                  const SizedBox(height: 12),
                  Card(
                    child: Padding(
                      padding: const EdgeInsets.all(12),
                      child: Text(
                        '${_lignes.length} matière(s) · '
                        'total coefficients ${(total * 10).round() / 10}',
                        style: const TextStyle(color: AuditronColors.ink700),
                      ),
                    ),
                  ),
                  const SizedBox(height: 8),
                  if (_lignes.isEmpty)
                    const Card(
                      child: Padding(
                        padding: EdgeInsets.all(20),
                        child: Text(
                          'Aucune matière. « Reprendre la spécialité » y verse '
                          'les disciplines de la spécialité, ou ajoutez-les une '
                          'à une avec le bouton « Matière ».',
                        ),
                      ),
                    ),
                  for (var i = 0; i < _lignes.length; i++)
                    _LigneMatiere(
                      ligne: _lignes[i],
                      enseignantField: _enseignantField,
                      onChanged: (champ, valeur) =>
                          _definir(_lignes[i]['discipline_id'], champ, valeur),
                      onRetirer: () => _retirer(_lignes[i]['discipline_id']),
                    ),
                ],
              ),
            ),
    );
  }
}

/// Une ligne de matière : coefficient et enseignant chargé.
class _LigneMatiere extends StatelessWidget {
  final Map<String, dynamic> ligne;
  final AdminFieldSpec enseignantField;
  final void Function(String champ, dynamic valeur) onChanged;
  final VoidCallback onRetirer;

  const _LigneMatiere({
    required this.ligne,
    required this.enseignantField,
    required this.onChanged,
    required this.onRetirer,
  });

  @override
  Widget build(BuildContext context) {
    return Card(
      margin: const EdgeInsets.only(bottom: 8),
      child: Padding(
        padding: const EdgeInsets.fromLTRB(12, 12, 12, 8),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Expanded(
                  child: Text(
                    '${ligne['code']} · ${ligne['nom']}',
                    style: const TextStyle(
                      fontWeight: FontWeight.w600,
                      color: AuditronColors.ink900,
                    ),
                  ),
                ),
                IconButton(
                  tooltip: 'Retirer la matière',
                  icon: const Icon(Symbols.delete_rounded, size: 20),
                  onPressed: onRetirer,
                ),
              ],
            ),
            const SizedBox(height: 8),
            _ChampCoefficient(
              valeur: ligne['coefficient'],
              onChanged: (v) => onChanged('coefficient', v),
            ),
            const SizedBox(height: 8),
            AdminSelectField(
              field: enseignantField,
              value: ligne['enseignant_id'],
              onChanged: (v) => onChanged('enseignant_id', v),
            ),
          ],
        ),
      ),
    );
  }
}

/// Saisie du coefficient : un décimal entre 0,5 et 20. Vide conserve 1.
class _ChampCoefficient extends StatefulWidget {
  final dynamic valeur;
  final ValueChanged<num?> onChanged;

  const _ChampCoefficient({required this.valeur, required this.onChanged});

  @override
  State<_ChampCoefficient> createState() => _ChampCoefficientState();
}

class _ChampCoefficientState extends State<_ChampCoefficient> {
  late final TextEditingController _controller = TextEditingController(
    text: widget.valeur?.toString() ?? '',
  );

  @override
  void didUpdateWidget(_ChampCoefficient oldWidget) {
    super.didUpdateWidget(oldWidget);
    final attendu = widget.valeur?.toString() ?? '';
    if (widget.valeur != oldWidget.valeur && _controller.text != attendu) {
      _controller.text = attendu;
    }
  }

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return TextField(
      controller: _controller,
      keyboardType: const TextInputType.numberWithOptions(decimal: true),
      decoration: const InputDecoration(
        labelText: 'Coefficient',
        isDense: true,
      ),
      onChanged: (v) {
        final texte = v.trim().replaceAll(',', '.');
        widget.onChanged(texte.isEmpty ? null : num.tryParse(texte));
      },
    );
  }
}
