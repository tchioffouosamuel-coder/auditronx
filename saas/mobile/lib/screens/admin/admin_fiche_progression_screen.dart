import 'package:flutter/material.dart';
import 'package:material_symbols_icons/symbols.dart';
import 'package:auditron_x_app/widgets/auditron_loader.dart';

import '../../services/admin_api_client.dart';
import '../../services/offline/offline_cache.dart';
import '../../theme.dart';
import '../../widgets/admin/admin_crud_screen.dart';
import '../../widgets/admin/admin_field_spec.dart';
import '../../widgets/admin/spreadsheet_actions.dart';

/// Fiche de progression (§admin-mobile) — équivalent mobile de
/// `FicheProgressionPage.jsx` : onglet "Fiche" (rapport calculé, lecture
/// seule), "Référentiel officiel" (titres de leçons, lecture seule) + onglet
/// "Programmes officiels" (CRUD via [AdminCrudScreen]).
class AdminFicheProgressionScreen extends StatelessWidget {
  const AdminFicheProgressionScreen({super.key});

  @override
  Widget build(BuildContext context) {
    return DefaultTabController(
      length: 3,
      child: Column(
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 16, 16, 0),
            child: Text('Fiche de progression', style: Theme.of(context).textTheme.titleLarge),
          ),
          TabBar(
            isScrollable: true,
            tabAlignment: TabAlignment.start,
            labelColor: AuditronColors.brand700,
            unselectedLabelColor: AuditronColors.ink500,
            indicatorColor: AuditronColors.brand700,
            tabs: const [
              Tab(text: 'Fiche de progression'),
              Tab(text: 'Référentiel officiel'),
              Tab(text: 'Programmes officiels'),
            ],
          ),
          Expanded(
            child: TabBarView(
              children: [
                const _FicheTab(),
                const _ReferentielTab(),
                AdminCrudScreen(
                  title: '',
                  resourcePath: '/programmes',
                  cacheKey: 'admin_programmes',
                  icon: Symbols.auto_stories_rounded,
                  headerActions: (context, refresh) => [
                    SpreadsheetActionsBar(entity: 'progressions', onImported: refresh),
                  ],
                  fields: [
                    AdminFieldSpec(
                      key: 'classe_id',
                      label: 'Classe',
                      type: AdminFieldType.select,
                      required: true,
                      optionsEndpoint: '/classes',
                    ),
                    AdminFieldSpec(
                      key: 'discipline_id',
                      label: 'Discipline',
                      type: AdminFieldType.select,
                      required: true,
                      optionsEndpoint: '/disciplines',
                    ),
                    const AdminFieldSpec(
                      key: 'annee_scolaire',
                      label: 'Année scolaire',
                      type: AdminFieldType.text,
                      required: true,
                      helperText: 'Format "2026-2027"',
                    ),
                    const AdminFieldSpec(
                      key: 'nb_seances_prevues',
                      label: 'Séances prévues',
                      type: AdminFieldType.number,
                      required: true,
                    ),
                  ],
                  itemTitle: (item) {
                    final classe = item['classe'];
                    final discipline = item['discipline'];
                    final classeLabel = (classe is Map ? classe['nom'] : null) ?? item['classe_id'];
                    final disciplineLabel = (discipline is Map ? discipline['nom'] : null) ?? item['discipline_id'];
                    return '$classeLabel — $disciplineLabel';
                  },
                  itemSubtitle: (item) => '${item['annee_scolaire']} · ${item['nb_seances_prevues']} séances prévues',
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

class _FicheTab extends StatefulWidget {
  const _FicheTab();

  @override
  State<_FicheTab> createState() => _FicheTabState();
}

class _FicheTabState extends State<_FicheTab> {
  late Future<List<dynamic>> _future;

  @override
  void initState() {
    super.initState();
    _future = _load();
  }

  Future<List<dynamic>> _load() async {
    final data = await OfflineCache.instance.readThrough(
      'admin_fiche_progression',
      () => AdminApiClient.instance.get('/fiche-progression'),
    );
    if (data is List) return data;
    if (data is Map && data['data'] is List) return data['data'] as List<dynamic>;
    return const [];
  }

  Future<void> _refresh() async {
    setState(() => _future = _load());
    await _future;
  }

  @override
  Widget build(BuildContext context) {
    return RefreshIndicator(
      onRefresh: _refresh,
      child: FutureBuilder<List<dynamic>>(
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

          final items = snapshot.data ?? [];
          if (items.isEmpty) {
            return ListView(
              children: const [Padding(padding: EdgeInsets.all(24), child: Text('Aucune donnée.'))],
            );
          }

          return ListView.separated(
            padding: const EdgeInsets.all(16),
            itemCount: items.length,
            separatorBuilder: (_, _) => const SizedBox(height: 8),
            itemBuilder: (context, i) {
              final item = items[i] as Map<String, dynamic>;
              final classeLabel = item['classe']?.toString();
              final disciplineLabel = item['discipline']?.toString();
              final enRetard = item['en_retard'] == true;

              return Card(
                child: ListTile(
                  title: Text('${classeLabel ?? '—'} — ${disciplineLabel ?? '—'}'),
                  subtitle: Text(
                    '${item['annee_scolaire'] ?? '—'} · ${item['nb_seances_realisees'] ?? 0}/${item['nb_seances_prevues'] ?? 0} séances',
                  ),
                  trailing: Text(
                    '${item['taux_avancement'] ?? 0}%',
                    style: TextStyle(
                      fontWeight: FontWeight.w700,
                      color: enRetard ? Colors.red.shade600 : AuditronColors.brand600,
                    ),
                  ),
                  onTap: item['classe_id'] == null
                      ? null
                      : () => Navigator.of(context).push(
                          MaterialPageRoute(
                            builder: (_) => _FicheDetailScreen(fiche: item),
                          ),
                        ),
                ),
              );
            },
          );
        },
      ),
    );
  }
}

/// Référentiel officiel (lecture seule) — miroir de l'onglet "Référentiel
/// officiel" du web : la liste des référentiels nationaux, chacun ouvrant le
/// détail de ses titres de leçons (par trimestre, chapitres, badge TP).
class _ReferentielTab extends StatefulWidget {
  const _ReferentielTab();

  @override
  State<_ReferentielTab> createState() => _ReferentielTabState();
}

class _ReferentielTabState extends State<_ReferentielTab> {
  late Future<List<dynamic>> _future;

  @override
  void initState() {
    super.initState();
    _future = _load();
  }

  Future<List<dynamic>> _load() async {
    final data = await OfflineCache.instance.readThrough(
      'admin_programmes_officiels',
      () => AdminApiClient.instance.get('/programmes-officiels'),
    );
    if (data is List) return data;
    if (data is Map && data['data'] is List) return data['data'] as List<dynamic>;
    return const [];
  }

  Future<void> _refresh() async {
    setState(() => _future = _load());
    await _future;
  }

  @override
  Widget build(BuildContext context) {
    return RefreshIndicator(
      onRefresh: _refresh,
      child: FutureBuilder<List<dynamic>>(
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

          final items = snapshot.data ?? [];
          if (items.isEmpty) {
            return ListView(
              children: const [Padding(padding: EdgeInsets.all(24), child: Text('Aucun référentiel officiel.'))],
            );
          }

          return ListView.separated(
            padding: const EdgeInsets.all(16),
            itemCount: items.length,
            separatorBuilder: (_, _) => const SizedBox(height: 8),
            itemBuilder: (context, i) {
              final item = items[i] as Map<String, dynamic>;
              final transversale = item['transversale'] == true;
              final specialite = transversale ? 'Transversale' : (item['specialite']?.toString() ?? '—');
              final nbLecons = item['nb_lecons'] ?? (item['lecons'] is List ? (item['lecons'] as List).length : 0);

              return Card(
                child: ListTile(
                  title: Text('${item['discipline'] ?? '—'}'),
                  subtitle: Text('$specialite · ${item['niveau'] ?? '—'} · ${item['annee_scolaire'] ?? '—'}'),
                  trailing: Column(
                    mainAxisAlignment: MainAxisAlignment.center,
                    crossAxisAlignment: CrossAxisAlignment.end,
                    children: [
                      Text(
                        '$nbLecons',
                        style: const TextStyle(fontWeight: FontWeight.w700, color: AuditronColors.brand600),
                      ),
                      const Text('leçons', style: TextStyle(fontSize: 11, color: AuditronColors.ink500)),
                    ],
                  ),
                  onTap: () => Navigator.of(context).push(
                    MaterialPageRoute(builder: (_) => _ReferentielDetailScreen(referentiel: item)),
                  ),
                ),
              );
            },
          );
        },
      ),
    );
  }
}

/// Détail d'un référentiel : ses leçons officielles groupées par trimestre,
/// avec les en-têtes de chapitre et un badge « TP » pour les leçons pratiques.
class _ReferentielDetailScreen extends StatelessWidget {
  const _ReferentielDetailScreen({required this.referentiel});

  final Map<String, dynamic> referentiel;

  @override
  Widget build(BuildContext context) {
    final transversale = referentiel['transversale'] == true;
    final specialite = transversale ? 'Transversale' : (referentiel['specialite']?.toString() ?? '—');
    final titre = '${referentiel['discipline'] ?? '—'} · $specialite · ${referentiel['niveau'] ?? '—'}';

    final lecons = (referentiel['lecons'] as List?) ?? const [];
    // Regroupement par trimestre, trimestres triés croissant.
    final parTrimestre = <int, List<Map<String, dynamic>>>{};
    for (final l in lecons) {
      if (l is! Map) continue;
      final t = (l['trimestre'] is num) ? (l['trimestre'] as num).toInt() : 0;
      parTrimestre.putIfAbsent(t, () => []).add(Map<String, dynamic>.from(l));
    }
    final trimestres = parTrimestre.keys.toList()..sort();

    return Scaffold(
      appBar: AppBar(title: Text(titre, style: const TextStyle(fontSize: 16))),
      body: lecons.isEmpty
          ? const Center(child: Padding(padding: EdgeInsets.all(24), child: Text('Aucune leçon.')))
          : ListView(
              padding: const EdgeInsets.all(16),
              children: [
                for (final t in trimestres) ...[
                  Padding(
                    padding: const EdgeInsets.only(top: 8, bottom: 6),
                    child: Text(
                      'Trimestre $t · ${parTrimestre[t]!.length} leçon${parTrimestre[t]!.length > 1 ? 's' : ''}',
                      style: const TextStyle(
                        fontSize: 12,
                        fontWeight: FontWeight.w700,
                        letterSpacing: 0.5,
                        color: AuditronColors.brand700,
                      ),
                    ),
                  ),
                  ..._leconsDuTrimestre(parTrimestre[t]!),
                  const SizedBox(height: 8),
                ],
              ],
            ),
    );
  }

  /// Rend les lignes d'un trimestre : un en-tête quand le chapitre change,
  /// puis « ordre. titre » avec un badge TP si la leçon est pratique.
  List<Widget> _leconsDuTrimestre(List<Map<String, dynamic>> lecons) {
    final widgets = <Widget>[];
    String? chapitrePrecedent;
    for (final l in lecons) {
      final chapitre = l['chapitre']?.toString();
      if (chapitre != null && chapitre.isNotEmpty && chapitre != chapitrePrecedent) {
        widgets.add(Padding(
          padding: const EdgeInsets.only(top: 8, bottom: 2),
          child: Text(
            chapitre,
            style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w600, color: AuditronColors.ink500),
          ),
        ));
      }
      chapitrePrecedent = chapitre;
      widgets.add(Padding(
        padding: const EdgeInsets.symmetric(vertical: 3),
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            SizedBox(
              width: 28,
              child: Text('${l['ordre'] ?? ''}.', style: const TextStyle(color: AuditronColors.ink500)),
            ),
            Expanded(
              child: Text('${l['titre'] ?? ''}', style: const TextStyle(color: AuditronColors.ink900)),
            ),
            if (l['pratique'] == true)
              Container(
                margin: const EdgeInsets.only(left: 6, top: 1),
                padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 1),
                decoration: BoxDecoration(
                  color: AuditronColors.gold100,
                  borderRadius: BorderRadius.circular(4),
                ),
                child: const Text(
                  'TP',
                  style: TextStyle(fontSize: 10, fontWeight: FontWeight.w700, color: AuditronColors.gold700),
                ),
              ),
          ],
        ),
      ));
    }
    return widgets;
  }
}

