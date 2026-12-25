import 'package:file_picker/file_picker.dart';
import 'package:material_symbols_icons/symbols.dart';
import 'package:auditron_x_app/widgets/auditron_loader.dart';
import 'package:flutter/material.dart';

import '../../services/admin_api_client.dart';
import '../../services/api_client.dart';
import '../../theme.dart';
import '../../utils/date_format_utils.dart';

/// Mises à jour OTA des bornes relais — équivalent mobile de
/// `FirmwaresPage.jsx` : envoi d'un `firmware.bin` par borne, puis
/// activation. La borne vérifie son manifest toutes les 10 minutes
/// (`OTA_CHECK_INTERVAL_MS` côté firmware) et se met à jour d'elle-même.
class AdminFirmwaresScreen extends StatefulWidget {
  const AdminFirmwaresScreen({super.key});

  @override
  State<AdminFirmwaresScreen> createState() => _AdminFirmwaresScreenState();
}

class _AdminFirmwaresScreenState extends State<AdminFirmwaresScreen> {
  List<Map<String, dynamic>> _bornes = const [];
  List<Map<String, dynamic>> _firmwares = const [];
  bool _chargement = true;
  bool _busy = false;
  String? _erreur;

  @override
  void initState() {
    super.initState();
    _charger();
  }

  Future<void> _charger() async {
    setState(() {
      _chargement = true;
      _erreur = null;
    });
    try {
      final devices = await AdminApiClient.instance.get(
        '/devices',
        query: const {'device_type': 'relay_gateway', 'revoked': '0'},
      );
      final firmwares = await AdminApiClient.instance.get('/firmwares');
      if (!mounted) return;
      setState(() {
        _bornes = _lignes(devices is Map ? devices['data'] : devices);
        _firmwares = _lignes(firmwares);
      });
    } on ApiException catch (e) {
      if (mounted) setState(() => _erreur = e.message);
    } finally {
      if (mounted) setState(() => _chargement = false);
    }
  }

  static List<Map<String, dynamic>> _lignes(dynamic data) => data is List
      ? data.whereType<Map>().map((r) => Map<String, dynamic>.from(r)).toList()
      : const [];

  /// La version déployée d'une borne : le firmware actif qui la désigne.
  Map<dynamic, String> get _actifsParBorne => {
    for (final f in _firmwares)
      if (f['is_active'] == true) f['device_id']: '${f['version']}',
  };

  Future<void> _envoyer() async {
    final resultat = await showModalBottomSheet<Map<String, dynamic>>(
      context: context,
      isScrollControlled: true,
      builder: (_) => _FormulaireEnvoi(bornes: _bornes),
    );
    if (resultat == null) return;

    setState(() => _busy = true);
    try {
      await AdminApiClient.instance.sendMultipart(
        '/firmwares',
        fileField: 'firmware',
        fileBytes: resultat['bytes'] as List<int>,
        filename: resultat['filename'] as String,
        fields: {
          'device_id': '${resultat['device_id']}',
          'version': '${resultat['version']}',
          'release_notes': '${resultat['release_notes'] ?? ''}',
        },
      );
      _signaler(
        'Firmware envoyé. Activez-le pour déployer la mise à jour sur la borne.',
        succes: true,
      );
      await _charger();
    } on ApiException catch (e) {
      _signaler(e.message);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _activer(Map<String, dynamic> f) async {
    final ok = await showDialog<bool>(
      context: context,
      builder: (_) => AlertDialog(
        title: const Text('Activer ce firmware'),
        content: Text(
          'Déployer la v${f['version']} sur '
          '${f['device']?['device_uuid'] ?? 'cette borne'} ? La borne '
          'l’installera à sa prochaine vérification (10 min max) puis '
          'redémarrera.',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context, false),
            child: const Text('Annuler'),
          ),
          TextButton(
            onPressed: () => Navigator.pop(context, true),
            child: const Text('Activer'),
          ),
        ],
      ),
    );
    if (ok == true) await _appel('/firmwares/${f['id']}/activate');
  }

  Future<void> _desactiver(Map<String, dynamic> f) =>
      _appel('/firmwares/${f['id']}/deactivate');

