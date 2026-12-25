import 'package:flutter/material.dart';
import 'package:material_symbols_icons/symbols.dart';
import 'package:provider/provider.dart';
import '../../models/enseignant.dart';
import '../../services/admin_api_client.dart';
import '../../services/admin_session.dart';
import '../../services/ble_service.dart';
import '../../services/offline/offline_cache.dart';
import '../../theme.dart';
import '../scan_screen.dart';

/// Scan depuis le dashboard back-office (§admin-mobile), compte `User` —
/// deux usages : sa propre présence (nécessite un Enseignant lié, voir
/// `User::enseignant`) et le scan par procuration au nom d'un tiers.
class AdminScanScreen extends StatelessWidget {
  const AdminScanScreen({super.key});

  @override
  Widget build(BuildContext context) {
    return DefaultTabController(
      length: 2,
      child: Column(
        children: [
          const TabBar(
            tabs: [
              Tab(text: 'Ma présence'),
              Tab(text: 'Procuration'),
            ],
          ),
          const Expanded(
            child: TabBarView(
              children: [_AdminSelfScanTab(), _AdminProxyScanTab()],
            ),
          ),
        ],
      ),
    );
  }
}

class _AdminSelfScanTab extends StatelessWidget {
  const _AdminSelfScanTab();

  void _openSelfScan(BuildContext context) {
    // L'admin backoffice est un `User` : /me ne porte que son nom, pas de
    // matricule — le libellé se réduit donc au nom.
    final nom = context.read<AdminSession>().nom;
    Navigator.of(context).push(
      MaterialPageRoute(
        builder: (_) => ScanScreen(
          title: 'Scanner ma présence',
          type: 'scan',
          tokenProvider: () => AdminApiClient.instance.token,
          teacherLabel: BleService.formatTeacherLabel(nom),
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final session = context.watch<AdminSession>();
    final rawEnseignantId = session.user?['enseignant_id'];
    final enseignantId = rawEnseignantId is num
        ? rawEnseignantId.toInt()
        : int.tryParse(rawEnseignantId?.toString() ?? '');

    return ListView(
      padding: const EdgeInsets.all(24),
      children: [
        Padding(
          padding: const EdgeInsets.symmetric(vertical: 20),
          child: Column(
            children: [
              Text(
                'Bonjour, ${session.nom}',
                style: Theme.of(context).textTheme.titleLarge,
              ),
              const SizedBox(height: 24),
              if (enseignantId != null)
                FilledButton.icon(
                  onPressed: () => _openSelfScan(context),
                  icon: const Icon(Symbols.qr_code_scanner_rounded),
                  label: const Text('Scanner ma présence'),
                  style: FilledButton.styleFrom(
                    padding: const EdgeInsets.symmetric(
                      horizontal: 32,
                      vertical: 20,
                    ),
                  ),
                )
              else
                const Text(
                  'Ce compte n\'est lié à aucune fiche enseignant : contactez l\'administration pour pouvoir scanner votre propre présence.',
                  textAlign: TextAlign.center,
                ),
            ],
          ),
        ),
        if (enseignantId != null)
          _AdminAssiduiteCard(enseignantId: enseignantId),
      ],
    );
  }
}

class _AdminAssiduiteCard extends StatefulWidget {
  final int enseignantId;

  const _AdminAssiduiteCard({required this.enseignantId});

  @override
  State<_AdminAssiduiteCard> createState() => _AdminAssiduiteCardState();
}

class _AdminAssiduiteCardState extends State<_AdminAssiduiteCard> {
  late Future<Map<String, dynamic>> _future;

  @override
  void initState() {
    super.initState();
    _future = _load();
  }

  Future<Map<String, dynamic>> _load() async {
    final data = await OfflineCache.instance.readThrough(
      'admin_self_assiduite_${widget.enseignantId}',
      () => AdminApiClient.instance.get(
        '/personnel/${widget.enseignantId}/assiduite',
      ),
    );
    return Map<String, dynamic>.from(data as Map);
  }

  void _refresh() => setState(() => _future = _load());

  @override
  Widget build(BuildContext context) {
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: FutureBuilder<Map<String, dynamic>>(
          future: _future,
          builder: (context, snapshot) {
            if (snapshot.connectionState != ConnectionState.done) {
              return const SizedBox(
                height: 72,
                child: Center(
                  child: CircularProgressIndicator(strokeWidth: 2.5),
                ),
              );
            }

            if (snapshot.hasError || snapshot.data == null) {
              return Row(
                children: [
                  const Icon(Symbols.cloud_off_rounded, color: AuditronColors.ink500),
                  const SizedBox(width: 10),
                  const Expanded(
                    child: Text(
                      'Assiduité indisponible.',
                      style: TextStyle(color: AuditronColors.ink500),
                    ),
                  ),
                  TextButton(
                    onPressed: _refresh,
                    child: const Text('Réessayer'),
                  ),
                ],
              );
            }

            final data = snapshot.data!;
            final rateValue = data['taux_assiduite'];
            final rate = rateValue is num
                ? rateValue.toDouble()
                : double.tryParse('$rateValue') ?? 0;
            final daysExpected = data['jours_attendus'] as num? ?? 0;
            final daysPresent = data['jours_presents'] as num? ?? 0;
            final color = rate >= 75
                ? AuditronColors.brand700
                : rate >= 50
                ? AuditronColors.gold600
                : Colors.red.shade700;

            return Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  children: [
                    const Expanded(
                      child: Text(
                        'Mon assiduité · mois en cours',
                        style: TextStyle(
                          fontWeight: FontWeight.w700,
                          color: AuditronColors.ink900,
                        ),
                      ),
                    ),
                    IconButton(
                      onPressed: _refresh,
                      icon: const Icon(Symbols.refresh_rounded, size: 20),
                      color: AuditronColors.ink500,
                      tooltip: 'Actualiser',
                    ),
                  ],
                ),
                if (daysExpected == 0)
                  const Text(
                    '— · Aucun jour attendu ce mois-ci.',
                    style: TextStyle(
                      color: AuditronColors.ink500,
                      fontWeight: FontWeight.w700,
                    ),
                  )
                else ...[
                  Row(
                    children: [
                      Text(
                        '${rate.toStringAsFixed(rate % 1 == 0 ? 0 : 1)} %',
                        style: TextStyle(
                          fontSize: 32,
                          fontWeight: FontWeight.w800,
                          color: color,
                        ),
                      ),
                      const SizedBox(width: 10),
                      // Même cause qu'AssiduiteMensuelleCard : le taux occupe
                      // 32px de haut et l'essentiel de la largeur.
                      Flexible(
                        child: Text(
                          '$daysPresent / $daysExpected jours',
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: const TextStyle(color: AuditronColors.ink500),
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 8),
                  ClipRRect(
                    borderRadius: BorderRadius.circular(6),
                    child: LinearProgressIndicator(
                      value: (rate / 100).clamp(0, 1),
                      minHeight: 8,
                      backgroundColor: AuditronColors.ink100,
                      valueColor: AlwaysStoppedAnimation(color),
                    ),
                  ),
                ],
              ],
            );
          },
        ),
      ),
    );
  }
}

class _AdminProxyScanTab extends StatefulWidget {
  const _AdminProxyScanTab();

