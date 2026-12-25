import 'package:flutter/material.dart';
import 'package:material_symbols_icons/symbols.dart';
import 'package:auditron_x_app/widgets/auditron_loader.dart';
import 'package:intl/intl.dart';

import '../../services/admin_api_client.dart';
import '../../services/offline/offline_cache.dart';
import '../../theme.dart';

/// Tableau de bord Surveillance Générale (vie scolaire) — équivalent mobile de
/// `SurveillancePage.jsx` : bilan journalier d'assiduité (enseignants + élèves)
/// et statistiques disciplinaires par section / cycle / classe, scopés au
/// périmètre du surveillant. Lecture seule.
class AdminSurveillanceScreen extends StatefulWidget {
  const AdminSurveillanceScreen({super.key});

  @override
  State<AdminSurveillanceScreen> createState() => _AdminSurveillanceScreenState();
}

class _AdminSurveillanceScreenState extends State<AdminSurveillanceScreen> {
  DateTime _date = DateTime.now();
  int _trimestre = 1;
  String _dimension = 'section';

  late Future<Map<String, dynamic>> _futureJour;
  late Future<Map<String, dynamic>> _futureStats;

  static const _dimensions = {
    'section': 'Section',
    'cycle': 'Cycle',
    'classe': 'Classe',
  };

  String get _dateStr => _date.toIso8601String().substring(0, 10);

  @override
  void initState() {
    super.initState();
    _futureJour = _loadJour();
    _futureStats = _loadStats();
  }

  static Map<String, dynamic> _asMap(dynamic data) {
    if (data is Map<String, dynamic>) return data;
    if (data is Map) return Map<String, dynamic>.from(data);
    return const {};
  }

  Future<Map<String, dynamic>> _loadJour() async {
    final res = await Future.wait([
      OfflineCache.instance.readThrough(
        'sg_dashboard_$_dateStr',
        () => AdminApiClient.instance.get('/dashboard', query: {'date': _dateStr}),
      ),
      OfflineCache.instance.readThrough(
        'sg_journee_$_dateStr',
        () => AdminApiClient.instance.get('/surveillance/journee', query: {'date': _dateStr}),
      ),
    ]);
    return {'profs': _asMap(res[0]), 'eleves': _asMap(res[1])};
  }

  Future<Map<String, dynamic>> _loadStats() async {
    final data = await OfflineCache.instance.readThrough(
      'sg_disciplinaire_${_trimestre}_$_dimension',
      () => AdminApiClient.instance.get(
        '/surveillance/disciplinaire',
        query: {'trimestre': '$_trimestre', 'dimension': _dimension},
      ),
    );
    return _asMap(data);
  }

  Future<void> _refresh() async {
    setState(() {
      _futureJour = _loadJour();
      _futureStats = _loadStats();
    });
    await Future.wait([_futureJour, _futureStats]);
  }

