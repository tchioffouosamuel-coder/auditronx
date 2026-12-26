import 'package:flutter/material.dart';
import 'package:material_symbols_icons/symbols.dart';

import '../../services/admin_api_client.dart';
import '../../services/offline/offline_cache.dart';
import '../../theme.dart';
import '../auditron_loader.dart';

/// Grille d'entrée « choisir une classe » commune aux écrans unifiés (saisie
/// des notes, conseil de classe). On charge toutes les classes, on les cherche,
/// et `onPick` renvoie la classe choisie (avec son `systeme_notation`) pour que
/// l'appelant ouvre l'écran adapté.
class AdminClassePicker extends StatefulWidget {
  const AdminClassePicker({super.key, required this.titre, required this.onPick});

  final String titre;
  final void Function(Map<String, dynamic> classe) onPick;

  @override
  State<AdminClassePicker> createState() => _AdminClassePickerState();
}

class _AdminClassePickerState extends State<AdminClassePicker> {
  List<Map<String, dynamic>> _classes = const [];
  bool _chargement = true;
  String _recherche = '';

  @override
  void initState() {
    super.initState();
    _charger();
  }

  Future<void> _charger() async {
    try {
      final data = await OfflineCache.instance.readThrough(
        'admin_classes',
        () => AdminApiClient.instance.get('/classes'),
      );
      final liste = data is Map && data['data'] is List
          ? data['data'] as List
          : (data is List ? data : const []);
      final classes = liste
          .whereType<Map>()
          .map((c) => Map<String, dynamic>.from(c))
          .toList();
      if (mounted) {
        setState(() {
          _classes = classes;
          _chargement = false;
        });
      }
    } catch (_) {
      if (mounted) setState(() => _chargement = false);
    }
  }

  @override
  Widget build(BuildContext context) {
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
          child: Text(widget.titre, style: Theme.of(context).textTheme.titleLarge),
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
        if (_chargement)
          const Expanded(child: Center(child: AuditronLoaderLogo(height: 64)))
        else if (_classes.isEmpty)
          const Expanded(child: Center(child: Text('Aucune classe.')))
        else if (visibles.isEmpty)
          const Expanded(
            child: Center(child: Text('Aucune classe pour cette recherche.')),
          )
        else
          Expanded(
            child: RefreshIndicator(
              onRefresh: _charger,
              child: ListView.builder(
                padding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
                itemCount: visibles.length,
                itemBuilder: (_, i) => _carte(visibles[i]),
              ),
            ),
          ),
      ],
    );
  }

  Widget _carte(Map<String, dynamic> c) {
    final classique = c['systeme_notation'] == 'classique';
    final sous = [
      c['nom'],
      c['niveau'],
    ].where((v) => v != null && '$v'.isNotEmpty).join(' · ');

    return Card(
      margin: const EdgeInsets.only(bottom: 8),
      child: ListTile(
        onTap: () => widget.onPick(c),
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
                color: classique ? AuditronColors.gold100 : AuditronColors.brand50,
                borderRadius: BorderRadius.circular(999),
              ),
              child: Text(
                classique ? 'classique' : 'APC',
                style: TextStyle(
                  fontSize: 11,
                  fontWeight: FontWeight.w700,
                  color: classique ? AuditronColors.gold700 : AuditronColors.brand700,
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
}
