import 'dart:io';
import 'package:material_symbols_icons/symbols.dart';
import 'package:auditron_x_app/widgets/auditron_loader.dart';

import 'package:flutter/material.dart';
import 'package:path_provider/path_provider.dart';
import 'package:share_plus/share_plus.dart';

import '../../services/admin_api_client.dart';
import '../../services/api_client.dart';
import '../../services/offline/offline_cache.dart';
import '../../theme.dart';
import '../../widgets/admin/admin_chrome.dart';
import '../../widgets/admin/admin_field_spec.dart';
import '../../widgets/admin/admin_select_field.dart';

const _periodes = [
  AdminFieldOption('1', 'Trimestre 1'),
  AdminFieldOption('2', 'Trimestre 2'),
  AdminFieldOption('3', 'Trimestre 3'),
  AdminFieldOption('annuel', 'Bilan annuel'),
];

const _statuts = {
  'aucun': ('Bulletins non calculés', AuditronColors.ink500),
  'brouillon': ('Brouillon', AuditronColors.orange700),
  'valide': ('Validé', AuditronColors.brand700),
};

String _nombre(dynamic valeur) =>
    valeur == null ? '—' : '$valeur'.replaceAll('.', ',');

/// Conseil de classe (§bulletins APC) — équivalent mobile de
/// `ConseilPage.jsx`.
///
/// La classe triée par rang, les décisions proposées par le barème,
/// modifiables, une observation par élève, et un bouton « Valider » qui fige
/// les bulletins de toute la classe et verrouille les notes qui ont servi.
///
/// Le calcul se fait côté serveur, en une passe pour la classe entière : rang
/// et moyennes de classe en dépendent. L'écran ne recalcule rien — il montre
/// ce qui sera imprimé.
class AdminConseilScreen extends StatefulWidget {
  const AdminConseilScreen({super.key, this.classeImposee, this.onRetour});

  /// Classe choisie en amont par l'aiguilleur (écran unifié) : l'écran s'ouvre
  /// directement sur son conseil, sans re-proposer la liste des classes.
  final Map<String, dynamic>? classeImposee;

  /// Retour à la liste des classes de l'aiguilleur (quand [classeImposee] est
  /// fourni, cet écran est rendu dans le body de l'aiguilleur, pas poussé).
  final VoidCallback? onRetour;

  @override
  State<AdminConseilScreen> createState() => _AdminConseilScreenState();
}

class _AdminConseilScreenState extends State<AdminConseilScreen> {
  dynamic _classeId;
  String _periode = '1';
  String _annee = '';
  List<String> _annees = const [];

  // La liste des classes, comme dans smapp : affichée d'abord, puis on entre
  // dans une classe (fil d'Ariane de retour).
  List<Map<String, dynamic>> _classes = [];
  bool _chargementClasses = true;
  String _recherche = '';

  Map<String, dynamic>? _etat;
  bool _chargement = false;
  bool _busy = false;
  String? _erreur;

  // Emplacement du bouton « Actions » dans l'AppBar verte (coquille admin).
  ValueNotifier<List<Widget>>? _chromeSlot;
  List<Widget>? _published;

