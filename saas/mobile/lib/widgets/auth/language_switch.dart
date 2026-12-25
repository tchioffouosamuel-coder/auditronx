import 'package:flutter/material.dart';
import 'package:material_symbols_icons/symbols.dart';
import 'package:provider/provider.dart';

import '../../services/locale_provider.dart';
import '../../theme.dart';

/// Bascule compacte français / anglais, posée en pied des écrans d'accueil
/// pour changer la langue après le premier choix.
class LanguageSwitch extends StatelessWidget {
  const LanguageSwitch({super.key});

  @override
  Widget build(BuildContext context) {
    final provider = context.watch<LocaleProvider>();
    final current = provider.locale?.languageCode ?? 'fr';
    return Row(
      mainAxisAlignment: MainAxisAlignment.center,
      children: [
        const Icon(
          Symbols.translate_rounded,
          size: 16,
          color: AuditronColors.ink500,
        ),
        const SizedBox(width: 8),
        _Option(
          label: 'Français',
          selected: current == 'fr',
          onTap: () => provider.setLocale(const Locale('fr')),
        ),
        Text(
          '·',
          style: TextStyle(color: AuditronColors.ink100, fontSize: 14),
        ),
        _Option(
          label: 'English',
          selected: current == 'en',
          onTap: () => provider.setLocale(const Locale('en')),
        ),
      ],
    );
  }
}

class _Option extends StatelessWidget {
  const _Option({
    required this.label,
    required this.selected,
    required this.onTap,
  });

  final String label;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return TextButton(
      onPressed: selected ? null : onTap,
      style: TextButton.styleFrom(
        minimumSize: Size.zero,
        padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
        tapTargetSize: MaterialTapTargetSize.shrinkWrap,
        foregroundColor: AuditronColors.ink500,
      ),
      child: Text(
        label,
        style: TextStyle(
          fontSize: 13,
          fontWeight: selected ? FontWeight.w700 : FontWeight.w500,
          color: selected ? AuditronColors.brand700 : AuditronColors.ink500,
        ),
      ),
    );
  }
}
