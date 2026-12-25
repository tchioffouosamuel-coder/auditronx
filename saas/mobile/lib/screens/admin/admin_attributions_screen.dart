import 'package:flutter/material.dart';
import 'package:material_symbols_icons/symbols.dart';
import 'package:auditron_x_app/widgets/auditron_loader.dart';

import '../../services/admin_api_client.dart';
import '../../services/api_client.dart';
import '../../theme.dart';

/// Attribution des modules aux enseignants — équivalent mobile de
/// `AttributionsPage.jsx`.
///
/// L'attribution ouvre à l'enseignant la saisie des notes du module (il ne
/// voit que ceux-là) et met ses initiales dans la colonne « SIGN » du
/// bulletin. Deux onglets : par classe pour attribuer, par enseignant pour
/// vérifier la charge.
class AdminAttributionsScreen extends StatelessWidget {
  const AdminAttributionsScreen({super.key});

  @override
  Widget build(BuildContext context) {
    return const DefaultTabController(
      length: 2,
      child: Column(
        children: [
          TabBar(
            labelColor: AuditronColors.brand700,
            tabs: [
              Tab(text: 'Par classe'),
              Tab(text: 'Par enseignant'),
            ],
          ),
          Expanded(
            child: TabBarView(children: [_ParClasse(), _ParEnseignant()]),
          ),
        ],
      ),
    );
  }
}

class _ParClasse extends StatefulWidget {
  const _ParClasse();

  @override
  State<_ParClasse> createState() => _ParClasseState();
}

class _ParClasseState extends State<_ParClasse> {
  dynamic _classeId;
  Map<String, dynamic>? _detail;
  List<Map<String, dynamic>> _lignes = [];
  List<Map<String, dynamic>> _personnel = [];

  // La liste des classes, comme dans smapp : affichée d'abord, puis on entre
  // dans une classe pour attribuer ses modules (fil d'Ariane de retour).
  List<Map<String, dynamic>> _classes = [];
  bool _chargementClasses = true;
  String _recherche = '';

  bool _chargement = false;
  bool _busy = false;

  @override
  void initState() {
    super.initState();
    _chargerClasses();
    AdminApiClient.instance.getAllPages('/personnel').then((data) {
      if (!mounted || data is! List) return;
      setState(
        () => _personnel = data
            .cast<Map>()
            .map(Map<String, dynamic>.from)
            .toList(),
      );
    });
  }

  Future<void> _chargerClasses() async {
    try {
      final data = await AdminApiClient.instance.get('/attributions');
      final liste = data is Map && data['classes'] is List
          ? data['classes'] as List
          : const [];
      if (!mounted) return;
      setState(() {
        _classes = liste.cast<Map>().map(Map<String, dynamic>.from).toList();
        _chargementClasses = false;
      });
    } on ApiException catch (e) {
      if (mounted) setState(() => _chargementClasses = false);
      _message(e.message);
    }
  }

  Future<void> _ouvrir(dynamic classeId) async {
    setState(() {
      _classeId = classeId;
      _detail = null;
      _lignes = [];
      _chargement = true;
    });
    try {
      final data = await AdminApiClient.instance.get(
        '/attributions',
        query: {'classe_id': '$classeId'},
      );
      _appliquer(Map<String, dynamic>.from(data as Map));
    } on ApiException catch (e) {
      _message(e.message);
    } finally {
      if (mounted) setState(() => _chargement = false);
    }
  }

  void _retour() {
    setState(() {
      _classeId = null;
      _detail = null;
      _lignes = [];
    });
  }

  void _appliquer(Map<String, dynamic> data) {
    if (!mounted) return;
    setState(() {
      _detail = data;
      _lignes = (data['lignes'] as List)
          .map((l) => Map<String, dynamic>.from(l as Map))
          .toList();
    });
  }

  List<Map<String, dynamic>> get _modifiees {
    final origine = {
      for (final l in (_detail?['lignes'] as List? ?? const []))
        (l as Map)['classe_module_id']: l['enseignant_id'],
    };
    return _lignes
        .where((l) => origine[l['classe_module_id']] != l['enseignant_id'])
        .toList();
  }