  @override
  void initState() {
    super.initState();
    _chargerAnnees();
    final imposee = widget.classeImposee;
    if (imposee != null) {
      // Classe imposée : pas de liste à charger, on ouvre son conseil.
      _classes = [imposee];
      _chargementClasses = false;
      _classeId = imposee['id'];
      _charger();
    } else {
      _chargerClasses();
    }
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    _chromeSlot = AdminChrome.of(context);
    if (_classeId != null) {
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (mounted) _publierActions();
      });
    }
  }

  @override
  void dispose() {
    _effacerChrome();
    super.dispose();
  }

  /// Un unique bouton « Actions » dans l'AppBar verte, dont le menu est calculé
  /// à l'ouverture (il reflète alors l'état courant) : rien à republier à chaque
  /// changement d'état.
  void _publierActions() {
    final slot = _chromeSlot;
    if (slot == null) return;
    final actions = [_boutonActions()];
    _published = actions;
    slot.value = actions;
  }

  void _effacerChrome() {
    final slot = _chromeSlot;
    if (slot != null && identical(slot.value, _published)) {
      slot.value = const [];
    }
  }

  Future<void> _chargerClasses() async {
    try {
      final data = await AdminApiClient.instance.get('/classes/effectifs');
      final liste = data is Map && data['classes'] is List
          ? data['classes'] as List
          : (data is List ? data : const []);
      if (!mounted) return;
      setState(() {
        _classes = liste.cast<Map>().map(Map<String, dynamic>.from).toList();
        _chargementClasses = false;
      });
    } on ApiException catch (e) {
      if (mounted) {
        setState(() {
          _chargementClasses = false;
          _erreur = e.message;
        });
      }
    }
  }

  void _ouvrir(dynamic classeId) {
    setState(() {
      _classeId = classeId;
      _etat = null;
      _erreur = null;
    });
    _publierActions();
    _charger();
  }

  void _retour() {
    _effacerChrome();
    // Depuis l'aiguilleur : revenir à sa liste des classes (rendu inline).
    if (widget.classeImposee != null) {
      widget.onRetour?.call();
      return;
    }
    setState(() {
      _classeId = null;
      _etat = null;
      _erreur = null;
    });
  }

  Future<void> _chargerAnnees() async {
    try {
      final data = await OfflineCache.instance.readThrough(
        'admin_eleves_annees',
        () => AdminApiClient.instance.get('/eleves/annees'),
      );
      final liste = data is Map && data['data'] is List
          ? data['data'] as List
          : (data is List ? data : const []);
      if (mounted) setState(() => _annees = liste.map((a) => '$a').toList());
    } catch (_) {
      // Liste d'années indisponible : le conseil porte sur l'année en cours.
    }
  }

  Map<String, String> get _params => {
    'classe_id': '$_classeId',
    'periode': _periode,
    if (_annee.isNotEmpty) 'annee': _annee,
  };

  Future<void> _charger() async {
    if (_classeId == null) {
      setState(() {
        _etat = null;
        _erreur = null;
      });
      return;
    }
    setState(() {
      _chargement = true;
      _erreur = null;
    });
    try {
      final data = await AdminApiClient.instance.get(
        '/conseil',
        query: _params,
      );
      if (mounted) {
        setState(() => _etat = Map<String, dynamic>.from(data as Map));
      }
    } on ApiException catch (e) {
      if (mounted) setState(() => _erreur = e.message);
    } finally {
      if (mounted) setState(() => _chargement = false);
    }
  }

  Future<void> _action(
    String chemin, {
    Map<String, dynamic> corps = const {},
    String? succes,
  }) async {
    setState(() => _busy = true);
    try {
      final data = await AdminApiClient.instance.post('/conseil/$chemin', {
        ..._params,
        ...corps,
      });
      if (!mounted) return;
      setState(() => _etat = Map<String, dynamic>.from(data as Map));
      if (succes != null) _signaler(succes, succes: true);
    } on ApiException catch (e) {
      _signaler(_message(e));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  /// Messages de validation Laravel aplatis en une phrase.
  static String _message(ApiException e) {
    if (e.errors is Map && (e.errors as Map).isNotEmpty) {
      final premier = (e.errors as Map).values.first;
      if (premier is List && premier.isNotEmpty) return '${premier.first}';
    }
    return e.message;
  }

  Future<void> _valider() async {
    final ok = await showDialog<bool>(
      context: context,
      builder: (_) => AlertDialog(
        title: const Text('Valider le conseil'),
        content: const Text(
          'Les bulletins de toute la classe seront figés et les notes qui ont '
          'servi verrouillées. Pour les modifier ensuite, il faudra rouvrir '
          'le conseil, avec un motif.',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context, false),
            child: const Text('Annuler'),
          ),
          TextButton(
            onPressed: () => Navigator.pop(context, true),
            child: const Text('Valider'),
          ),
        ],
      ),
    );
    if (ok == true) {
      await _action(
        'valider',
        succes: 'Conseil validé : bulletins figés, notes verrouillées.',
      );
    }
  }

  Future<void> _rouvrir() async {
    final controller = TextEditingController();
    final motif = await showDialog<String>(
      context: context,
      builder: (_) => AlertDialog(
        title: const Text('Rouvrir le conseil'),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            const Text(
              'La version signée est conservée ; le prochain calcul produira '
              'une nouvelle version.',
            ),
            const SizedBox(height: 12),
            TextField(
              controller: controller,
              autofocus: true,
              decoration: const InputDecoration(labelText: 'Motif'),
            ),
          ],
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context),
            child: const Text('Annuler'),
          ),
          TextButton(
            onPressed: () {
              final texte = controller.text.trim();
              if (texte.length >= 3) Navigator.pop(context, texte);
            },
            child: const Text('Rouvrir'),
          ),
        ],
      ),
    );
    controller.dispose();
    if (motif != null) {
      await _action(
        'rouvrir',
        corps: {'motif': motif},
        succes: 'Conseil rouvert : les notes sont déverrouillées.',
      );
    }
  }

  Future<void> _modifier(
    Map<String, dynamic> bulletin,
    Map<String, dynamic> valeurs,
  ) async {
    try {
      final data = await AdminApiClient.instance.put(
        '/bulletins/${bulletin['id']}',
        valeurs,
      );
      if (!mounted) return;
      final mis = Map<String, dynamic>.from(data as Map);
      setState(() {
        final eleves = (_etat!['eleves'] as List).map((raw) {
          final eleve = Map<String, dynamic>.from(raw as Map);
          if (eleve['bulletin'] is Map &&
              eleve['bulletin']['id'] == bulletin['id']) {
            eleve['bulletin'] = mis;
          }
          return eleve;
        }).toList();
        _etat = {..._etat!, 'eleves': eleves};
      });
    } on ApiException catch (e) {
      _signaler(_message(e));
    }
  }

  /*
    Impression : le serveur imprime l'instantané du calcul. Un brouillon sort
    sans filigrane, prêt à être remis ; seule une version remplacée en porte
    un. L'archive ZIP ne prend que les classes validées, toutes classes
    confondues. Sur mobile, le fichier rejoint la feuille de partage : on
    l'imprime, on l'enregistre ou on l'envoie de là.
  */
  String get _suffixe => _periode == 'annuel' ? 'annuel' : 'T$_periode';

  Map<String, String> get _requete => {
    'periode': _periode,
    if (_annee.isNotEmpty) 'annee': _annee,
  };

  Future<void> _partager(
    String chemin,
    Map<String, String> query,
    String nom,
  ) async {
    setState(() => _busy = true);
    try {
      final bytes = await AdminApiClient.instance.getBytes(
        chemin,
        query: query,
      );
      final dir = await getTemporaryDirectory();
      final file = File('${dir.path}/$nom');
      await file.writeAsBytes(bytes, flush: true);
      await Share.shareXFiles([XFile(file.path)]);
    } on ApiException catch (e) {
      _signaler(e.message);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _ouvrirDetail(Map<String, dynamic> bulletin) async {
    try {
      final data = await AdminApiClient.instance.get(
        '/bulletins/${bulletin['id']}',
      );
      if (!mounted) return;
      await Navigator.of(context).push(
        MaterialPageRoute(
          builder: (_) =>
              _DetailBulletin(bulletin: Map<String, dynamic>.from(data as Map)),
        ),
      );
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

  /// Le bouton « Actions » (en-tête vert) et son menu déroulant, qui regroupe
  /// recalcul, validation, impressions et exports — selon l'état courant.
  Widget _boutonActions() => PopupMenuButton<String>(
    tooltip: 'Actions',
    position: PopupMenuPosition.under,
    onSelected: _onAction,
    itemBuilder: (_) => _menuItems(),
    child: const Padding(
      padding: EdgeInsets.symmetric(horizontal: 12),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Text(
            'Actions',
            style: TextStyle(color: Colors.white, fontWeight: FontWeight.w600),
          ),
          Icon(Symbols.arrow_drop_down_rounded, color: Colors.white),
        ],
      ),
    ),
  );

  PopupMenuItem<String> _item(String value, IconData icon, String label, {bool enabled = true}) =>
      PopupMenuItem<String>(
        value: value,
        enabled: enabled,
        child: Row(
          children: [
            Icon(icon, size: 20, color: AuditronColors.brand700),
            const SizedBox(width: 12),
            Text(label),
          ],
        ),
      );

  List<PopupMenuEntry<String>> _menuItems() {
    final etat = _etat;
    if (etat == null) {
      return const [
        PopupMenuItem<String>(enabled: false, child: Text('Chargement…')),
      ];
    }
    final statut = etat['statut'];
    final modifiable = statut == 'brouillon';
    final obstacles = etat['obstacles'] is List && (etat['obstacles'] as List).isNotEmpty;

    return [
      if (statut != 'valide')
        _item(
          'generer',
          Symbols.calculate_rounded,
          statut == 'aucun' ? 'Calculer les bulletins' : 'Recalculer',
        ),
      if (modifiable)
        _item(
          'valider',
          Symbols.verified_rounded,
          'Valider le conseil',
          enabled: !obstacles,
        ),
      if (statut == 'valide')
        _item('rouvrir', Symbols.lock_open_rounded, 'Rouvrir'),
      if (statut != 'aucun') ...[
        _item('bulletins', Symbols.picture_as_pdf_rounded, 'Bulletins (PDF)'),
        _item('pv', Symbols.assignment_rounded, 'PV du conseil'),
        _item('tableau', Symbols.emoji_events_rounded, 'Tableau d\'honneur'),
        _item('certificats', Symbols.workspace_premium_rounded, 'Certificats'),
      ],
      const PopupMenuDivider(),
      _item('palmares', Symbols.military_tech_rounded, 'Palmarès (établissement)'),
      _item('tableaux', Symbols.emoji_events_rounded, 'Tableaux d\'honneur (toutes classes)'),
      _item('archive', Symbols.folder_zip_rounded, 'Archive établissement'),
    ];
  }

  void _onAction(String value) {
    if (_busy) return;
    final code = _etat?['classe']?['code'] ?? _classeId;
    switch (value) {
      case 'generer':
        _action('generer');
      case 'valider':
        _valider();
      case 'rouvrir':
        _rouvrir();
      case 'bulletins':
        _partager('/bulletins/classe/$_classeId/pdf', _requete, 'bulletins-$code-$_suffixe.pdf');
      case 'pv':
        _partager('/bulletins/classe/$_classeId/pv', _requete, 'pv-conseil-$code-$_suffixe.pdf');
      case 'tableau':
        _partager('/bulletins/classe/$_classeId/tableau-honneur', _requete, 'tableau-honneur-$code-$_suffixe.pdf');
      case 'certificats':
        _partager('/bulletins/classe/$_classeId/certificats', _requete, 'certificats-honneur-$code-$_suffixe.pdf');
      case 'palmares':
        _partager('/bulletins/palmares', _requete, 'palmares-$_suffixe.pdf');
      case 'tableaux':
        _partager('/bulletins/tableaux-honneur', _requete, 'tableaux-honneur-$_suffixe.pdf');
      case 'archive':
        _partager('/bulletins/export-zip', _requete, 'bulletins-$_suffixe.zip');
    }
  }

  @override
  Widget build(BuildContext context) {
    return _classeId == null ? _listeClasses(context) : _detailConseil(context);
  }

  /// La grille d'entrée : une carte par classe (comme smapp). On tape une
  /// classe pour ouvrir son conseil.
  Widget _listeClasses(BuildContext context) {
    final recherche = _recherche.trim().toLowerCase();
    final visibles = recherche.isEmpty
        ? _classes
        : _classes
              .where(
                (c) =>
                    '${c['code']} ${c['nom'] ?? ''} ${c['niveau'] ?? ''}'
                        .toLowerCase()
                        .contains(recherche),
              )
              .toList();

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 16, 16, 8),
          child: Text(
            'Conseil de classe',
            style: Theme.of(context).textTheme.titleLarge,
          ),
        ),
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 0, 16, 8),
          child: TextField(
            decoration: const InputDecoration(
              prefixIcon: Icon(Symbols.search_rounded),
              hintText: 'Rechercher une classe',
            ),
            onChanged: (v) => setState(() => _recherche = v),
          ),
        ),
        if (_chargementClasses)
          const Expanded(child: Center(child: AuditronLoaderLogo(height: 64)))
        else if (_classes.isEmpty)
          Expanded(child: Center(child: Text(_erreur ?? 'Aucune classe.')))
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
    final total = (c['total'] as num?)?.toInt();
    final sous = [
      c['nom'],
      c['niveau'],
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
            if (total != null)
              Container(
                padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                decoration: BoxDecoration(
                  color: AuditronColors.brand50,
                  borderRadius: BorderRadius.circular(999),
                ),
                child: Text(
                  '$total',
                  style: const TextStyle(
                    fontSize: 12,
                    fontWeight: FontWeight.w700,
                    color: AuditronColors.brand700,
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

  /// Le conseil d'une classe : fil d'Ariane de retour, période/année, puis
  /// l'état et la liste des élèves.
  Widget _detailConseil(BuildContext context) {
    final etat = _etat;
    final statut = _statuts[etat?['statut']] ?? _statuts['aucun']!;
    final modifiable = etat?['statut'] == 'brouillon';
    final obstacles = etat?['obstacles'] is List
        ? (etat!['obstacles'] as List).map((o) => '$o').toList()
        : const <String>[];
    final classe =
        etat?['classe'] as Map? ??
        _classes.firstWhere(
          (c) => '${c['id']}' == '$_classeId',
          orElse: () => const {},
        );

    return ListView(
      padding: const EdgeInsets.fromLTRB(16, 8, 16, 24),
      children: [
        Align(
          alignment: Alignment.centerLeft,
          child: TextButton.icon(
            onPressed: _retour,
            icon: const Icon(Symbols.arrow_back_rounded, size: 18),
            label: const Text('Toutes les classes'),
          ),
        ),
        if (classe['code'] != null)
          Padding(
            padding: const EdgeInsets.fromLTRB(4, 0, 4, 8),
            child: Text(
              '${classe['code']}${classe['nom'] != null ? ' · ${classe['nom']}' : ''}',
              style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w700),
            ),
          ),
        Row(
          children: [
            Expanded(
              child: AdminSearchableSelect(
                label: 'Période',
                value: _periode,
                options: _periodes,
                onChanged: (v) {
                  setState(() => _periode = '$v');
                  _charger();
                },
              ),
            ),
            const SizedBox(width: 8),
            Expanded(
              child: AdminSearchableSelect(
                label: 'Année',
                value: _annee,
                options: [
                  const AdminFieldOption('', 'En cours'),
                  for (final a in _annees) AdminFieldOption(a, a),
                ],
                onChanged: (v) {
                  setState(() => _annee = v == null ? '' : '$v');
                  _charger();
                },
              ),
            ),
          ],
        ),
        const SizedBox(height: 12),
        if (_erreur != null)
          Card(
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

        if (etat != null && !_chargement) ...[
          Card(
            child: Padding(
              padding: const EdgeInsets.all(12),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    statut.$1,
                    style: TextStyle(
                      fontWeight: FontWeight.w700,
                      color: statut.$2,
                    ),
                  ),
                  const SizedBox(height: 4),
                  Text(
                    'Effectif ${etat['effectif']}'
                    '${etat['effectif_classe'] != null && etat['effectif_classe'] != etat['effectif'] ? ' (${etat['effectif_classe']} classés)' : ''}'
                    ' · Moyenne de classe ${_nombre(etat['moyenne_classe'])}'
                    ' · ${_nombre(etat['moyenne_max'])} / ${_nombre(etat['moyenne_min'])}',
                    style: const TextStyle(color: AuditronColors.ink700),
                  ),
                  if (etat['avancement'] is List)
                    Padding(
                      padding: const EdgeInsets.only(top: 4),
                      child: Wrap(
                        spacing: 12,
                        children: [
                          for (final a
                              in (etat['avancement'] as List).whereType<Map>())
                            Text(
                              'Saisie T${a['trimestre']} '
                              '${a['prete'] == true ? 'complète' : 'incomplète'}',
                              style: TextStyle(
                                fontSize: 12,
                                color: a['prete'] == true
                                    ? AuditronColors.brand700
                                    : AuditronColors.orange700,
                              ),
                            ),
                        ],
                      ),
                    ),
                  if ((etat['versions_remplacees'] as num? ?? 0) > 0)
                    Padding(
                      padding: const EdgeInsets.only(top: 4),
                      child: Text(
                        '${etat['versions_remplacees']} bulletin(s) d’une '
                        'version antérieure conservé(s)',
                        style: const TextStyle(
                          fontSize: 12,
                          color: AuditronColors.ink500,
                        ),
                      ),
                    ),
                ],
              ),
            ),
          ),

          if (modifiable && etat['a_jour'] != true)
            const Padding(
              padding: EdgeInsets.only(top: 8),
              child: Text(
                'Les données ont changé depuis le calcul : recalculez avant de '
                'valider.',
                style: TextStyle(color: AuditronColors.orange700),
              ),
            ),

          if (modifiable && obstacles.isNotEmpty)
            Card(
              margin: const EdgeInsets.only(top: 8),
              color: AuditronColors.gold100,
              child: Padding(
                padding: const EdgeInsets.all(12),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    const Text(
                      'Validation impossible pour l’instant :',
                      style: TextStyle(
                        fontWeight: FontWeight.w600,
                        color: Color(0xFF92400E),
                      ),
                    ),
                    for (final o in obstacles)
                      Text(
                        '• $o',
                        style: const TextStyle(color: Color(0xFF92400E)),
                      ),
                  ],
                ),
              ),
            ),

          const SizedBox(height: 8),
          for (final raw in (etat['eleves'] as List? ?? const []))
            _LigneEleve(
              eleve: Map<String, dynamic>.from(raw as Map),
              modifiable: modifiable,
              decisions: etat['decisions_possibles'] is List
                  ? (etat['decisions_possibles'] as List)
                        .whereType<Map>()
                        .map((d) => Map<String, dynamic>.from(d))
                        .toList()
                  : const [],
              busy: _busy,
              onModifier: _modifier,
              onDetail: _ouvrirDetail,
              onPdf: (bulletin, matricule) => _partager(
                '/bulletins/${bulletin['id']}/pdf',
                const {},
                'bulletin-$matricule-$_suffixe.pdf',
              ),
            ),
        ],
      ],
    );
  }
}

