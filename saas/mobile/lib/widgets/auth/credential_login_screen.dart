import 'package:flutter/material.dart';
import 'package:material_symbols_icons/symbols.dart';
import '../../l10n/app_localizations.dart';
import '../../services/api_client.dart';
import 'auth_scaffold.dart';

class CredentialLoginScreen extends StatefulWidget {
  const CredentialLoginScreen({
    super.key,
    required this.scope,
    required this.login,
    this.phone = false,
    this.contextLabel,
    this.contextLogoUrl,
    this.savedIdentifier,
    this.onSuccess,
    this.onBack,
    this.footerBuilder,
    this.stepOffset = 0,
    this.steps = 2,
    this.showRemember = false,
  });
  final String scope;
  final bool phone;
  final String? contextLabel;
  final String? contextLogoUrl;
  final Future<String?>? savedIdentifier;
  final Future<void> Function(String identifier, String password, bool remember)
  login;
  final VoidCallback? onSuccess, onBack;
  final Widget Function(bool busy)? footerBuilder;
  final int stepOffset, steps;

  /// Affiche la case « Rester connecté » (sur l'étape mot de passe). Décochée,
  /// la session n'est pas conservée après fermeture de l'app.
  final bool showRemember;

  @override
  State<CredentialLoginScreen> createState() => _CredentialLoginScreenState();
}

class _CredentialLoginScreenState extends State<CredentialLoginScreen> {
  final _identifier = TextEditingController();
  final _password = TextEditingController();
  final _form = GlobalKey<FormState>();
  bool _passwordStep = false, _busy = false, _obscure = true;
  bool _remember = true;
  String? _error;

  @override
  void initState() {
    super.initState();
    _loadIdentifier();
  }

  Future<void> _loadIdentifier() async {
    try {
      final value = await widget.savedIdentifier;
      if (mounted && _identifier.text.isEmpty && value != null) {
        _identifier.text = value;
      }
    } catch (error) {
      debugPrint('Identifiant mémorisé indisponible : $error');
    }
  }

  void _back() {
    if (_busy) return;
    FocusScope.of(context).unfocus();
    if (_passwordStep) {
      setState(() {
        _passwordStep = false;
        _password.clear();
        _obscure = true;
        _error = null;
      });
    } else if (widget.onBack != null) {
      widget.onBack!();
    } else {
      Navigator.of(context).maybePop();
    }
  }