  Future<void> _choisirEnseignant(Map<String, dynamic> ligne) async {
    final choix = await showModalBottomSheet<Object>(
      context: context,
      isScrollControlled: true,
      showDragHandle: true,
      builder: (_) => _ChoixEnseignant(personnel: _personnel),
    );
    if (choix == null) return; // feuille fermée sans choix
    setState(() {
      ligne['enseignant_id'] = choix is Map ? choix['id'] : null;
      ligne['enseignant'] = choix is Map ? choix['nom'] : null;
    });
  }

  Future<void> _enregistrer() async {
    setState(() => _busy = true);
    try {
      final data = await AdminApiClient.instance.put('/attributions', {
        'attributions': [
          for (final l in _modifiees)
            {
              'classe_module_id': l['classe_module_id'],
              'enseignant_id': l['enseignant_id'],
            },
        ],
      });
      final reponse = Map<String, dynamic>.from(data as Map);
      _appliquer(reponse);
      _chargerClasses(); // rafraîchit les compteurs de la liste des classes
      _message('${reponse['modifiees']} attribution(s) enregistrée(s).');
    } on ApiException catch (e) {
      _message(e.message);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  void _message(String texte) {
    if (!mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(texte)));
  }

  @override
  Widget build(BuildContext context) {
    return _classeId == null ? _listeClasses() : _detailClasse();
  }

  /// La grille d'entrée : une carte par classe avec son état d'attribution
  /// (modules pourvus / total). On tape une carte pour ouvrir la classe.
  Widget _listeClasses() {
    if (_chargementClasses) {
      return const Center(child: AuditronLoaderLogo(height: 64));
    }

    final recherche = _recherche.trim().toLowerCase();
    final visibles = recherche.isEmpty
        ? _classes
        : _classes
              .where(
                (c) =>
                    '${c['code']} ${c['nom'] ?? ''} ${c['niveau'] ?? ''} '
                            '${(c['specialite'] as Map?)?['code'] ?? ''}'
                        .toLowerCase()
                        .contains(recherche),
              )
              .toList();

    return Column(
      children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 12, 16, 8),
          child: TextField(
            decoration: const InputDecoration(
              prefixIcon: Icon(Symbols.search_rounded),
              hintText: 'Rechercher une classe',
            ),
            onChanged: (v) => setState(() => _recherche = v),
          ),
        ),
        if (_classes.isEmpty)
          const Expanded(child: Center(child: Text('Aucune classe.')))
        else if (visibles.isEmpty)
          const Expanded(
            child: Center(child: Text('Aucune classe pour cette recherche.')),
          )
        else
          Expanded(
            child: RefreshIndicator(
              onRefresh: _chargerClasses,
              child: ListView.builder(
                padding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
                itemCount: visibles.length,
                itemBuilder: (_, i) => _carteClasse(visibles[i]),
              ),
            ),
          ),
      ],
    );
  }

  Widget _carteClasse(Map<String, dynamic> c) {
    final modules = (c['modules'] as num?)?.toInt() ?? 0;
    final attribues = (c['attribues'] as num?)?.toInt() ?? 0;
    final complet = modules > 0 && attribues == modules;
    final (Color fond, Color texte) = modules == 0
        ? (AuditronColors.ink100, AuditronColors.ink500)
        : complet
        ? (const Color(0xFFDCFCE7), const Color(0xFF166534))
        : (AuditronColors.gold100, const Color(0xFF92400E));
    final sous = [
      c['nom'],
      c['niveau'],
      (c['specialite'] as Map?)?['code'],
    ].where((v) => v != null && '$v'.isNotEmpty).join(' · ');

    return Card(
      margin: const EdgeInsets.only(bottom: 8),
      child: ListTile(
        onTap: () => _ouvrir(c['id']),
        title: Text(
          '${c['code']}',
          style: const TextStyle(fontWeight: FontWeight.w700),
        ),
        subtitle: sous.isEmpty ? null : Text(sous),
        trailing: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            Container(
              padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
              decoration: BoxDecoration(
                color: fond,
                borderRadius: BorderRadius.circular(999),
              ),
              child: Text(
                modules == 0 ? 'sans module' : '$attribues/$modules',
                style: TextStyle(
                  fontSize: 12,
                  fontWeight: FontWeight.w700,
                  color: texte,
                ),
              ),
            ),
            const SizedBox(width: 4),
            const Icon(Symbols.chevron_right_rounded, color: AuditronColors.ink500),
          ],
        ),
      ),
    );
  }

  /// L'écran d'attribution d'une classe : fil d'Ariane de retour, puis les
  /// modules à attribuer et le bouton d'enregistrement.
  Widget _detailClasse() {
    final modifiees = _modifiees.length;
    final classe = _detail?['classe'] as Map?;

    return Stack(
      children: [
        ListView(
          padding: const EdgeInsets.fromLTRB(16, 4, 16, 96),
          children: [
            Align(
              alignment: Alignment.centerLeft,
              child: TextButton.icon(
                onPressed: _retour,
                icon: const Icon(Symbols.arrow_back_rounded, size: 18),
                label: const Text('Toutes les classes'),
              ),
            ),
            if (classe != null)
              Padding(
                padding: const EdgeInsets.fromLTRB(4, 0, 4, 8),
                child: Text(
                  '${classe['code']} · ${classe['nom']}',
                  style: const TextStyle(
                    fontSize: 16,
                    fontWeight: FontWeight.w700,
                  ),
                ),
              ),
            if (_chargement)
              const Center(
                child: Padding(
                  padding: EdgeInsets.all(24),
                  child: CircularProgressIndicator(),
                ),
              )
            else if (_detail != null && _lignes.isEmpty)
              Card(
                color: AuditronColors.orange100,
                child: Padding(
                  padding: const EdgeInsets.all(16),
                  child: Text(
                    'Aucun module dans la maquette de cette classe'
                    '${_detail!['obstacle'] != null ? ' : ${_detail!['obstacle']}.' : '.'}',
                  ),
                ),
              )
            else
              for (final (index, ligne) in _lignes.indexed) ...[
                if (index == 0 || ligne['bloc'] != _lignes[index - 1]['bloc'])
                  Padding(
                    padding: const EdgeInsets.fromLTRB(4, 12, 4, 4),
                    child: Text(
                      '${ligne['bloc_libelle'] ?? 'Autres modules'}'
                          .toUpperCase(),
                      style: const TextStyle(
                        fontSize: 11,
                        fontWeight: FontWeight.w700,
                        color: AuditronColors.brand700,
                      ),
                    ),
                  ),
                Card(
                  margin: const EdgeInsets.only(bottom: 6),
                  child: ListTile(
                    onTap: () => _choisirEnseignant(ligne),
                    title: Text('${ligne['code']} · ${ligne['intitule']}'),
                    subtitle: Text(
                      ligne['enseignant'] as String? ?? 'Non attribué',
                      style: TextStyle(
                        color: ligne['enseignant_id'] == null
                            ? AuditronColors.orange700
                            : AuditronColors.ink700,
                        fontWeight: FontWeight.w600,
                      ),
                    ),
                    trailing: const Icon(Symbols.person_search_rounded),
                  ),
                ),
              ],
          ],
        ),
        if (modifiees > 0)
          Positioned(
            right: 16,
            bottom: 16,
            child: FloatingActionButton.extended(
              heroTag: 'attributions',
              onPressed: _busy ? null : _enregistrer,
              backgroundColor: AuditronColors.orange500,
              foregroundColor: Colors.white,
              icon: const Icon(Symbols.save_rounded),
              label: Text('Enregistrer ($modifiees)'),
            ),
          ),
      ],
    );
  }
}