/// Un élève au conseil : rang, moyenne, décision et observation.
class _LigneEleve extends StatelessWidget {
  final Map<String, dynamic> eleve;
  final bool modifiable;
  final List<Map<String, dynamic>> decisions;
  final bool busy;
  final Future<void> Function(
    Map<String, dynamic> bulletin,
    Map<String, dynamic> valeurs,
  )
  onModifier;
  final Future<void> Function(Map<String, dynamic> bulletin) onDetail;
  final void Function(Map<String, dynamic> bulletin, String matricule) onPdf;

  const _LigneEleve({
    required this.eleve,
    required this.modifiable,
    required this.decisions,
    required this.busy,
    required this.onModifier,
    required this.onDetail,
    required this.onPdf,
  });

  @override
  Widget build(BuildContext context) {
    final b = eleve['bulletin'] is Map
        ? Map<String, dynamic>.from(eleve['bulletin'] as Map)
        : null;
    final rang = (b?['rang'] as num?)?.toInt();

    return Card(
      margin: const EdgeInsets.only(bottom: 8),
      child: Padding(
        padding: const EdgeInsets.fromLTRB(12, 10, 12, 8),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                SizedBox(
                  width: 44,
                  child: Text(
                    rang == null
                        ? '—'
                        : '$rang${rang == 1 ? 'er' : 'e'}'
                              '${b?['ex_aequo'] == true ? '*' : ''}',
                    style: const TextStyle(
                      fontWeight: FontWeight.w700,
                      color: AuditronColors.brand700,
                    ),
                  ),
                ),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        '${eleve['nom_complet'] ?? '—'}',
                        style: const TextStyle(fontWeight: FontWeight.w600),
                      ),
                      // Le matricule national, celui que portent le relevé,
                      // le bulletin et le PV. Absent, on le dit : les
                      // documents sortiront sans, et c'est la fiche élève
                      // qu'il faut compléter.
                      Builder(
                        builder: (_) {
                          // Nul ou vide : la colonne du classeur d'import
                          // laisse passer la chaîne vide.
                          final mn = '${eleve['matricule_national'] ?? ''}'
                              .trim();
                          return Text(
                            mn.isEmpty ? 'Matricule national absent' : mn,
                            style: TextStyle(
                              fontSize: 11,
                              color: mn.isEmpty
                                  ? AuditronColors.orange700
                                  : AuditronColors.ink500,
                            ),
                          );
                        },
                      ),
                    ],
                  ),
                ),
                if (b != null)
                  PopupMenuButton<String>(
                    enabled: !busy,
                    onSelected: (v) => v == 'detail'
                        ? onDetail(b)
                        : onPdf(b, '${eleve['matricule_national'] ?? eleve['matricule'] ?? ''}'),
                    itemBuilder: (_) => const [
                      PopupMenuItem(
                        value: 'detail',
                        child: Text('Détail du bulletin'),
                      ),
                      PopupMenuItem(value: 'pdf', child: Text('Bulletin PDF')),
                    ],
                  ),
              ],
            ),
            if (b == null)
              const Text(
                'Bulletin non calculé',
                style: TextStyle(fontSize: 12, color: AuditronColors.ink500),
              )
            else ...[
              Text(
                'Moyenne ${_nombre(b['moyenne_generale'])}'
                ' · ${b['mention'] ?? '—'}'
                ' · ${b['total_credits'] ?? '—'} crédit(s)'
                ' · ${b['competences_non_validees'] ?? '—'} non validée(s)'
                '${b['position_libelle'] != null ? ' · ${b['position_libelle']}' : ''}',
                style: const TextStyle(
                  fontSize: 12,
                  color: AuditronColors.ink700,
                ),
              ),
              if ((b['notes_manquantes'] as num? ?? 0) > 0)
                Text(
                  '${b['notes_manquantes']} note(s) manquante(s)',
                  style: const TextStyle(
                    fontSize: 12,
                    color: AuditronColors.orange700,
                  ),
                ),
              const SizedBox(height: 8),
              if (modifiable) ...[
                AdminSearchableSelect(
                  label: 'Décision',
                  value: b['decision'] ?? '',
                  options: [
                    // Le « — » rend la décision effaçable : sans lui, une
                    // décision posée par erreur ne se retirerait plus.
                    const AdminFieldOption('', '—'),
                    for (final d in decisions)
                      AdminFieldOption(
                        d['valeur'],
                        '${d['libelle']}'
                        '${d['valeur'] == b['decision_proposee'] ? ' (proposée)' : ''}',
                      ),
                  ],
                  onChanged: (v) =>
                      onModifier(b, {'decision': v == '' ? null : v}),
                ),
                const SizedBox(height: 8),
                _ChampObservation(
                  bulletin: b,
                  onEnregistrer: (texte) =>
                      onModifier(b, {'observation': texte}),
                ),
                const SizedBox(height: 8),
                // Conduite (bloc CONDUITE du bulletin) : heures d'absences et
                // sanctions, saisies comme l'observation (voir ConseilPage.jsx).
                Row(
                  children: [
                    Expanded(
                      child: _ChampHeures(
                        bulletin: b,
                        champ: 'absences_non_justifiees',
                        label: 'Abs. NJ (h)',
                        onEnregistrer: (v) =>
                            onModifier(b, {'absences_non_justifiees': v}),
                      ),
                    ),
                    const SizedBox(width: 8),
                    Expanded(
                      child: _ChampHeures(
                        bulletin: b,
                        champ: 'absences_justifiees',
                        label: 'Abs. J (h)',
                        onEnregistrer: (v) =>
                            onModifier(b, {'absences_justifiees': v}),
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 8),
                _ChampTexte(
                  bulletin: b,
                  champ: 'sanctions',
                  label: 'Sanction(s)',
                  onEnregistrer: (texte) => onModifier(b, {'sanctions': texte}),
                ),
              ] else ...[
                Text(
                  [
                    if (b['decision_libelle'] != null) b['decision_libelle'],
                    if (b['observation'] != null &&
                        '${b['observation']}'.isNotEmpty)
                      b['observation'],
                  ].join(' — '),
                  style: const TextStyle(fontSize: 12),
                ),
                Builder(
                  builder: (_) {
                    final nj = b['absences_non_justifiees'];
                    final j = b['absences_justifiees'];
                    final s = '${b['sanctions'] ?? ''}'.trim();
                    final parts = <String>[
                      if (nj != null) 'Abs. NJ $nj h',
                      if (j != null) 'Abs. J $j h',
                      if (s.isNotEmpty) 'Sanction : $s',
                    ];
                    if (parts.isEmpty) return const SizedBox.shrink();
                    return Padding(
                      padding: const EdgeInsets.only(top: 4),
                      child: Text(
                        parts.join(' · '),
                        style: const TextStyle(
                          fontSize: 12,
                          color: AuditronColors.ink700,
                        ),
                      ),
                    );
                  },
                ),
              ],
              if (b['decision_conseil'] == true)
                const Text(
                  'décision modifiée par le conseil',
                  style: TextStyle(fontSize: 11, color: AuditronColors.ink500),
                ),
            ],
          ],
        ),
      ),
    );
  }
}