  Future<void> _continue() async {
    if (_busy || !(_form.currentState?.validate() ?? false)) return;
    FocusScope.of(context).unfocus();
    if (!_passwordStep) {
      setState(() {
        _passwordStep = true;
        _error = null;
      });
      return;
    }
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await widget.login(_identifier.text.trim(), _password.text, _remember);
      if (mounted) widget.onSuccess?.call();
    } on ApiException catch (error) {
      if (mounted) setState(() => _error = error.message);
    } catch (error) {
      debugPrint('Connexion impossible : $error');
      if (mounted) {
        setState(
          () => _error = AppLocalizations.of(context).t('login.connectionFailed'),
        );
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  void dispose() {
    _identifier.dispose();
    _password.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final l10n = AppLocalizations.of(context);
    final canGoBack =
        _passwordStep ||
        widget.onBack != null ||
        Navigator.of(context).canPop();
    return PopScope(
      canPop: !_busy && !_passwordStep && widget.onBack == null,
      onPopInvokedWithResult: (didPop, result) {
        if (!didPop && !_busy && (_passwordStep || widget.onBack != null)) {
          _back();
        }
      },
      child: AuthScaffold(
        scope: widget.scope,
        step: widget.stepOffset + (_passwordStep ? 1 : 0),
        steps: widget.steps,
        icon: _passwordStep
            ? Symbols.lock_rounded
            : widget.phone
            ? Symbols.phone_iphone_rounded
            : Symbols.alternate_email_rounded,
        title: _passwordStep
            ? l10n.t('login.passwordTitle')
            : widget.phone
            ? l10n.t('login.phoneTitle')
            : l10n.t('login.emailTitle'),
        subtitle: _passwordStep
            ? _identifier.text.trim()
            : widget.contextLabel ??
                  (widget.phone
                      ? l10n.t('login.phoneSubtitle')
                      : l10n.t('login.emailSubtitle')),
        onBack: canGoBack && !_busy ? _back : null,
        footer: widget.footerBuilder?.call(_busy),
        contextLogoUrl: _passwordStep ? null : widget.contextLogoUrl,
        child: AutofillGroup(
          child: Form(
            key: _form,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                AnimatedSwitcher(
                  duration: const Duration(milliseconds: 180),
                  child: _passwordStep
                      ? TextFormField(
                          key: const ValueKey('password'),
                          controller: _password,
                          enabled: !_busy,
                          obscureText: _obscure,
                          autocorrect: false,
                          enableSuggestions: false,
                          autofillHints: const [AutofillHints.password],
                          textInputAction: TextInputAction.done,
                          decoration: InputDecoration(
                            labelText: l10n.t('common.password'),
                            floatingLabelBehavior: FloatingLabelBehavior.always,
                            errorMaxLines: 3,
                            prefixIcon: const Icon(Symbols.lock_rounded),
                            suffixIcon: IconButton(
                              tooltip: _obscure
                                  ? l10n.t('common.showPassword')
                                  : l10n.t('common.hidePassword'),
                              onPressed: _busy
                                  ? null
                                  : () => setState(() => _obscure = !_obscure),
                              icon: Icon(
                                _obscure
                                    ? Symbols.visibility_rounded
                                    : Symbols.visibility_off_rounded,
                              ),
                            ),
                          ),
                          validator: (value) => value == null || value.isEmpty
                              ? l10n.t('common.enterPassword')
                              : null,
                          onFieldSubmitted: (_) => _continue(),
                        )
                      : TextFormField(
                          key: const ValueKey('identifier'),
                          controller: _identifier,
                          keyboardType: widget.phone
                              ? TextInputType.phone
                              : TextInputType.emailAddress,
                          autocorrect: false,
                          autofillHints: [
                            widget.phone
                                ? AutofillHints.telephoneNumber
                                : AutofillHints.username,
                          ],
                          textInputAction: TextInputAction.next,
                          decoration: InputDecoration(
                            labelText: widget.phone
                                ? l10n.t('login.phoneLabel')
                                : l10n.t('login.emailLabel'),
                            floatingLabelBehavior: FloatingLabelBehavior.always,
                            errorMaxLines: 3,
                            prefixIcon: Icon(
                              widget.phone
                                  ? Symbols.phone_rounded
                                  : Symbols.mail_rounded,
                            ),
                          ),
                          validator: (value) {
                            final text = value?.trim() ?? '';
                            if (text.isEmpty) {
                              return widget.phone
                                  ? l10n.t('login.enterPhone')
                                  : l10n.t('login.enterEmail');
                            }
                            if (widget.phone
                                ? !RegExp(r'\d').hasMatch(text)
                                : !RegExp(
                                    r'^[^\s@]+@[^\s@]+\.[^\s@]+$',
                                  ).hasMatch(text)) {
                              return widget.phone
                                  ? l10n.t('login.checkPhone')
                                  : l10n.t('login.checkEmail');
                            }
                            return null;
                          },
                          onFieldSubmitted: (_) => _continue(),
                        ),
                ),
                if (_error != null) AuthError(_error!),
                if (_passwordStep && widget.showRemember)
                  Padding(
                    padding: const EdgeInsets.only(top: 4),
                    child: CheckboxListTile(
                      value: _remember,
                      onChanged: _busy
                          ? null
                          : (v) => setState(() => _remember = v ?? true),
                      title: Text(l10n.t('login.rememberMe')),
                      controlAffinity: ListTileControlAffinity.leading,
                      contentPadding: EdgeInsets.zero,
                      dense: true,
                    ),
                  ),
                const SizedBox(height: 24),
                FilledButton(
                  onPressed: _busy ? null : _continue,
                  child: Padding(
                    padding: const EdgeInsets.symmetric(vertical: 3),
                    child: _busy
                        ? const SizedBox(
                            width: 22,
                            height: 22,
                            child: CircularProgressIndicator(strokeWidth: 2),
                          )
                        : Row(
                            mainAxisAlignment: MainAxisAlignment.center,
                            children: [
                              Flexible(
                                child: Text(
                                  _passwordStep
                                      ? l10n.t('auth.signIn')
                                      : l10n.t('common.continue'),
                                  textAlign: TextAlign.center,
                                ),
                              ),
                              const SizedBox(width: 10),
                              const Icon(Symbols.arrow_forward_rounded, size: 20),
                            ],
                          ),
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}