/// Détail des leçons d'une classe/matière : statut (Faite/Achevée) et DATE —
/// la date d'achèvement fait foi (sinon la dernière date de réalisation).
class _FicheDetailScreen extends StatefulWidget {
  const _FicheDetailScreen({required this.fiche});

  final Map<String, dynamic> fiche;

  @override
  State<_FicheDetailScreen> createState() => _FicheDetailScreenState();
}

class _FicheDetailScreenState extends State<_FicheDetailScreen> {
  late Future<Map<String, dynamic>> _future;

  @override
  void initState() {
    super.initState();
    _future = _load();
  }

  Future<Map<String, dynamic>> _load() async {
    final f = widget.fiche;
    final data = await AdminApiClient.instance.get(
      '/fiche-progression/lecons',
      query: {
        'classe_id': '${f['classe_id']}',
        'discipline_id': '${f['discipline_id']}',
        if (f['annee_scolaire'] != null) 'annee_scolaire': '${f['annee_scolaire']}',
      },
    );
    return Map<String, dynamic>.from(data as Map);
  }

  static String? _dateFr(dynamic iso) {
    if (iso == null) return null;
    final p = iso.toString().split('-');
    return p.length == 3 ? '${p[2]}-${p[1]}-${p[0]}' : iso.toString();
  }