/// L'observation du conseil : enregistrée à la perte du focus, pas à chaque
/// frappe — un PUT par caractère sur une classe de quarante tiendrait la
/// connexion occupée pour rien.
class _ChampObservation extends StatefulWidget {
  final Map<String, dynamic> bulletin;
  final Future<void> Function(String texte) onEnregistrer;

  const _ChampObservation({
    required this.bulletin,
    required this.onEnregistrer,
  });

  @override
  State<_ChampObservation> createState() => _ChampObservationState();
}

class _ChampObservationState extends State<_ChampObservation> {
  late final TextEditingController _controller = TextEditingController(
    text: widget.bulletin['observation']?.toString() ?? '',
  );
  late final FocusNode _focus = FocusNode()..addListener(_surFocus);

  void _surFocus() {
    if (_focus.hasFocus) return;
    final initial = widget.bulletin['observation']?.toString() ?? '';
    if (_controller.text != initial) widget.onEnregistrer(_controller.text);
  }

  @override
  void dispose() {
    _focus.removeListener(_surFocus);
    _focus.dispose();
    _controller.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => TextField(
    controller: _controller,
    focusNode: _focus,
    minLines: 1,
    maxLines: 3,
    decoration: const InputDecoration(labelText: 'Observation', isDense: true),
  );
}

/// Un champ texte d'un bulletin (ex. les sanctions), enregistré à la perte du
/// focus comme l'observation. Une case vide efface la valeur.
class _ChampTexte extends StatefulWidget {
  final Map<String, dynamic> bulletin;
  final String champ;
  final String label;
  final Future<void> Function(String texte) onEnregistrer;

