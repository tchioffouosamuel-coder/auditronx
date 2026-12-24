import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../l10n/app_localizations.dart';
import '../../services/plateforme_session.dart';
import '../../widgets/auth/credential_login_screen.dart';

class PlateformeLoginScreen extends StatelessWidget {
  const PlateformeLoginScreen({super.key});
  @override
  Widget build(BuildContext context) => CredentialLoginScreen(
    scope: AppLocalizations.of(context).t('auth.scope.team'),
    contextLabel: AppLocalizations.of(context).t('team.subtitle'),
    login: (email, password, _) =>
        context.read<PlateformeSession>().login(email, password),
    onSuccess: () => Navigator.of(context).popUntil((route) => route.isFirst),
  );
}
