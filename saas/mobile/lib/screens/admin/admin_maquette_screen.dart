import 'package:flutter/material.dart';
import 'package:material_symbols_icons/symbols.dart';
import 'package:auditron_x_app/widgets/auditron_loader.dart';

import '../../services/admin_api_client.dart';
import '../../services/api_client.dart';
import '../../theme.dart';
import '../../widgets/admin/admin_field_spec.dart';
import '../../widgets/admin/admin_select_field.dart';
import '../../widgets/auditron_app_bar.dart';

/// Maquette d'une classe — équivalent mobile de `MaquettePage.jsx` : les
/// modules qu'elle suit, leurs crédits, leurs heures, l'enseignant qui signe
/// et les trimestres où chacun est programmé.
///
/// La programmation par trimestre n'est pas un détail de confort : c'est elle
/// qui produit les tirets du bulletin annuel — un module non ouvert au premier
/// trimestre n'y a pas un zéro, il en sort — et c'est elle qui décide des
/// modules exclus des totaux, comme le stage de deuxième année dont le crédit
/// s'imprime entre parenthèses.
///
/// Les lignes sont modifiées en mémoire puis enregistrées en un envoi : une
/// requête par case cochée rendrait l'écran inutilisable sur les connexions
/// que l'on trouve dans les établissements.
class AdminMaquetteScreen extends StatefulWidget {
  final int classeId;
  final String? classeLibelle;

  const AdminMaquetteScreen({
    super.key,
    required this.classeId,
    this.classeLibelle,
  });

  @override
  State<AdminMaquetteScreen> createState() => _AdminMaquetteScreenState();
}

class _AdminMaquetteScreenState extends State<AdminMaquetteScreen> {
  static final _enseignantField = AdminFieldSpec(
    key: 'enseignant_id',
    label: 'Enseignant',
    type: AdminFieldType.select,
    optionsEndpoint: '/personnel',
    optionLabel: (e) => '${e['nom']}',
  );

