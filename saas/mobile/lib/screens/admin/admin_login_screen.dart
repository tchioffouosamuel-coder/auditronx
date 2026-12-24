import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../l10n/app_localizations.dart';
import '../../services/admin_api_client.dart';
import '../../services/admin_session.dart';
import '../../widgets/auth/credential_login_screen.dart';

class AdminLoginScreen extends StatelessWidget {
  const AdminLoginScreen({super.key});
  @override
  Widget build(BuildContext context) => CredentialLoginScreen(
    scope: AppLocalizations.of(context).t('auth.scope.admin'),
    showRemember: true,
    savedIdentifier: AdminApiClient.instance.lastEmail,
    login: (email, password, remember) async {
      await context.read<AdminSession>().login(
        email,
        password,
        remember: remember,
      );
      // Sur un appareil partagé (« Rester connecté » décoché), on ne pré-remplit
      // pas non plus l'email la prochaine fois.
      if (remember) await AdminApiClient.instance.saveLastEmail(email);
    },
    onSuccess: () => Navigator.of(context).popUntil((route) => route.isFirst),
  );
}