  Future<void> _choisirDate() async {
    final picked = await showDatePicker(
      context: context,
      initialDate: _date,
      firstDate: DateTime(_date.year - 1),
      lastDate: DateTime(_date.year + 1),
    );
    if (picked != null) {
      setState(() {
        _date = picked;
        _futureJour = _loadJour();
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    return RefreshIndicator(
      onRefresh: _refresh,
      child: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          // -------- Bilan du jour --------
          Row(
            children: [
              Expanded(
                child: Text(
                  'Bilan du ${DateFormat('d MMMM yyyy', 'fr').format(_date)}',
                  style: Theme.of(context).textTheme.titleMedium,
                ),
              ),
              IconButton(
                tooltip: 'Choisir une date',
                icon: const Icon(Symbols.calendar_today_rounded, size: 20),
                onPressed: _choisirDate,
              ),
            ],
          ),
          const SizedBox(height: 8),
          FutureBuilder<Map<String, dynamic>>(
            future: _futureJour,
            builder: (context, snap) {
              if (snap.connectionState != ConnectionState.done) {
                return const Padding(
                  padding: EdgeInsets.all(24),
                  child: Center(child: AuditronLoaderLogo(height: 64)),
                );
              }
              if (snap.hasError) {
                return _Erreur('Bilan du jour indisponible : ${snap.error}');
              }
              final profs = _asMap(snap.data?['profs']);
              final eleves = _asMap(snap.data?['eleves']);
              final compteurs = _asMap(eleves['compteurs']);
              return Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  const _SousTitre('Enseignants'),
                  Row(
                    children: [
                      _Tile(label: 'Effectif', value: profs['effectif'], color: AuditronColors.brand700),
                      _Tile(label: 'Présents', value: profs['presents'], color: Colors.green.shade600),
                      _Tile(label: 'Absents', value: profs['absents'], color: Colors.red.shade600),
                      _Tile(label: 'Retards', value: profs['retardataires'], color: Colors.amber.shade700),
                    ],
                  ),
                  const SizedBox(height: 12),
                  const _SousTitre('Élèves'),
                  Row(
                    children: [
                      _Tile(label: 'Absents', value: compteurs['absents'], color: Colors.red.shade600),
                      _Tile(label: 'Retards', value: compteurs['retards'], color: Colors.amber.shade700),
                      _Tile(label: 'Renvois', value: compteurs['renvois'], color: Colors.red.shade400),
                    ],
                  ),
                  const SizedBox(height: 8),
                  _ElevesSection(titre: 'Élèves absents', eleves: eleves['absents'], couleur: Colors.red.shade600),
                  _ElevesSection(titre: 'Élèves en retard', eleves: eleves['retards'], couleur: Colors.amber.shade700),
                  _ElevesSection(titre: 'Élèves renvoyés', eleves: eleves['renvois'], couleur: Colors.red.shade400),
                ],
              );
            },
          ),

          const Divider(height: 32),

          // -------- Statistiques disciplinaires --------
          Text('Statistiques disciplinaires', style: Theme.of(context).textTheme.titleMedium),
          const SizedBox(height: 8),
          Row(
            children: [
              Expanded(
                child: DropdownButton<String>(
                  isExpanded: true,
                  value: _dimension,
                  onChanged: (v) {
                    if (v == null || v == _dimension) return;
                    setState(() {
                      _dimension = v;
                      _futureStats = _loadStats();
                    });
                  },
                  items: _dimensions.entries
                      .map((e) => DropdownMenuItem(value: e.key, child: Text('Par ${e.value.toLowerCase()}')))
                      .toList(),
                ),
              ),
              const SizedBox(width: 12),
              DropdownButton<int>(
                value: _trimestre,
                onChanged: (v) {
                  if (v == null || v == _trimestre) return;
                  setState(() {
                    _trimestre = v;
                    _futureStats = _loadStats();
                  });
                },
                items: const [
                  DropdownMenuItem(value: 1, child: Text('Trimestre 1')),
                  DropdownMenuItem(value: 2, child: Text('Trimestre 2')),
                  DropdownMenuItem(value: 3, child: Text('Trimestre 3')),
                ],
              ),
            ],
          ),
          const SizedBox(height: 8),
          FutureBuilder<Map<String, dynamic>>(
            future: _futureStats,
            builder: (context, snap) {
              if (snap.connectionState != ConnectionState.done) {
                return const Padding(
                  padding: EdgeInsets.all(24),
                  child: Center(child: AuditronLoaderLogo(height: 64)),
                );
              }
              if (snap.hasError) {
                return _Erreur('Statistiques indisponibles : ${snap.error}');
              }
              final groupes = (snap.data?['groupes'] as List?) ?? const [];
              if (groupes.isEmpty) {
                return const Padding(
                  padding: EdgeInsets.all(24),
                  child: Text('Aucune donnée pour cette période.'),
                );
              }
              return Column(
                children: groupes
                    .map((g) => _GroupeCard(data: _asMap(g)))
                    .toList(),
              );
            },
          ),
        ],
      ),
    );
  }
}

class _SousTitre extends StatelessWidget {
  const _SousTitre(this.texte);
  final String texte;
  @override
  Widget build(BuildContext context) => Padding(
        padding: const EdgeInsets.only(bottom: 6),
        child: Text(
          texte,
          style: const TextStyle(fontWeight: FontWeight.w700, color: AuditronColors.ink700),
        ),
      );
}