  Map<String, dynamic>? _maquette;
  List<Map<String, dynamic>> _lignes = [];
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
        '/classes/${widget.classeId}/maquette',
      );
      if (!mounted) return;
      setState(() {
        _maquette = Map<String, dynamic>.from(data as Map);
        _lignes = _lire(_maquette!);
        _modifie = false;
      });
    } on ApiException catch (e) {
      if (mounted) setState(() => _erreur = e.message);
    }
  }

  static List<Map<String, dynamic>> _lire(Map<String, dynamic> maquette) =>
      (maquette['lignes'] as List? ?? const [])
          .whereType<Map>()
          .map((l) => Map<String, dynamic>.from(l))
          .toList();

  void _definir(dynamic moduleId, String champ, dynamic valeur) {
    setState(() {
      for (final ligne in _lignes) {
        if (ligne['module_id'] == moduleId) ligne[champ] = valeur;
      }
      _modifie = true;
    });
  }

  void _basculerTrimestre(dynamic moduleId, int trimestre) {
    setState(() {
      for (final ligne in _lignes) {
        if (ligne['module_id'] != moduleId) continue;
        final trimestres = (ligne['trimestres'] as List? ?? const [])
            .map((t) => (t as num).toInt())
            .toList();
        if (trimestres.contains(trimestre)) {
          trimestres.remove(trimestre);
        } else {
          trimestres.add(trimestre);
          trimestres.sort();
        }
        ligne['trimestres'] = trimestres;
      }
      _modifie = true;
    });
  }

  Future<void> _initialiser({required bool rafraichir}) async {
    setState(() => _busy = true);
    try {
      final data = await AdminApiClient.instance.post(
        '/classes/${widget.classeId}/maquette/initialiser',
        {'rafraichir': rafraichir},
      );
      if (!mounted) return;
      final maquette = Map<String, dynamic>.from(data as Map);
      setState(() {
        _maquette = maquette;
        _lignes = _lire(maquette);
        _modifie = false;
      });
      final bilan = maquette['bilan'] is Map ? maquette['bilan'] as Map : null;
      _signaler(
        '${bilan?['ajoutes'] ?? 0} module(s) ajouté(s), '
        '${bilan?['completes'] ?? 0} complété(s).',
        succes: true,
      );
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
        '/classes/${widget.classeId}/maquette',
        {
          'lignes': [
            for (final l in _lignes)
              {
                'module_id': l['module_id'],
                'credit': l['credit'],
                'volume_horaire': l['volume_horaire'],
                'enseignant_id': l['enseignant_id'],
                'trimestres': l['trimestres'] ?? const [],
                'ordre': l['ordre'],
              },
          ],
        },
      );
      if (!mounted) return;
      final maquette = Map<String, dynamic>.from(data as Map);
      setState(() {
        _maquette = maquette;
        _lignes = _lire(maquette);
        _modifie = false;
      });
      _signaler('Maquette enregistrée.', succes: true);
    } on ApiException catch (e) {
      _signaler(e.message);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _retirer(Map<String, dynamic> ligne) async {
    final confirme = await showDialog<bool>(
      context: context,
      builder: (_) => AlertDialog(
        title: const Text('Retirer de la maquette ?'),
        content: Text('${ligne['code']} · ${ligne['intitule']}'),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context, false),
            child: const Text('Annuler'),
          ),
          TextButton(
            onPressed: () => Navigator.pop(context, true),
            child: const Text('Retirer'),
          ),
        ],
      ),
    );
    if (confirme != true) return;

    try {
      await AdminApiClient.instance.delete(
        '/classes/${widget.classeId}/maquette/${ligne['module_id']}',
      );
      await _charger();
    } on ApiException catch (e) {
      _signaler(e.message);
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
    final classe = _maquette?['classe'] is Map
        ? _maquette!['classe'] as Map
        : null;
    final totaux = _maquette?['totaux'] is Map
        ? _maquette!['totaux'] as Map
        : null;
    final nombreTrimestres =
        (_maquette?['nombre_trimestres'] as num?)?.toInt() ?? 3;

    return Scaffold(
      appBar: buildAuditronAppBar(
        context,
        title:
            'Maquette · ${classe?['code'] ?? widget.classeLibelle ?? ''}'.trim(),
        subtitle: [
          classe?['nom'],
          classe?['niveau'],
          if (classe?['specialite'] is Map) classe!['specialite']['code'],
        ].where((v) => v != null && '$v'.isNotEmpty).join(' · '),
      ),
      body: _erreur != null
          ? ListView(
              children: [
                Padding(
                  padding: const EdgeInsets.all(24),
                  child: Text(_erreur!),
                ),
              ],
            )
          : _maquette == null
          ? const Center(child: AuditronLoaderLogo(height: 64))
          : RefreshIndicator(
              onRefresh: _charger,
              child: ListView(
                padding: const EdgeInsets.fromLTRB(16, 12, 16, 24),
                children: [
                  if (_maquette!['obstacle'] != null)
                    Card(
                      color: AuditronColors.gold100,
                      child: Padding(
                        padding: const EdgeInsets.all(12),
                        child: Text(
                          'Maquette indisponible : ${_maquette!['obstacle']}.',
                          style: const TextStyle(color: Color(0xFF92400E)),
                        ),
                      ),
                    ),
                  Wrap(
                    spacing: 8,
                    runSpacing: 8,
                    children: [
                      OutlinedButton.icon(
                        onPressed: _busy
                            ? null
                            : () => _initialiser(rafraichir: false),
                        icon: const Icon(Symbols.playlist_add_rounded, size: 18),
                        label: const Text('Reprendre le référentiel'),
                      ),
                      OutlinedButton.icon(
                        onPressed: _busy
                            ? null
                            : () => _initialiser(rafraichir: true),
                        icon: const Icon(Symbols.sync_rounded, size: 18),
                        label: const Text('Réaligner crédits et heures'),
                      ),
                      FilledButton.icon(
                        onPressed: _busy || !_modifie ? null : _enregistrer,
                        icon: const Icon(Symbols.save_rounded, size: 18),
                        label: Text(
                          _busy ? 'Enregistrement…' : 'Enregistrer',
                        ),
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
                  if (totaux != null)
                    Card(
                      child: Padding(
                        padding: const EdgeInsets.all(12),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              '${totaux['modules_programmes']} module(s) programmé(s)'
                              '${totaux['modules'] != totaux['modules_programmes'] ? ' sur ${totaux['modules']}' : ''}'
                              ' · ${totaux['credits']} crédit(s)'
                              ' · ${totaux['volume_horaire']} h',
                              style: const TextStyle(
                                color: AuditronColors.ink700,
                              ),
                            ),
                            if ((totaux['credits_manquants'] as num? ?? 0) > 0)
                              Padding(
                                padding: const EdgeInsets.only(top: 4),
                                child: Text(
                                  '${totaux['credits_manquants']} module(s) sans crédit — '
                                  'la moyenne générale les ignorera',
                                  style: const TextStyle(
                                    color: AuditronColors.orange700,
                                  ),
                                ),
                              ),
                          ],
                        ),
                      ),
                    ),
                  const SizedBox(height: 8),
                  if (_lignes.isEmpty)
                    const Card(
                      child: Padding(
                        padding: EdgeInsets.all(20),
                        child: Text(
                          'Aucun module. « Reprendre le référentiel » y verse '
                          'ceux de la spécialité.',
                        ),
                      ),
                    ),
                  for (var i = 0; i < _lignes.length; i++) ...[
                    if (i == 0 || _lignes[i]['bloc'] != _lignes[i - 1]['bloc'])
                      Padding(
                        padding: const EdgeInsets.fromLTRB(4, 12, 4, 6),
                        child: Text(
                          '${_lignes[i]['bloc_libelle'] ?? _lignes[i]['bloc'] ?? ''}'
                              .toUpperCase(),
                          style: const TextStyle(
                            fontSize: 11,
                            fontWeight: FontWeight.w700,
                            letterSpacing: 0.5,
                            color: AuditronColors.brand700,
                          ),
                        ),
                      ),
                    _LigneMaquette(
                      ligne: _lignes[i],
                      nombreTrimestres: nombreTrimestres,
                      enseignantField: _enseignantField,
                      onChanged: (champ, valeur) =>
                          _definir(_lignes[i]['module_id'], champ, valeur),
                      onToggleTrimestre: (t) =>
                          _basculerTrimestre(_lignes[i]['module_id'], t),
                      onRetirer: () => _retirer(_lignes[i]),
                    ),
                  ],
                ],
              ),
            ),
    );
  }
}