/// Recherche d'un enseignant dans le personnel ; « Aucun » retire
/// l'attribution.
class _ChoixEnseignant extends StatefulWidget {
  final List<Map<String, dynamic>> personnel;

  const _ChoixEnseignant({required this.personnel});

  @override
  State<_ChoixEnseignant> createState() => _ChoixEnseignantState();
}

class _ChoixEnseignantState extends State<_ChoixEnseignant> {
  String _filtre = '';

  @override
  Widget build(BuildContext context) {
    final recherche = _filtre.trim().toLowerCase();
    final liste = widget.personnel
        .where(
          (p) =>
              recherche.isEmpty ||
              '${p['nom']} ${p['matricule'] ?? ''}'.toLowerCase().contains(
                recherche,
              ),
        )
        .toList();

    return SizedBox(
      height: MediaQuery.sizeOf(context).height * 0.75,
      child: Column(
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 0, 16, 8),
            child: TextField(
              autofocus: true,
              decoration: const InputDecoration(
                prefixIcon: Icon(Symbols.search_rounded),
                hintText: 'Rechercher un enseignant',
              ),
              onChanged: (v) => setState(() => _filtre = v),
            ),
          ),
          ListTile(
            leading: const Icon(Symbols.person_off_rounded),
            title: const Text('Aucun (retirer l’attribution)'),
            // Une valeur non nulle distincte de « fermé sans choix ».
            onTap: () => Navigator.pop(context, false),
          ),
          const Divider(height: 1),
          Expanded(
            child: ListView.builder(
              itemCount: liste.length,
              itemBuilder: (_, i) {
                final p = liste[i];
                return ListTile(
                  title: Text('${p['nom']}'),
                  subtitle: Text(
                    [
                      p['matricule'],
                      p['fonction'],
                    ].where((v) => v != null && '$v'.isNotEmpty).join(' · '),
                  ),
                  onTap: () => Navigator.pop(context, p),
                );
              },
            ),
          ),
        ],
      ),
    );
  }
}