  const _ChampTexte({
    required this.bulletin,
    required this.champ,
    required this.label,
    required this.onEnregistrer,
  });

  @override
  State<_ChampTexte> createState() => _ChampTexteState();
}

class _ChampTexteState extends State<_ChampTexte> {
  late final TextEditingController _controller = TextEditingController(
    text: widget.bulletin[widget.champ]?.toString() ?? '',
  );
  late final FocusNode _focus = FocusNode()..addListener(_surFocus);

  void _surFocus() {
    if (_focus.hasFocus) return;
    final initial = widget.bulletin[widget.champ]?.toString() ?? '';
    if (_controller.text != initial) widget.onEnregistrer(_controller.text);
  }

  @override
  void dispose() {
    _focus.removeListener(_surFocus);
    _focus.dispose();
    _controller.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => TextField(
    controller: _controller,
    focusNode: _focus,
    minLines: 1,
    maxLines: 2,
    decoration: InputDecoration(labelText: widget.label, isDense: true),
  );
}

/// Un nombre d'heures d'absence (entier positif), enregistré à la perte du
/// focus. Une case vide efface la valeur ; le serveur borne à 0–999.
class _ChampHeures extends StatefulWidget {
  final Map<String, dynamic> bulletin;
  final String champ;
  final String label;
  final Future<void> Function(int? valeur) onEnregistrer;

