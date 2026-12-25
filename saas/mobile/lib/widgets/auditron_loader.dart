import 'dart:async';

import 'package:flutter/material.dart';
import 'package:lottie/lottie.dart';

/// Chemin de l'animation dans les assets (à déclarer dans pubspec.yaml).
const String kAuditronLoaderAsset = 'assets/animations/auditron_loader.json';

/// Symbole Auditron animé : il se dessine au trait, se colore, puis recommence.
///
/// S'utilise seul, par exemple dans un bouton ou sur un écran de démarrage :
/// `const AuditronLoaderLogo(height: 64)`.
class AuditronLoaderLogo extends StatelessWidget {
  const AuditronLoaderLogo({super.key, this.height = 92});

  /// Hauteur du symbole ; la largeur suit ses proportions.
  final double height;

  @override
  Widget build(BuildContext context) {
    // Si l'utilisateur a désactivé les animations sur son appareil,
    // on affiche le symbole fixe, entièrement coloré.
    final bool reduceMotion = MediaQuery.of(context).disableAnimations;

    return Lottie.asset(
      kAuditronLoaderAsset,
      height: height,
      fit: BoxFit.contain,
      controller:
          reduceMotion ? const AlwaysStoppedAnimation<double>(0.85) : null,
    );
  }
}

/// Carte d'attente Auditron : symbole animé, titre, explication et durée écoulée.
///
/// Le plus simple est de passer par [AuditronLoader.during], qui affiche la
/// carte par-dessus l'écran pendant qu'un traitement s'exécute :
///
/// ```dart
/// final bulletins = await AuditronLoader.during(
///   context,
///   task: service.preparerBulletins(),
///   title: 'Préparation des bulletins…',
///   message: 'Pour tout un établissement, cela peut prendre quelques minutes.',
/// );
/// ```
class AuditronLoader extends StatefulWidget {
  const AuditronLoader({
    super.key,
    required this.title,
    this.message,
    this.showElapsed = true,
    this.elapsedLabel = 'En cours depuis',
  });

  /// Ligne principale, par exemple « Préparation des bulletins… ».
  final String title;

  /// Explication facultative sous le titre.
  final String? message;

  /// Affiche ou non la durée écoulée en bas de la carte.
  final bool showElapsed;

  /// Texte placé devant la durée écoulée.
  final String elapsedLabel;

  /// Affiche le loader par-dessus l'écran tant que [task] n'est pas terminé,
  /// puis le referme et renvoie le résultat de [task].
  ///
  /// Le retour arrière et le toucher en dehors de la carte sont bloqués
  /// pendant le traitement. Si [task] échoue, le loader se referme quand même
  /// et l'erreur remonte à l'appelant.
  static Future<T> during<T>(
    BuildContext context, {
    required Future<T> task,
    required String title,
    String? message,
    bool showElapsed = true,
  }) async {
    final NavigatorState navigator = Navigator.of(context, rootNavigator: true);

    unawaited(
      showDialog<void>(
        context: context,
        barrierDismissible: false,
        barrierColor: const Color(0xD1F4F6F5),
        builder: (BuildContext dialogContext) {
          return PopScope(
            canPop: false,
            child: Center(
              child: Padding(
                padding: const EdgeInsets.all(24),
                child: AuditronLoader(
                  title: title,
                  message: message,
                  showElapsed: showElapsed,
                ),
              ),
            ),
          );
        },
      ),
    );

    try {
      return await task;
    } finally {
      navigator.pop();
    }
  }

  @override
  State<AuditronLoader> createState() => _AuditronLoaderState();
}

class _AuditronLoaderState extends State<AuditronLoader> {
  static const Color _ink = Color(0xFF14241D);
  static const Color _muted = Color(0xFF5F6E67);

  final Stopwatch _stopwatch = Stopwatch();
  Timer? _timer;

  @override
  void initState() {
    super.initState();
    _stopwatch.start();
    _timer = Timer.periodic(const Duration(seconds: 1), (Timer timer) {
      if (mounted) {
        setState(() {});
      }
    });
  }

  @override
  void dispose() {
    _timer?.cancel();
    _stopwatch.stop();
    super.dispose();
  }

  /// Durée écoulée au format m:ss.
  String get _elapsed {
    final int seconds = _stopwatch.elapsed.inSeconds;
    final String rest = (seconds % 60).toString().padLeft(2, '0');
    return '${seconds ~/ 60}:$rest';
  }

  @override
  Widget build(BuildContext context) {
    final BorderRadius radius = BorderRadius.circular(28);

    return Semantics(
      container: true,
      liveRegion: true,
      child: ConstrainedBox(
        constraints: const BoxConstraints(maxWidth: 448),
        child: DecoratedBox(
          decoration: BoxDecoration(
            borderRadius: radius,
            boxShadow: const <BoxShadow>[
              BoxShadow(
                color: Color(0x1F14241D),
                blurRadius: 60,
                offset: Offset(0, 24),
              ),
              BoxShadow(
                color: Color(0x0F14241D),
                blurRadius: 8,
                offset: Offset(0, 2),
              ),
            ],
          ),
          child: Material(
            color: Colors.white,
            borderRadius: radius,
            child: Padding(
              padding: const EdgeInsets.fromLTRB(36, 40, 36, 30),
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: <Widget>[
                  const ExcludeSemantics(child: AuditronLoaderLogo()),
                  const SizedBox(height: 22),
                  Text(
                    widget.title,
                    textAlign: TextAlign.center,
                    style: const TextStyle(
                      fontSize: 20,
                      height: 1.3,
                      fontWeight: FontWeight.w700,
                      color: _ink,
                    ),
                  ),
                  if (widget.message != null) ...<Widget>[
                    const SizedBox(height: 8),
                    Text(
                      widget.message!,
                      textAlign: TextAlign.center,
                      style: const TextStyle(
                        fontSize: 16,
                        height: 1.5,
                        color: _muted,
                      ),
                    ),
                  ],
                  if (widget.showElapsed) ...<Widget>[
                    const SizedBox(height: 22),
                    Text(
                      '${widget.elapsedLabel} $_elapsed',
                      textAlign: TextAlign.center,
                      style: const TextStyle(fontSize: 14, color: _muted),
                    ),
                  ],
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}
