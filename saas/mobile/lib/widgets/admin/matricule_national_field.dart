import 'package:flutter/material.dart';
import 'package:material_symbols_icons/symbols.dart';

import '../../services/admin_api_client.dart';
import '../../services/api_client.dart';
import '../../theme.dart';

/// Champ « matricule national » avec recherche au registre — équivalent
/// mobile de `MatriculeNationalField.jsx`.
///
/// Le matricule national est attribué par le ministère : il ne se devine pas,
/// il se recopie depuis la liste officielle. Le bouton interroge donc le
/// registre avec le nom déjà saisi et propose les candidats ; c'est
/// l'utilisateur qui choisit — un homonyme dans l'établissement voisin est la
/// règle, pas l'exception. La saisie directe reste possible : le registre peut
/// être injoignable, et un élève tout juste inscrit peut n'y figurer pas
/// encore.
class MatriculeNationalField extends StatefulWidget {
  /// Valeur courante du matricule.
  final String? value;

  /// Appelé à chaque changement (saisie directe ou choix d'un candidat).
  final ValueChanged<String?> onChanged;

  /// Lit le nom complet à chercher au registre, au moment de l'appui.
  final String Function() lireNom;

  const MatriculeNationalField({
    super.key,
    required this.value,
    required this.onChanged,
    required this.lireNom,
  });

  @override
  State<MatriculeNationalField> createState() => _MatriculeNationalFieldState();
}

class _MatriculeNationalFieldState extends State<MatriculeNationalField> {
  late final TextEditingController _controller = TextEditingController(
    text: widget.value ?? '',
  );
  List<Map<String, dynamic>> _resultats = const [];
  bool _recherche = false;
  String? _message;

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  Future<void> _chercher() async {
    final nom = widget.lireNom().trim();
    if (nom.length < 2) {
      setState(() {
        _resultats = const [];
        _message = 'Renseignez d’abord le nom de l’élève.';
      });
      return;
    }

    setState(() {
      _recherche = true;
      _message = null;
    });
    try {
      final data = await AdminApiClient.instance.get(
        '/matricule-national/recherche',
        query: {'nom': nom},
      );
      final resultats = data is Map && data['resultats'] is List
          ? (data['resultats'] as List)
                .whereType<Map>()
                .map((r) => Map<String, dynamic>.from(r))
                .toList()
          : <Map<String, dynamic>>[];
      if (!mounted) return;
      setState(() {
        _resultats = resultats;
        _message = resultats.isEmpty
            ? 'Aucun élève nommé « $nom » au registre national.'
            : null;
      });
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() {
        _resultats = const [];
        _message = e.statusCode == 0
            ? 'Le registre national est injoignable. Saisissez le matricule à la main.'
            : e.message;
      });
    } finally {
      if (mounted) setState(() => _recherche = false);
    }
  }

  void _appliquer(Map<String, dynamic> resultat) {
    final matricule = resultat['matricule_national']?.toString();
    _controller.text = matricule ?? '';
    widget.onChanged(matricule);
    setState(() => _resultats = const []);
  }

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Expanded(
              child: TextFormField(
                controller: _controller,
                decoration: const InputDecoration(
                  labelText: 'Matricule national',
                ),
                onChanged: (v) =>
                    widget.onChanged(v.trim().isEmpty ? null : v.trim()),
              ),
            ),
            const SizedBox(width: 8),
            Padding(
              padding: const EdgeInsets.only(top: 4),
              child: _recherche
                  ? const SizedBox(
                      width: 18,
                      height: 18,
                      child: CircularProgressIndicator(strokeWidth: 2),
                    )
                  : OutlinedButton.icon(
                      onPressed: _chercher,
                      icon: const Icon(Symbols.search_rounded, size: 18),
                      label: const Text('Registre'),
                    ),
            ),
          ],
        ),
        if (_message != null)
          Padding(
            padding: const EdgeInsets.only(top: 4),
            child: Text(
              _message!,
              style: const TextStyle(
                fontSize: 12,
                color: AuditronColors.ink500,
              ),
            ),
          ),
        if (_resultats.isNotEmpty)
          Container(
            margin: const EdgeInsets.only(top: 8),
            decoration: BoxDecoration(
              color: AuditronColors.brand50,
              borderRadius: BorderRadius.circular(10),
              border: Border.all(color: AuditronColors.brand100),
            ),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Padding(
                  padding: const EdgeInsets.fromLTRB(12, 8, 4, 0),
                  child: Row(
                    children: [
                      Expanded(
                        child: Text(
                          '${_resultats.length} résultat(s) au registre — choisissez l’élève',
                          style: const TextStyle(
                            fontSize: 11,
                            fontWeight: FontWeight.w600,
                            color: AuditronColors.ink500,
                          ),
                        ),
                      ),
                      IconButton(
                        tooltip: 'Fermer les résultats',
                        icon: const Icon(Symbols.close_rounded, size: 18),
                        onPressed: () => setState(() => _resultats = const []),
                      ),
                    ],
                  ),
                ),
                ConstrainedBox(
                  constraints: const BoxConstraints(maxHeight: 220),
                  child: ListView(
                    shrinkWrap: true,
                    children: [
                      for (final resultat in _resultats)
                        ListTile(
                          dense: true,
                          title: Text(
                            '${resultat['nom_complet'] ?? resultat['etablissement'] ?? 'Élève'}',
                            overflow: TextOverflow.ellipsis,
                          ),
                          // Classe, date de naissance et sexe : de quoi
                          // départager deux homonymes.
                          subtitle: Text(
                            [
                              resultat['classe'],
                              resultat['date_naissance'],
                              resultat['sexe'],
                            ].where((v) => v != null && '$v'.isNotEmpty).join(' · '),
                          ),
                          trailing: Text(
                            '${resultat['matricule_national'] ?? ''}',
                            style: const TextStyle(
                              fontWeight: FontWeight.w600,
                              color: AuditronColors.brand700,
                            ),
                          ),
                          onTap: () => _appliquer(resultat),
                        ),
                    ],
                  ),
                ),
              ],
            ),
          ),
      ],
    );
  }
}
