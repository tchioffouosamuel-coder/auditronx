import 'package:flutter/material.dart';
import 'package:auditron_x_app/widgets/auditron_loader.dart';

import '../../services/admin_api_client.dart';
import '../../services/offline/offline_cache.dart';
import '../../theme.dart';

/// Statistiques pédagogiques par matière (phase 5) — équivalent mobile de
/// `StatsPedagogiePage.jsx` : recouvrement du programme, réussite et absences
/// d'élèves, pour les matières du périmètre de l'utilisateur. Lecture seule.
class AdminStatsPedagogieScreen extends StatefulWidget {
  const AdminStatsPedagogieScreen({super.key});

  @override
  State<AdminStatsPedagogieScreen> createState() => _AdminStatsPedagogieScreenState();
}

class _AdminStatsPedagogieScreenState extends State<AdminStatsPedagogieScreen> {
  int _trimestre = 1;
  String _systeme = ''; // '' = tous, 'apc', 'classique'
  late Future<Map<String, dynamic>> _future;

  @override
  void initState() {
    super.initState();
    _future = _load();
  }

  Future<Map<String, dynamic>> _load() async {
    final q = _systeme.isEmpty ? '' : '&systeme=$_systeme';
    final data = await OfflineCache.instance.readThrough(
      'admin_stats_pedagogie_${_trimestre}_$_systeme',
      () => AdminApiClient.instance.get('/stats/pedagogie?trimestre=$_trimestre$q'),
    );
    if (data is Map<String, dynamic>) return data;
    if (data is Map) return Map<String, dynamic>.from(data);
    return const {'disciplines': []};
  }

  Future<void> _refresh() async {
    setState(() => _future = _load());
    await _future;
  }

  void _setTrimestre(int? t) {
    if (t == null || t == _trimestre) return;
    setState(() {
      _trimestre = t;
      _future = _load();
    });
  }

  void _setSysteme(String? s) {
    if (s == null || s == _systeme) return;
    setState(() {
      _systeme = s;
      _future = _load();
    });
  }

  @override
  Widget build(BuildContext context) {
    return Column(
      children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 16, 16, 0),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                'Statistiques pédagogiques',
                style: Theme.of(context).textTheme.titleLarge,
              ),
              Wrap(
                spacing: 16,
                children: [
                  DropdownButton<int>(
                    value: _trimestre,
                    onChanged: _setTrimestre,
                    items: const [
                      DropdownMenuItem(value: 1, child: Text('Trimestre 1')),
                      DropdownMenuItem(value: 2, child: Text('Trimestre 2')),
                      DropdownMenuItem(value: 3, child: Text('Trimestre 3')),
                    ],
                  ),
                  DropdownButton<String>(
                    value: _systeme,
                    onChanged: _setSysteme,
                    items: const [
                      DropdownMenuItem(value: '', child: Text('Tous les systèmes')),
                      DropdownMenuItem(value: 'apc', child: Text('APC (/100)')),
                      DropdownMenuItem(value: 'classique', child: Text('Classique (/20)')),
                    ],
                  ),
                ],
              ),
            ],
          ),
        ),
        Expanded(
          child: RefreshIndicator(
            onRefresh: _refresh,
            child: FutureBuilder<Map<String, dynamic>>(
              future: _future,
              builder: (context, snapshot) {
                if (snapshot.connectionState != ConnectionState.done) {
                  return const Center(child: AuditronLoaderLogo(height: 64));
                }
                if (snapshot.hasError) {
                  return ListView(
                    children: [Padding(padding: const EdgeInsets.all(24), child: Text('Erreur : ${snapshot.error}'))],
                  );
                }

                final disciplines = (snapshot.data?['disciplines'] as List?) ?? const [];
                if (disciplines.isEmpty) {
                  return ListView(
                    children: const [
                      Padding(padding: EdgeInsets.all(24), child: Text('Aucune donnée pour ce trimestre.')),
                    ],
                  );
                }

                return ListView.separated(
                  padding: const EdgeInsets.all(16),
                  itemCount: disciplines.length,
                  separatorBuilder: (_, _) => const SizedBox(height: 8),
                  itemBuilder: (context, i) => _DisciplineCard(
                    data: disciplines[i] as Map<String, dynamic>,
                  ),
                );
              },
            ),
          ),
        ),
      ],
    );
  }
}

class _DisciplineCard extends StatelessWidget {
  const _DisciplineCard({required this.data});

  final Map<String, dynamic> data;

  @override
  Widget build(BuildContext context) {
    final recouvrement = (data['recouvrement'] as Map?) ?? const {};
    final reussite = (data['reussite'] as Map?) ?? const {};
    final assiduite = (data['assiduite'] as Map?) ?? const {};

    return Card(
      child: Padding(
        padding: const EdgeInsets.all(14),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Text(
                  '${data['code'] ?? ''}',
                  style: const TextStyle(fontWeight: FontWeight.w800, color: AuditronColors.ink900),
                ),
                const SizedBox(width: 8),
                Expanded(
                  child: Text(
                    '${data['nom'] ?? ''}',
                    style: const TextStyle(color: AuditronColors.ink500),
                    overflow: TextOverflow.ellipsis,
                  ),
                ),
              ],
            ),
            const SizedBox(height: 10),
            _Jauge(
              label: 'Recouvrement',
              taux: recouvrement['taux'] as int?,
              detail: '${recouvrement['realisees'] ?? 0}/${recouvrement['planifiees'] ?? 0} leçon(s)',
            ),
            const SizedBox(height: 8),
            _Jauge(
              label: 'Réussite',
              taux: reussite['taux'] as int?,
              detail: '${reussite['reussis'] ?? 0}/${reussite['notes'] ?? 0} note(s)',
            ),
            const SizedBox(height: 8),
            Row(
              children: [
                const Expanded(child: Text('Absences', style: TextStyle(color: AuditronColors.ink700))),
                Text(
                  '${assiduite['absences'] ?? 0}',
                  style: const TextStyle(fontWeight: FontWeight.w700, color: AuditronColors.ink900),
                ),
              ],
            ),
          ],
        ),
      ),
    );
  }
}

class _Jauge extends StatelessWidget {
  const _Jauge({required this.label, required this.taux, required this.detail});

  final String label;
  final int? taux;
  final String detail;

  @override
  Widget build(BuildContext context) {
    final valeur = taux ?? 0;
    final couleur = taux == null
        ? AuditronColors.ink500
        : valeur >= 75
            ? Colors.green.shade600
            : valeur >= 50
                ? Colors.amber.shade700
                : Colors.red.shade600;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Row(
          children: [
            Expanded(child: Text(label, style: const TextStyle(color: AuditronColors.ink700))),
            Text(
              taux == null ? '—' : '$valeur%',
              style: TextStyle(fontWeight: FontWeight.w700, color: couleur),
            ),
            const SizedBox(width: 8),
            Text(detail, style: const TextStyle(fontSize: 12, color: AuditronColors.ink500)),
          ],
        ),
        const SizedBox(height: 4),
        ClipRRect(
          borderRadius: BorderRadius.circular(4),
          child: LinearProgressIndicator(
            value: (valeur.clamp(0, 100)) / 100,
            minHeight: 6,
            backgroundColor: AuditronColors.ink100,
            valueColor: AlwaysStoppedAnimation(couleur),
          ),
        ),
      ],
    );
  }
}