  Widget _badge(String texte, Color bg, Color fg) => Container(
        padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 2),
        decoration: BoxDecoration(color: bg, borderRadius: BorderRadius.circular(4)),
        child: Text(
          texte,
          style: TextStyle(fontSize: 11, fontWeight: FontWeight.w600, color: fg),
        ),
      );

  Widget _statut(Map l) {
    final date = _dateFr(l['date']);
    if (l['achevee'] == true) {
      return _badge('Achevée${date != null ? ' · $date' : ''}',
          AuditronColors.brand100, AuditronColors.brand700);
    }
    if (l['faite'] == true) {
      return _badge('Faite${date != null ? ' · $date' : ''}',
          AuditronColors.gold100, AuditronColors.gold700);
    }
    return const Text('—', style: TextStyle(color: AuditronColors.ink500));
  }

  Widget _ligne(Map l, {required String titre}) => Padding(
        padding: const EdgeInsets.symmetric(vertical: 4),
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Expanded(child: Text(titre, style: const TextStyle(color: AuditronColors.ink900))),
            const SizedBox(width: 8),
            _statut(l),
          ],
        ),
      );

  @override
  Widget build(BuildContext context) {
    final f = widget.fiche;
    return Scaffold(
      appBar: AppBar(
        title: Text('${f['classe'] ?? ''} · ${f['discipline'] ?? ''}',
            style: const TextStyle(fontSize: 16)),
      ),
      body: FutureBuilder<Map<String, dynamic>>(
        future: _future,
        builder: (context, snapshot) {
          if (snapshot.connectionState != ConnectionState.done) {
            return const Center(child: AuditronLoaderLogo(height: 64));
          }
          if (snapshot.hasError) {
            return Padding(padding: const EdgeInsets.all(24), child: Text('Erreur : ${snapshot.error}'));
          }
          final data = snapshot.data ?? const {};
          final lecons = (data['lecons'] as List?) ?? const [];
          final manuelles = (data['manuelles'] as List?) ?? const [];

          final parTrim = <int, List<Map>>{};
          for (final l in lecons) {
            if (l is! Map) continue;
            final t = (l['trimestre'] as num?)?.toInt() ?? 0;
            parTrim.putIfAbsent(t, () => []).add(Map<String, dynamic>.from(l));
          }
          final trims = parTrim.keys.toList()..sort();

          if (lecons.isEmpty && manuelles.isEmpty) {
            return const Center(
              child: Padding(
                padding: EdgeInsets.all(24),
                child: Text('Aucune leçon dans la fiche de progression.'),
              ),
            );
          }

          return ListView(
            padding: const EdgeInsets.all(16),
            children: [
              for (final t in trims) ...[
                Padding(
                  padding: const EdgeInsets.only(top: 8, bottom: 4),
                  child: Text(
                    'Trimestre $t',
                    style: const TextStyle(
                      fontSize: 12,
                      fontWeight: FontWeight.w700,
                      letterSpacing: 0.5,
                      color: AuditronColors.brand700,
                    ),
                  ),
                ),
                for (final l in parTrim[t]!)
                  _ligne(l, titre: '${l['ordre'] ?? ''}. ${l['titre'] ?? ''}${l['pratique'] == true ? '  (TP)' : ''}'),
                const Divider(height: 16),
              ],
              if (manuelles.isNotEmpty) ...[
                const Padding(
                  padding: EdgeInsets.only(top: 8, bottom: 4),
                  child: Text(
                    'HORS PROGRESSION (saisies à la main)',
                    style: TextStyle(
                      fontSize: 11,
                      fontWeight: FontWeight.w700,
                      letterSpacing: 0.5,
                      color: AuditronColors.ink500,
                    ),
                  ),
                ),
                for (final m in manuelles)
                  if (m is Map) _ligne(m, titre: '${m['titre'] ?? ''}'),
              ],
            ],
          );
        },
      ),
    );
  }
}