class _Tile extends StatelessWidget {
  const _Tile({required this.label, required this.value, required this.color});
  final String label;
  final dynamic value;
  final Color color;
  @override
  Widget build(BuildContext context) {
    return Expanded(
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: 3),
        child: Card(
          margin: EdgeInsets.zero,
          child: Padding(
            padding: const EdgeInsets.symmetric(vertical: 12, horizontal: 8),
            child: Column(
              children: [
                Text(
                  '${value ?? '—'}',
                  style: TextStyle(fontSize: 22, fontWeight: FontWeight.w800, color: color),
                ),
                const SizedBox(height: 2),
                Text(
                  label,
                  style: const TextStyle(fontSize: 11, color: AuditronColors.ink500),
                  textAlign: TextAlign.center,
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

class _ElevesSection extends StatelessWidget {
  const _ElevesSection({required this.titre, required this.eleves, required this.couleur});
  final String titre;
  final dynamic eleves;
  final Color couleur;

  @override
  Widget build(BuildContext context) {
    final liste = (eleves as List?) ?? const [];
    if (liste.isEmpty) return const SizedBox.shrink();
    return Card(
      child: ExpansionTile(
        title: Text(titre, style: TextStyle(fontWeight: FontWeight.w700, color: couleur)),
        leading: Icon(Symbols.circle_rounded, size: 12, color: couleur),
        childrenPadding: const EdgeInsets.only(bottom: 8),
        children: liste.map((e) {
          final m = _AdminSurveillanceScreenState._asMap(e);
          final justifie = m['justifie'] == true;
          return ListTile(
            dense: true,
            title: Text('${m['eleve'] ?? ''}'),
            subtitle: Text(
              '${m['classe'] ?? ''}'
              '${m['motif'] != null ? ' · ${m['motif']}' : ''}'
              ' · ${m['seances'] ?? 0} séance(s)',
            ),
            trailing: Chip(
              label: Text(justifie ? 'Justifié' : 'Non justifié', style: const TextStyle(fontSize: 11)),
              backgroundColor: justifie ? Colors.green.shade50 : Colors.red.shade50,
              labelStyle: TextStyle(color: justifie ? Colors.green.shade700 : Colors.red.shade700),
              visualDensity: VisualDensity.compact,
            ),
          );
        }).toList(),
      ),
    );
  }
}

class _GroupeCard extends StatelessWidget {
  const _GroupeCard({required this.data});
  final Map<String, dynamic> data;

  @override
  Widget build(BuildContext context) {
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(14),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Expanded(
                  child: Text(
                    '${data['libelle'] ?? ''}',
                    style: const TextStyle(fontWeight: FontWeight.w800, color: AuditronColors.ink900),
                  ),
                ),
                Text(
                  'Effectif ${data['effectif'] ?? 0}',
                  style: const TextStyle(fontSize: 12, color: AuditronColors.ink500),
                ),
              ],
            ),
            const SizedBox(height: 10),
            Row(
              children: [
                _Compteur(label: 'Absences', value: data['absences'], color: Colors.red.shade600),
                _Compteur(label: 'Retards', value: data['retards'], color: Colors.amber.shade700),
                _Compteur(label: 'Sanctions', value: data['sanctions'], color: AuditronColors.brand700),
              ],
            ),
          ],
        ),
      ),
    );
  }
}

class _Compteur extends StatelessWidget {
  const _Compteur({required this.label, required this.value, required this.color});
  final String label;
  final dynamic value;
  final Color color;
  @override
  Widget build(BuildContext context) {
    return Expanded(
      child: Column(
        children: [
          Text('${value ?? 0}', style: TextStyle(fontSize: 20, fontWeight: FontWeight.w800, color: color)),
          Text(label, style: const TextStyle(fontSize: 11, color: AuditronColors.ink500)),
        ],
      ),
    );
  }
}

class _Erreur extends StatelessWidget {
  const _Erreur(this.message);
  final String message;
  @override
  Widget build(BuildContext context) => Padding(
        padding: const EdgeInsets.all(16),
        child: Text(message, style: TextStyle(color: Colors.red.shade700)),
      );
}