  @override
  State<_AdminProxyScanTab> createState() => _AdminProxyScanTabState();
}

class _AdminProxyScanTabState extends State<_AdminProxyScanTab> {
  final _searchController = TextEditingController();
  final _motifController = TextEditingController();
  Enseignant? _selected;
  List<Enseignant> _resultats = [];
  bool _searching = false;

  Future<void> _search(String query) async {
    setState(() => _searching = true);
    try {
      final data = await _searchPersonnel(query);
      final list = data
          .map((e) => Enseignant.fromJson(e as Map<String, dynamic>))
          .toList();
      setState(() => _resultats = list);
    } finally {
      if (mounted) setState(() => _searching = false);
    }
  }

  Future<List<dynamic>> _searchPersonnel(String query) async {
    try {
      final data = await OfflineCache.instance.readThrough(
        'admin_personnel_search_$query',
        () => AdminApiClient.instance.get(
          '/personnel',
          query: {'q': query, 'per_page': '20'},
        ),
      );
      return data is Map && data['data'] is List
          ? data['data'] as List<dynamic>
          : const [];
    } catch (_) {
      final cached = await OfflineCache.instance.read('admin_personnel');
      final list = cached is Map && cached['data'] is List
          ? cached['data'] as List<dynamic>
          : (cached is List ? cached : const []);
      final normalized = query.trim().toLowerCase();
      return list
          .where((entry) {
            if (entry is! Map) return false;
            return ['nom', 'matricule', 'section', 'tel'].any(
              (key) => '${entry[key] ?? ''}'.toLowerCase().contains(normalized),
            );
          })
          .take(20)
          .toList();
    }
  }

  void _startScan() {
    if (_selected == null || _motifController.text.trim().isEmpty) return;

    Navigator.of(context).push(
      MaterialPageRoute(
        builder: (_) => ScanScreen(
          title: 'Scan par procuration — ${_selected!.nom}',
          type: 'admin_proxy',
          enseignantId: _selected!.id,
          motif: _motifController.text.trim(),
          tokenProvider: () => AdminApiClient.instance.token,
          teacherLabel: BleService.formatTeacherLabel(
            _selected!.nom,
            _selected!.matricule,
          ),
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final canScan =
        _selected != null && _motifController.text.trim().isNotEmpty;

    return Padding(
      padding: const EdgeInsets.all(16),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          const Text(
            'Sélectionnez l\'enseignant concerné, puis indiquez le motif avant de scanner.',
          ),
          const SizedBox(height: 16),
          TextField(
            controller: _searchController,
            decoration: const InputDecoration(
              labelText: 'Rechercher un enseignant',
              suffixIcon: Icon(Symbols.search_rounded),
              border: OutlineInputBorder(),
            ),
            onChanged: (v) => v.length >= 2 ? _search(v) : null,
          ),
          const SizedBox(height: 8),
          if (_searching) const LinearProgressIndicator(),
          if (_selected == null)
            Expanded(
              child: ListView.builder(
                itemCount: _resultats.length,
                itemBuilder: (context, i) {
                  final e = _resultats[i];
                  return ListTile(
                    title: Text(e.nom),
                    subtitle: Text(
                      '${e.matricule}${e.section != null ? ' — ${e.section}' : ''}',
                    ),
                    onTap: () => setState(() => _selected = e),
                  );
                },
              ),
            )
          else ...[
            Card(
              child: ListTile(
                title: Text(_selected!.nom),
                subtitle: Text(_selected!.matricule),
                trailing: IconButton(
                  icon: const Icon(Symbols.close_rounded),
                  onPressed: () => setState(() => _selected = null),
                ),
              ),
            ),
            const SizedBox(height: 16),
            TextField(
              controller: _motifController,
              decoration: const InputDecoration(
                labelText: 'Motif (obligatoire)',
                border: OutlineInputBorder(),
              ),
              onChanged: (_) => setState(() {}),
            ),
            const Spacer(),
            FilledButton.icon(
              onPressed: canScan ? _startScan : null,
              icon: const Icon(Symbols.qr_code_scanner_rounded),
              label: const Text('Scanner le QR'),
            ),
          ],
        ],
      ),
    );
  }
}