  const _ChampHeures({
    required this.bulletin,
    required this.champ,
    required this.label,
    required this.onEnregistrer,
  });

  @override
  State<_ChampHeures> createState() => _ChampHeuresState();
}

class _ChampHeuresState extends State<_ChampHeures> {
  late final TextEditingController _controller = TextEditingController(
    text: _texteInitial,
  );
  late final FocusNode _focus = FocusNode()..addListener(_surFocus);

  String get _texteInitial {
    final v = widget.bulletin[widget.champ];
    return v == null ? '' : '$v';
  }

  void _surFocus() {
    if (_focus.hasFocus) return;
    final brut = _controller.text.trim();
    if (brut == _texteInitial) return;
    if (brut.isEmpty) {
      widget.onEnregistrer(null);
      return;
    }
    final n = int.tryParse(brut);
    // Saisie non numérique : on ne touche à rien, le champ garde le texte.
    if (n == null) return;
    widget.onEnregistrer(n < 0 ? 0 : n);
  }

  @override
  void dispose() {
    _focus.removeListener(_surFocus);
    _focus.dispose();
    _controller.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => TextField(
    controller: _controller,
    focusNode: _focus,
    keyboardType: TextInputType.number,
    decoration: InputDecoration(labelText: widget.label, isDense: true),
  );
}

/// Les lignes d'un bulletin, telles qu'elles seront imprimées.
class _DetailBulletin extends StatelessWidget {
  final Map<String, dynamic> bulletin;