/// Une ligne de maquette : crédit, volume horaire, enseignant et trimestres.
class _LigneMaquette extends StatelessWidget {
  final Map<String, dynamic> ligne;
  final int nombreTrimestres;
  final AdminFieldSpec enseignantField;
  final void Function(String champ, dynamic valeur) onChanged;
  final ValueChanged<int> onToggleTrimestre;
  final VoidCallback onRetirer;

  const _LigneMaquette({
    required this.ligne,
    required this.nombreTrimestres,
    required this.enseignantField,
    required this.onChanged,
    required this.onToggleTrimestre,
    required this.onRetirer,
  });

  @override
  Widget build(BuildContext context) {
    final trimestres = (ligne['trimestres'] as List? ?? const [])
        .map((t) => (t as num).toInt())
        .toSet();
    final nonProgramme = trimestres.isEmpty;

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
                    '${ligne['code']} · ${ligne['intitule']}',
                    style: TextStyle(
                      fontWeight: FontWeight.w600,
                      color: nonProgramme
                          ? AuditronColors.ink500
                          : AuditronColors.ink900,
                    ),
                  ),
                ),
                IconButton(
                  tooltip: 'Retirer de la maquette',
                  icon: const Icon(Symbols.delete_rounded, size: 20),
                  onPressed: onRetirer,
                ),
              ],
            ),
            if (nonProgramme)
              const Text(
                'non programmé',
                style: TextStyle(fontSize: 11, color: AuditronColors.ink500),
              ),
            const SizedBox(height: 8),
            Row(
              children: [
                Expanded(
                  child: _ChampNombre(
                    label: 'Crédit',
                    valeur: ligne['credit'],
                    alerte: ligne['credit'] == null,
                    onChanged: (v) => onChanged('credit', v),
                  ),
                ),
                const SizedBox(width: 8),
                Expanded(
                  child: _ChampNombre(
                    label: 'Volume horaire',
                    valeur: ligne['volume_horaire'],
                    onChanged: (v) => onChanged('volume_horaire', v),
                  ),
                ),
              ],
            ),
            const SizedBox(height: 8),
            AdminSelectField(
              field: enseignantField,
              value: ligne['enseignant_id'],
              onChanged: (v) => onChanged('enseignant_id', v),
            ),
            const SizedBox(height: 4),
            Row(
              children: [
                const Text(
                  'Programmé :',
                  style: TextStyle(
                    fontSize: 12,
                    color: AuditronColors.ink500,
                  ),
                ),
                const SizedBox(width: 8),
                for (var t = 1; t <= nombreTrimestres; t++)
                  Padding(
                    padding: const EdgeInsets.only(right: 6),
                    child: FilterChip(
                      label: Text('T$t'),
                      selected: trimestres.contains(t),
                      onSelected: (_) => onToggleTrimestre(t),
                    ),
                  ),
              ],
            ),
          ],
        ),
      ),
    );
  }
}

/// Saisie numérique d'une ligne de maquette : vide vaut `null`, pas zéro — un
/// crédit absent et un crédit nul ne se comportent pas pareil au bulletin.
class _ChampNombre extends StatefulWidget {
  final String label;
  final dynamic valeur;
  final bool alerte;
  final ValueChanged<num?> onChanged;

  const _ChampNombre({
    required this.label,
    required this.valeur,
    required this.onChanged,
    this.alerte = false,
  });

  @override
  State<_ChampNombre> createState() => _ChampNombreState();
}

class _ChampNombreState extends State<_ChampNombre> {
  late final TextEditingController _controller = TextEditingController(
    text: widget.valeur?.toString() ?? '',
  );

  @override
  void didUpdateWidget(_ChampNombre oldWidget) {
    super.didUpdateWidget(oldWidget);
    // Un « Réaligner crédits et heures » remplace les valeurs côté serveur :
    // le champ doit suivre, sans écraser une frappe en cours.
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
      keyboardType: TextInputType.number,
      decoration: InputDecoration(
        labelText: widget.label,
        isDense: true,
        helperText: widget.alerte ? 'à saisir' : null,
        helperStyle: const TextStyle(color: AuditronColors.orange700),
      ),
      onChanged: (v) {
        final texte = v.trim();
        widget.onChanged(texte.isEmpty ? null : num.tryParse(texte));
      },
    );
  }
}