  Future<void> _supprimer(Map<String, dynamic> f) async {
    final ok = await showDialog<bool>(
      context: context,
      builder: (_) => AlertDialog(
        title: const Text('Supprimer ce firmware ?'),
        content: Text('v${f['version']}'),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context, false),
            child: const Text('Annuler'),
          ),
          TextButton(
            onPressed: () => Navigator.pop(context, true),
            child: const Text('Supprimer'),
          ),
        ],
      ),
    );
    if (ok != true) return;

    setState(() => _busy = true);
    try {
      await AdminApiClient.instance.delete('/firmwares/${f['id']}');
      await _charger();
    } on ApiException catch (e) {
      _signaler(e.message);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _appel(String chemin) async {
    setState(() => _busy = true);
    try {
      await AdminApiClient.instance.post(chemin, const {});
      await _charger();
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
    final actifs = _actifsParBorne;

    return RefreshIndicator(
      onRefresh: _charger,
      child: ListView(
        padding: const EdgeInsets.fromLTRB(16, 16, 16, 24),
        children: [
          Text(
            'Mises à jour firmware (OTA)',
            style: Theme.of(context).textTheme.titleLarge,
          ),
          const SizedBox(height: 8),
          FilledButton.icon(
            onPressed: _busy || _bornes.isEmpty ? null : _envoyer,
            icon: const Icon(Symbols.upload_file_rounded, size: 18),
            label: const Text('Envoyer un firmware'),
          ),
          if (_busy)
            const Padding(
              padding: EdgeInsets.only(top: 12),
              child: LinearProgressIndicator(),
            ),
          if (_erreur != null)
            Card(
              margin: const EdgeInsets.only(top: 12),
              child: ListTile(
                title: Text(_erreur!),
                trailing: IconButton(
                  icon: const Icon(Symbols.refresh_rounded),
                  onPressed: _charger,
                ),
              ),
            ),
          if (_chargement)
            const Padding(
              padding: EdgeInsets.all(24),
              child: Center(child: AuditronLoaderLogo(height: 64)),
            ),

          const _Titre('Bornes'),
          if (_bornes.isEmpty && !_chargement)
            const Card(
              child: Padding(
                padding: EdgeInsets.all(20),
                child: Text('Aucune borne active.'),
              ),
            ),
          for (final d in _bornes)
            Card(
              margin: const EdgeInsets.only(bottom: 8),
              child: ListTile(
                leading: const Icon(
                  Symbols.router_rounded,
                  color: AuditronColors.brand700,
                ),
                title: Text(
                  '${d['device_uuid']}',
                  style: const TextStyle(fontSize: 13),
                  overflow: TextOverflow.ellipsis,
                ),
                subtitle: Text(
                  'Installée ${d['firmware_version'] ?? '—'} · '
                  'Déployée ${actifs[d['id']] ?? '—'}\n'
                  'Vérifiée ${d['firmware_checked_at'] == null ? 'jamais' : formatDateTime('${d['firmware_checked_at']}')}',
                ),
                isThreeLine: true,
                trailing: _EtatBorne(
                  installee: d['firmware_version']?.toString(),
                  deployee: actifs[d['id']],
                ),
              ),
            ),

          const _Titre('Firmwares'),
          if (_firmwares.isEmpty && !_chargement)
            const Card(
              child: Padding(
                padding: EdgeInsets.all(20),
                child: Text('Aucun firmware envoyé.'),
              ),
            ),
          for (final f in _firmwares)
            Card(
              margin: const EdgeInsets.only(bottom: 8),
              child: ListTile(
                leading: Icon(
                  f['is_active'] == true
                      ? Symbols.cloud_done_rounded
                      : Symbols.cloud_upload_rounded,
                  color: f['is_active'] == true
                      ? AuditronColors.brand700
                      : AuditronColors.ink500,
                ),
                title: Text('v${f['version']}'),
                subtitle: Text(
                  '${f['device']?['device_uuid'] ?? '—'}\n'
                  '${((f['size_bytes'] as num? ?? 0) / 1048576).toStringAsFixed(2)} Mo · '
                  'SHA ${'${f['sha256'] ?? ''}'.padRight(12).substring(0, 12)}…\n'
                  '${formatDateTime('${f['created_at']}')}'
                  '${f['uploader'] != null ? ' · ${f['uploader']['name']}' : ''}'
                  '${f['release_notes'] != null && '${f['release_notes']}'.isNotEmpty ? '\n${f['release_notes']}' : ''}',
                  style: const TextStyle(fontSize: 12),
                ),
                isThreeLine: true,
                trailing: PopupMenuButton<String>(
                  enabled: !_busy,
                  onSelected: (v) => switch (v) {
                    'activer' => _activer(f),
                    'desactiver' => _desactiver(f),
                    _ => _supprimer(f),
                  },
                  itemBuilder: (_) => f['is_active'] == true
                      ? const [
                          PopupMenuItem(
                            value: 'desactiver',
                            child: Text('Désactiver'),
                          ),
                        ]
                      : const [
                          PopupMenuItem(
                            value: 'activer',
                            child: Text('Activer'),
                          ),
                          PopupMenuItem(
                            value: 'supprimer',
                            child: Text('Supprimer'),
                          ),
                        ],
                ),
              ),
            ),
        ],
      ),
    );
  }
}

class _Titre extends StatelessWidget {
  final String texte;
  const _Titre(this.texte);

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.fromLTRB(4, 16, 4, 8),
    child: Text(
      texte.toUpperCase(),
      style: const TextStyle(
        fontSize: 11,
        fontWeight: FontWeight.w700,
        letterSpacing: 0.5,
        color: AuditronColors.brand700,
      ),
    ),
  );
}

