import 'package:flutter/material.dart';
import 'package:material_symbols_icons/symbols.dart';

import '../../services/admin_api_client.dart';
import '../../theme.dart';

/// Sélection multiple d'ids depuis une ressource paginée (ex. /specialites,
/// /classes) — pendant mobile de `MultiSelectField.jsx`. Pensé pour un champ
/// [AdminFieldType.custom] : `value` est la liste d'ids courante, `onChanged`
/// reçoit la nouvelle liste.
class AdminMultiSelectField extends StatefulWidget {
  final String label;
  final String optionsEndpoint;
  final String Function(Map<String, dynamic> item) optionLabel;
  final List<dynamic> value;
  final ValueChanged<List<dynamic>> onChanged;

  const AdminMultiSelectField({
    super.key,
    required this.label,
    required this.optionsEndpoint,
    required this.optionLabel,
    required this.value,
    required this.onChanged,
  });

  @override
  State<AdminMultiSelectField> createState() => _AdminMultiSelectFieldState();
}

class _AdminMultiSelectFieldState extends State<AdminMultiSelectField> {
  List<Map<String, dynamic>> _options = const [];
  bool _chargement = true;

  @override
  void initState() {
    super.initState();
    _charger();
  }

  Future<void> _charger() async {
    try {
      final data = await AdminApiClient.instance.getAllPages(widget.optionsEndpoint);
      final liste = data is List
          ? data
          : (data is Map && data['data'] is List ? data['data'] as List : const []);
      if (!mounted) return;
      setState(() {
        _options = liste.whereType<Map>().map((e) => Map<String, dynamic>.from(e)).toList();
        _chargement = false;
      });
    } catch (_) {
      if (mounted) setState(() => _chargement = false);
    }
  }

  String _libelle(dynamic id) {
    final option = _options.firstWhere(
      (o) => '${o['id']}' == '$id',
      orElse: () => const {},
    );
    return option.isEmpty ? '#$id' : widget.optionLabel(option);
  }

  Future<void> _choisir() async {
    final selection = {...widget.value.map((e) => '$e')};
    await showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      useSafeArea: true,
      showDragHandle: true,
      builder: (sheetContext) => StatefulBuilder(
        builder: (sheetContext, setSheet) => ConstrainedBox(
          constraints: BoxConstraints(
            maxHeight: MediaQuery.of(sheetContext).size.height * 0.8,
          ),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Padding(
                padding: const EdgeInsets.fromLTRB(16, 4, 16, 8),
                child: Row(
                  children: [
                    Expanded(
                      child: Text(
                        widget.label,
                        style: Theme.of(sheetContext).textTheme.titleMedium,
                      ),
                    ),
                    TextButton(
                      onPressed: () => Navigator.pop(sheetContext),
                      child: const Text('Terminé'),
                    ),
                  ],
                ),
              ),
              Flexible(
                child: _options.isEmpty
                    ? const Padding(
                        padding: EdgeInsets.all(24),
                        child: Text('Aucune option.'),
                      )
                    : ListView(
                        shrinkWrap: true,
                        children: [
                          for (final o in _options)
                            CheckboxListTile(
                              dense: true,
                              value: selection.contains('${o['id']}'),
                              title: Text(widget.optionLabel(o)),
                              onChanged: (coche) {
                                setSheet(() {
                                  final id = '${o['id']}';
                                  coche == true ? selection.add(id) : selection.remove(id);
                                });
                                // Remonte des ids (numériques si possible).
                                widget.onChanged(
                                  selection
                                      .map((e) => int.tryParse(e) ?? e)
                                      .toList(),
                                );
                              },
                            ),
                        ],
                      ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return InputDecorator(
      decoration: InputDecoration(
        labelText: widget.label,
        border: const OutlineInputBorder(),
        contentPadding: const EdgeInsets.fromLTRB(12, 10, 8, 10),
      ),
      child: Row(
        children: [
          Expanded(
            child: widget.value.isEmpty
                ? Text(
                    _chargement ? 'Chargement…' : 'Aucune — appuyez pour choisir',
                    style: const TextStyle(color: AuditronColors.ink500),
                  )
                : Wrap(
                    spacing: 6,
                    runSpacing: 4,
                    children: [
                      for (final id in widget.value)
                        Chip(
                          label: Text(_libelle(id)),
                          visualDensity: VisualDensity.compact,
                          onDeleted: () => widget.onChanged(
                            widget.value.where((e) => '$e' != '$id').toList(),
                          ),
                        ),
                    ],
                  ),
          ),
          IconButton(
            icon: const Icon(Symbols.edit_rounded),
            tooltip: 'Modifier',
            onPressed: _chargement ? null : _choisir,
          ),
        ],
      ),
    );
  }
}