class _ParEnseignant extends StatefulWidget {
  const _ParEnseignant();

  @override
  State<_ParEnseignant> createState() => _ParEnseignantState();
}

class _ParEnseignantState extends State<_ParEnseignant> {
  late Future<Map<String, dynamic>> _future = _charger();

  Future<Map<String, dynamic>> _charger() async {
    final data = await AdminApiClient.instance.get('/attributions/enseignants');
    return Map<String, dynamic>.from(data as Map);
  }

  @override
  Widget build(BuildContext context) {
    return FutureBuilder<Map<String, dynamic>>(
      future: _future,
      builder: (context, snapshot) {
        if (snapshot.connectionState != ConnectionState.done) {
          return const Center(child: AuditronLoaderLogo(height: 64));
        }
        if (snapshot.hasError) {
          return Center(
            child: TextButton(
              onPressed: () => setState(() => _future = _charger()),
              child: const Text('Chargement impossible — réessayer'),
            ),
          );
        }
        final data = snapshot.data!;
        final enseignants = (data['enseignants'] as List)
            .cast<Map>()
            .where((e) => (e['modules'] as List).isNotEmpty)
            .toList();

        return RefreshIndicator(
          onRefresh: () async {
            setState(() => _future = _charger());
            await _future;
          },
          child: ListView(
            padding: const EdgeInsets.all(16),
            children: [
              if ((data['non_attribues'] as num? ?? 0) > 0)
                Padding(
                  padding: const EdgeInsets.only(bottom: 8),
                  child: Text(
                    '${data['non_attribues']} module(s) encore sans enseignant',
                    style: const TextStyle(color: AuditronColors.orange700),
                  ),
                ),
              if (enseignants.isEmpty)
                const Text('Aucun module n’est encore attribué.'),
              for (final e in enseignants)
                Card(
                  margin: const EdgeInsets.only(bottom: 8),
                  child: ExpansionTile(
                    title: Text('${e['nom']}'),
                    subtitle: Text(
                      '${(e['modules'] as List).length} module(s)',
                    ),
                    children: [
                      for (final m in (e['modules'] as List).cast<Map>())
                        ListTile(
                          dense: true,
                          leading: Text(
                            '${m['classe_code']}',
                            style: const TextStyle(fontWeight: FontWeight.w700),
                          ),
                          title: Text('${m['code']} · ${m['intitule']}'),
                        ),
                    ],
                  ),
                ),
            ],
          ),
        );
      },
    );
  }
}