/// À jour, en attente, ou aucun déploiement : l'écart entre la version
/// installée sur la borne et celle qu'on lui a désignée.
class _EtatBorne extends StatelessWidget {
  final String? installee;
  final String? deployee;

  const _EtatBorne({required this.installee, required this.deployee});

  @override
  Widget build(BuildContext context) {
    if (deployee == null) {
      return const Text(
        'Aucun\ndéploiement',
        textAlign: TextAlign.right,
        style: TextStyle(fontSize: 11, color: AuditronColors.ink500),
      );
    }
    final aJour = deployee == installee;
    return Text(
      aJour ? 'À jour' : 'Mise à jour\nen attente',
      textAlign: TextAlign.right,
      style: TextStyle(
        fontSize: 11,
        fontWeight: FontWeight.w600,
        color: aJour ? AuditronColors.brand700 : AuditronColors.gold600,
      ),
    );
  }
}

/// Borne, version, notes et le `.bin` : la version saisie doit être celle que
/// le firmware annonce (`FIRMWARE_VERSION`), sinon la borne se croira
/// toujours en retard.
class _FormulaireEnvoi extends StatefulWidget {
  final List<Map<String, dynamic>> bornes;

  const _FormulaireEnvoi({required this.bornes});

  @override
  State<_FormulaireEnvoi> createState() => _FormulaireEnvoiState();
}

class _FormulaireEnvoiState extends State<_FormulaireEnvoi> {
  final _formKey = GlobalKey<FormState>();
  final _versionController = TextEditingController();
  final _notesController = TextEditingController();
  dynamic _deviceId;
  PlatformFile? _fichier;

  @override
  void dispose() {
    _versionController.dispose();
    _notesController.dispose();
    super.dispose();
  }

  Future<void> _choisir() async {
    final result = await FilePicker.platform.pickFiles(
      type: FileType.custom,
      allowedExtensions: const ['bin'],
      withData: true,
    );
    final picked = result?.files.single;
    if (picked?.bytes != null) setState(() => _fichier = picked);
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
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Text(
                'Envoyer un firmware',
                style: Theme.of(context).textTheme.titleLarge,
              ),
              const SizedBox(height: 16),
              DropdownButtonFormField<dynamic>(
                initialValue: _deviceId,
                decoration: const InputDecoration(labelText: 'Borne *'),
                isExpanded: true,
                items: [
                  for (final d in widget.bornes)
                    DropdownMenuItem(
                      value: d['id'],
                      child: Text(
                        '${d['device_uuid']}',
                        overflow: TextOverflow.ellipsis,
                      ),
                    ),
                ],
                onChanged: (v) => setState(() => _deviceId = v),
                validator: (v) => v == null ? 'Champ requis' : null,
              ),
              const SizedBox(height: 12),
              TextFormField(
                controller: _versionController,
                decoration: const InputDecoration(
                  labelText: 'Version *',
                  hintText: 'ex. 1.1.0',
                  helperText: 'Identique à FIRMWARE_VERSION',
                ),
                validator: (v) =>
                    RegExp(r'^\d+\.\d+\.\d+$').hasMatch(v?.trim() ?? '')
                    ? null
                    : 'Format attendu : 1.1.0',
              ),
              const SizedBox(height: 12),
              TextFormField(
                controller: _notesController,
                decoration: const InputDecoration(
                  labelText: 'Notes de version',
                ),
              ),
              const SizedBox(height: 12),
              OutlinedButton.icon(
                onPressed: _choisir,
                icon: const Icon(Symbols.attach_file_rounded, size: 18),
                label: Text(_fichier?.name ?? 'Choisir firmware.bin'),
              ),
              const SizedBox(height: 16),
              FilledButton(
                onPressed: () {
                  if (!_formKey.currentState!.validate()) return;
                  if (_fichier?.bytes == null) {
                    ScaffoldMessenger.of(context).showSnackBar(
                      const SnackBar(
                        content: Text('Choisissez le fichier firmware.bin.'),
                      ),
                    );
                    return;
                  }
                  Navigator.pop(context, {
                    'device_id': _deviceId,
                    'version': _versionController.text.trim(),
                    'release_notes': _notesController.text.trim(),
                    'bytes': _fichier!.bytes!,
                    'filename': _fichier!.name,
                  });
                },
                child: const Text('Envoyer'),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
