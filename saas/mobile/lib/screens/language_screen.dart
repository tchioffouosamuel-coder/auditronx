import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../services/locale_provider.dart';
import '../theme.dart';
import '../widgets/auth/auth_pattern_background.dart';

/// Premier écran au tout premier lancement : choisir la langue de l'app.
///
/// Il précède le code établissement. Les libellés sont volontairement
/// bilingues (« Langue / Language ») puisqu'aucune langue n'est encore
/// choisie à ce stade.
class LanguageScreen extends StatelessWidget {
  const LanguageScreen({super.key});

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: Colors.white,
      body: Stack(
        fit: StackFit.expand,
        children: [
          const Positioned.fill(child: AuthPatternBackground()),
          SafeArea(
            child: LayoutBuilder(
              builder: (context, constraints) => SingleChildScrollView(
                child: Center(
                  child: ConstrainedBox(
                    constraints: BoxConstraints(
                      maxWidth: 480,
                      minHeight: constraints.maxHeight,
                    ),
                    child: Padding(
                      padding: const EdgeInsets.fromLTRB(24, 32, 24, 24),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.stretch,
                        mainAxisAlignment: MainAxisAlignment.center,
                        children: [
                          Row(
                            children: [
                              Image.asset(
                                'assets/logo.png',
                                width: 40,
                                height: 40,
                              ),
                              const SizedBox(width: 10),
                              const Text(
                                'Auditron-X',
                                style: TextStyle(
                                  fontFamily: AuditronFonts.display,
                                  fontSize: 18,
                                  fontWeight: FontWeight.w700,
                                  color: AuditronColors.ink900,
                                ),
                              ),
                            ],
                          ),
                          const SizedBox(height: 44),
                          Container(
                            width: 64,
                            height: 64,
                            decoration: BoxDecoration(
                              color: AuditronColors.brand50,
                              borderRadius: BorderRadius.circular(8),
                            ),
                            child: const Icon(
                              Icons.translate_rounded,
                              size: 30,
                              color: AuditronColors.brand700,
                            ),
                          ),
                          const SizedBox(height: 24),
                          const Text(
                            'Langue · Language',
                            style: TextStyle(
                              fontFamily: AuditronFonts.display,
                              fontSize: 26,
                              height: 1.25,
                              fontWeight: FontWeight.w700,
                              color: AuditronColors.ink900,
                            ),
                          ),
                          const SizedBox(height: 12),
                          const Text(
                            'Choisissez la langue de l’application.\n'
                            'Choose your app language.',
                            style: TextStyle(
                              fontSize: 14,
                              height: 1.5,
                              color: AuditronColors.ink500,
                            ),
                          ),
                          const SizedBox(height: 32),
                          _LanguageTile(
                            flag: '🇫🇷',
                            label: 'Français',
                            onTap: () => _choose(context, const Locale('fr')),
                          ),
                          const SizedBox(height: 12),
                          _LanguageTile(
                            flag: '🇬🇧',
                            label: 'English',
                            onTap: () => _choose(context, const Locale('en')),
                          ),
                        ],
                      ),
                    ),
                  ),
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }

  Future<void> _choose(BuildContext context, Locale locale) =>
      context.read<LocaleProvider>().setLocale(locale);
}

class _LanguageTile extends StatelessWidget {
  const _LanguageTile({
    required this.flag,
    required this.label,
    required this.onTap,
  });

  final String flag;
  final String label;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: Colors.white,
      borderRadius: BorderRadius.circular(12),
      child: InkWell(
        borderRadius: BorderRadius.circular(12),
        onTap: onTap,
        child: Container(
          padding: const EdgeInsets.symmetric(horizontal: 18, vertical: 18),
          decoration: BoxDecoration(
            border: Border.all(color: AuditronColors.ink100),
            borderRadius: BorderRadius.circular(12),
          ),
          child: Row(
            children: [
              Text(flag, style: const TextStyle(fontSize: 26)),
              const SizedBox(width: 16),
              Expanded(
                child: Text(
                  label,
                  style: const TextStyle(
                    fontSize: 16,
                    fontWeight: FontWeight.w600,
                    color: AuditronColors.ink900,
                  ),
                ),
              ),
              const Icon(
                Icons.arrow_forward_rounded,
                size: 20,
                color: AuditronColors.brand700,
              ),
            ],
          ),
        ),
      ),
    );
  }
}
