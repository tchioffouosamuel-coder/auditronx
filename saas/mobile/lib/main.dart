import 'dart:async';

import 'package:firebase_core/firebase_core.dart';
import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:intl/date_symbol_data_local.dart';
import 'package:provider/provider.dart';
import 'l10n/app_localizations.dart';
import 'widgets/auditron_loader.dart';
import 'screens/activation_screen.dart';
import 'screens/admin/admin_home_screen.dart';
import 'screens/home_screen.dart';
import 'screens/language_screen.dart';
import 'screens/session_recovery_screen.dart';
import 'screens/plateforme/plateforme_home_screen.dart';
import 'services/admin_session.dart';
import 'services/locale_provider.dart';
import 'services/offline/sync_engine.dart';
import 'services/plateforme_session.dart';
import 'services/push_notifications.dart';
import 'services/session.dart';
import 'theme.dart';
import 'widgets/app_update_gate.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  // Les sélecteurs de date sont utilisés dans les deux langues : on initialise
  // les symboles français ET anglais pour éviter un repli sur la locale
  // système quand l'utilisateur choisit l'anglais.
  await initializeDateFormatting('fr');
  await initializeDateFormatting('en');
  await Firebase.initializeApp();
  FirebaseMessaging.onBackgroundMessage(firebaseMessagingBackgroundHandler);

  // Mode offline (§offline-sync) : démarré une seule fois pour toute l'app,
  // rejoue automatiquement la file d'actions en attente au retour du réseau.
  unawaited(SyncEngine.instance.start());

  runApp(const AuditronXApp());
}

class AuditronXApp extends StatelessWidget {
  const AuditronXApp({super.key});

  @override
  Widget build(BuildContext context) {
    return MultiProvider(
      providers: [
        // Langue choisie par l'utilisateur : lue avant tout pour afficher
        // l'écran de sélection au tout premier lancement.
        ChangeNotifierProvider(create: (_) => LocaleProvider()..bootstrap()),
        ChangeNotifierProvider(create: (_) => Session()..bootstrap()),
        // Espace admin (§admin-mobile) : session indépendante de l'enseignant
        // — un même téléphone peut avoir les deux actives à la fois.
        ChangeNotifierProvider(create: (_) => AdminSession()..bootstrap()),
        ChangeNotifierProvider(create: (_) => PlateformeSession()..bootstrap()),
        ChangeNotifierProvider.value(value: SyncEngine.instance),
      ],
      child: Consumer<LocaleProvider>(
        builder: (context, localeProvider, _) => MaterialApp(
          title: 'Auditron X',
          debugShowCheckedModeBanner: false,
          theme: buildAuditronTheme(),
          // La langue suit le choix de l'utilisateur (défaut français tant
          // qu'aucun choix n'a été fait), ce qui garde les sélecteurs de date
          // et les libellés système cohérents avec le reste de l'interface.
          locale: localeProvider.locale ?? const Locale('fr'),
          supportedLocales: AppLocalizations.supportedLocales,
          localizationsDelegates: const [
            AppLocalizations.delegate,
            GlobalMaterialLocalizations.delegate,
            GlobalWidgetsLocalizations.delegate,
            GlobalCupertinoLocalizations.delegate,
          ],
          // Mise à jour in-app (§maj-app) : la modale est montée sous le
          // Navigator (et non dans `builder`, qui n'en a aucun au-dessus de
          // lui) pour pouvoir s'afficher par-dessus l'écran courant, quel que
          // soit l'espace — enseignant, admin ou plateforme.
          home: const _LanguageGate(),
        ),
      ),
    );
  }
}

/// Affiche l'écran de choix de langue tant qu'aucune langue n'a été choisie,
/// puis laisse place au parcours normal de l'app.
class _LanguageGate extends StatelessWidget {
  const _LanguageGate();

  @override
  Widget build(BuildContext context) {
    final localeProvider = context.watch<LocaleProvider>();
    if (localeProvider.loading) {
      return const Scaffold(body: Center(child: AuditronLoaderLogo(height: 72)));
    }
    if (!localeProvider.chosen) {
      return const LanguageScreen();
    }
    return const AppUpdateGate(child: _RootGate());
  }
}

/// Aiguille vers l'espace admin, l'activation ou l'écran principal enseignant
/// selon l'état des deux sessions. L'enseignant reste le cas par défaut de
/// l'app ; l'admin y accède via un lien depuis [ActivationScreen].
class _RootGate extends StatefulWidget {
  const _RootGate();

  @override
  State<_RootGate> createState() => _RootGateState();
}

class _RootGateState extends State<_RootGate> {
  bool _recovering = false;

  @override
  Widget build(BuildContext context) {
    final session = context.watch<Session>();
    final adminSession = context.watch<AdminSession>();
    final plateformeSession = context.watch<PlateformeSession>();

    if (session.loading || adminSession.loading || plateformeSession.loading) {
      return const Scaffold(body: Center(child: AuditronLoaderLogo(height: 72)));
    }

    if (plateformeSession.loggedIn) {
      _recovering = false;
      return const PlateformeHomeScreen();
    }
    if (!session.activated && adminSession.loggedIn) {
      _recovering = false;
      return const AdminHomeScreen();
    }
    if (session.needsRecovery && !_recovering) {
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (mounted && context.read<Session>().needsRecovery) {
          Navigator.of(context).popUntil((route) => route.isFirst);
        }
      });
    }
    _recovering = session.needsRecovery;
    if (session.activated) return const HomeScreen();
    if (session.needsRecovery) return const SessionRecoveryScreen();
    return const ActivationScreen();
  }
}