  const _DetailBulletin({required this.bulletin});

  @override
  Widget build(BuildContext context) {
    final annuel = bulletin['type'] == 'annuel';
    final lignes = (bulletin['lignes'] as List? ?? const [])
        .whereType<Map>()
        .map((l) => Map<String, dynamic>.from(l))
        .toList();
    final trimestres = annuel && lignes.isNotEmpty
        ? ((lignes.first['notes_trimestres'] as Map?)?.keys.toList() ??
              const [])
        : const [];

    return Scaffold(
      appBar: AppBar(
        title: Text(
          '${bulletin['eleve']?['nom_complet'] ?? ''} · '
          '${annuel ? 'Bilan annuel' : 'Trimestre ${bulletin['trimestre']}'}',
          style: const TextStyle(fontSize: 16),
        ),
      ),
      body: ListView(
        padding: const EdgeInsets.fromLTRB(16, 12, 16, 24),
        children: [
          Card(
            child: Padding(
              padding: const EdgeInsets.all(12),
              child: Text(
                'Total ${bulletin['total_credits'] ?? '—'} crédit(s) · '
                'Moyenne ${_nombre(bulletin['moyenne_generale'])} · '
                '${bulletin['mention'] ?? '—'}'
                '${bulletin['decision_libelle'] != null ? '\n${bulletin['decision_libelle']}' : ''}',
                style: const TextStyle(fontWeight: FontWeight.w600),
              ),
            ),
          ),
          const SizedBox(height: 8),
          for (final l in lignes)
            Card(
              margin: const EdgeInsets.only(bottom: 8),
              child: Padding(
                padding: const EdgeInsets.all(12),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      '${l['code']} · ${l['intitule']}',
                      style: const TextStyle(fontWeight: FontWeight.w600),
                    ),
                    const SizedBox(height: 4),
                    Text(
                      // Un module hors totaux (ex. le stage) imprime son
                      // crédit entre parenthèses : il ne compte pas.
                      'Crédit ${l['hors_totaux'] == true ? '(${l['credit'] ?? ''})' : l['credit'] ?? '—'}',
                      style: const TextStyle(
                        fontSize: 12,
                        color: AuditronColors.ink500,
                      ),
                    ),
                    if (annuel)
                      Text(
                        [
                          for (final t in trimestres)
                            'T$t ${(l['trimestres'] as List?)?.contains(int.tryParse('$t')) == true ? _nombre((l['notes_trimestres'] as Map?)?[t]) : '—'}',
                        ].join(' · '),
                        style: const TextStyle(fontSize: 12),
                      )
                    else
                      Text(
                        'UEA ${l['hors_totaux'] == true ? '—' : _nombre(l['moyenne_uea'])}'
                        ' · Intégratrice ${l['hors_totaux'] == true ? '—' : _nombre(l['note_integratrice'])}',
                        style: const TextStyle(fontSize: 12),
                      ),
                    Text(
                      'Note ${l['note_manquante'] == true ? 'manquante' : _nombre(l['note_finale'])}'
                      ' · ${l['mention'] ?? '—'}'
                      '${l['sanction'] != null ? ' · ${l['sanction']}' : ''}',
                      style: TextStyle(
                        fontSize: 12,
                        fontWeight: FontWeight.w600,
                        color: l['note_manquante'] == true
                            ? AuditronColors.orange700
                            : AuditronColors.ink900,
                      ),
                    ),
                    if (l['appreciation'] != null &&
                        '${l['appreciation']}'.isNotEmpty)
                      Text(
                        '${l['appreciation']}',
                        style: const TextStyle(
                          fontSize: 12,
                          color: AuditronColors.ink500,
                        ),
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
