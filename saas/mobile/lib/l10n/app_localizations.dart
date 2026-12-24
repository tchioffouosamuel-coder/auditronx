import 'package:flutter/widgets.dart';

/// Localisation de l'application (français / anglais).
///
/// Implémentation manuelle, sans génération de code : les traductions vivent
/// dans la table [_values], indexée par code langue puis par clé. Les écrans
/// lisent une chaîne avec `AppLocalizations.of(context).t('ma.cle')`. Une clé
/// absente de l'anglais retombe sur le français, puis sur la clé elle-même —
/// l'app reste donc affichable même si une traduction manque, ce qui permet de
/// traduire progressivement, écran par écran.
class AppLocalizations {
  AppLocalizations(this.locale);

  final Locale locale;

  static const List<Locale> supportedLocales = [Locale('fr'), Locale('en')];

  static const LocalizationsDelegate<AppLocalizations> delegate =
      _AppLocalizationsDelegate();

  static AppLocalizations of(BuildContext context) =>
      Localizations.of<AppLocalizations>(context, AppLocalizations) ??
      AppLocalizations(const Locale('fr'));

  String get languageCode => locale.languageCode;

  /// Chaîne traduite : langue courante, repli français, puis la clé brute.
  String t(String key) =>
      _values[languageCode]?[key] ?? _values['fr']?[key] ?? key;

  /// Indicateur de progression « Étape 1 sur 3 » (lu par les lecteurs d'écran).
  String step(int current, int total) => languageCode == 'en'
      ? 'Step $current of $total'
      : 'Étape $current sur $total';

  static const Map<String, Map<String, String>> _values = {
    'fr': {
      // Commun
      'common.continue': 'Continuer',
      'common.back': 'Retour',
      'common.password': 'Mot de passe',
      'common.enterPassword': 'Saisissez votre mot de passe.',
      'common.showPassword': 'Afficher le mot de passe',
      'common.hidePassword': 'Masquer le mot de passe',
      'common.secureConnection': 'Connexion sécurisée',
      // Espaces
      'auth.scope.teacher': 'Espace enseignant',
      'auth.scope.admin': 'Espace administration',
      'auth.scope.team': 'Équipe Auditron',
      'auth.signIn': 'Se connecter',
      // Connexion (identifiant / mot de passe)
      'login.passwordTitle': 'Votre mot de passe',
      'login.phoneTitle': 'Votre téléphone',
      'login.emailTitle': 'Votre adresse email',
      'login.phoneSubtitle': 'Le numéro associé à votre compte enseignant.',
      'login.emailSubtitle': 'L’adresse associée à votre compte.',
      'login.phoneLabel': 'Téléphone',
      'login.emailLabel': 'Email',
      'login.enterPhone': 'Saisissez votre numéro.',
      'login.enterEmail': 'Saisissez votre adresse email.',
      'login.checkPhone': 'Vérifiez votre numéro.',
      'login.checkEmail': 'Vérifiez votre adresse email.',
      'login.rememberMe': 'Rester connecté',
      'login.connectionFailed':
          'Connexion impossible. Vérifiez votre connexion et réessayez.',
      // Choix de l'établissement
      'establishment.title': 'Votre établissement',
      'establishment.subtitle':
          'Le code communiqué par votre établissement, ou son QR d’enrôlement.',
      'establishment.adminArea': 'Espace administration',
      'establishment.teamLogin': 'Connexion équipe Auditron',
      'establishment.readError': 'Impossible de lire votre établissement.',
      'establishment.changeError':
          'Impossible de changer d’établissement. Réessayez.',
      'establishment.defaultLabel': 'Établissement',
      'establishment.codeLabel': 'Code de l’établissement',
      'establishment.codeHint': 'Ex. LTM2026',
      'establishment.enterCode': 'Saisissez le code de votre établissement.',
      'establishment.invalidCode': 'Code d’établissement invalide.',
      'establishment.verifyFailed': 'Vérification impossible. Réessayez.',
      'establishment.scanQr': 'Scanner un QR',
      'establishment.qrTitle': 'QR de l’établissement',
      // Équipe Auditron (portail central)
      'team.subtitle': 'Votre compte du portail central Auditron.',
      // Rétablissement de session
      'recovery.title': 'Rétablir ma session',
      'recovery.action': 'Rétablir',
      'recovery.failed': 'Connexion impossible. Réessayez.',
      // Choix de la langue
      'language.title': 'Langue de l’application',
      'language.subtitle':
          'Choisissez la langue de l’application. Vous pourrez la changer plus tard.',
      'language.french': 'Français',
      'language.english': 'Anglais',
      'language.change': 'Langue',
    },
    'en': {
      // Common
      'common.continue': 'Continue',
      'common.back': 'Back',
      'common.password': 'Password',
      'common.enterPassword': 'Enter your password.',
      'common.showPassword': 'Show password',
      'common.hidePassword': 'Hide password',
      'common.secureConnection': 'Secure connection',
      // Areas
      'auth.scope.teacher': 'Teacher area',
      'auth.scope.admin': 'Administration area',
      'auth.scope.team': 'Auditron team',
      'auth.signIn': 'Sign in',
      // Sign-in (identifier / password)
      'login.passwordTitle': 'Your password',
      'login.phoneTitle': 'Your phone number',
      'login.emailTitle': 'Your email address',
      'login.phoneSubtitle': 'The number linked to your teacher account.',
      'login.emailSubtitle': 'The address linked to your account.',
      'login.phoneLabel': 'Phone',
      'login.emailLabel': 'Email',
      'login.enterPhone': 'Enter your phone number.',
      'login.enterEmail': 'Enter your email address.',
      'login.checkPhone': 'Check your phone number.',
      'login.checkEmail': 'Check your email address.',
      'login.rememberMe': 'Keep me signed in',
      'login.connectionFailed':
          'Sign-in failed. Check your connection and try again.',
      // School selection
      'establishment.title': 'Your school',
      'establishment.subtitle':
          'The code provided by your school, or its enrolment QR code.',
      'establishment.adminArea': 'Administration area',
      'establishment.teamLogin': 'Auditron team login',
      'establishment.readError': 'Could not read your school.',
      'establishment.changeError': 'Could not change school. Try again.',
      'establishment.defaultLabel': 'School',
      'establishment.codeLabel': 'School code',
      'establishment.codeHint': 'e.g. LTM2026',
      'establishment.enterCode': 'Enter your school code.',
      'establishment.invalidCode': 'Invalid school code.',
      'establishment.verifyFailed': 'Verification failed. Try again.',
      'establishment.scanQr': 'Scan a QR code',
      'establishment.qrTitle': 'School QR code',
      // Auditron team (central portal)
      'team.subtitle': 'Your Auditron central portal account.',
      // Session recovery
      'recovery.title': 'Restore my session',
      'recovery.action': 'Restore',
      'recovery.failed': 'Sign-in failed. Try again.',
      // Language selection
      'language.title': 'App language',
      'language.subtitle':
          'Choose the app language. You can change it later.',
      'language.french': 'French',
      'language.english': 'English',
      'language.change': 'Language',
    },
  };
}

class _AppLocalizationsDelegate
    extends LocalizationsDelegate<AppLocalizations> {
  const _AppLocalizationsDelegate();

  @override
  bool isSupported(Locale locale) =>
      AppLocalizations.supportedLocales
          .any((l) => l.languageCode == locale.languageCode);

  @override
  Future<AppLocalizations> load(Locale locale) async =>
      AppLocalizations(locale);

  @override
  bool shouldReload(_AppLocalizationsDelegate old) => false;
}
