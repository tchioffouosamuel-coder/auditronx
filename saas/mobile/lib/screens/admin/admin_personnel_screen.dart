import 'package:auditron_x_app/utils/photo_picker.dart';
import 'package:material_symbols_icons/symbols.dart';
import 'package:auditron_x_app/widgets/auditron_loader.dart';
import 'package:flutter/material.dart';

import '../../services/admin_api_client.dart';
import '../../services/api_client.dart';
import '../../services/offline/offline_cache.dart';
import '../../theme.dart';
import '../../widgets/admin/admin_crud_screen.dart';
import '../../widgets/admin/admin_field_spec.dart';
import '../../widgets/admin/spreadsheet_actions.dart';

/// Gestion du personnel (§4.2 — admin-mobile) — équivalent mobile de
/// `PersonnelPage.jsx` : CRUD générique + gestion de la photo de référence
/// (§5 — enrôlement facial embarqué ESP-WHO), qui passe par un endpoint
/// multipart dédié (`POST/DELETE /personnel/{id}/photo`) séparé du
/// formulaire CRUD standard.
class AdminPersonnelScreen extends StatelessWidget {
  AdminPersonnelScreen({super.key});

  final _key = GlobalKey<AdminCrudScreenState>();

  static const List<AdminFieldOption> _sections = [
    AdminFieldOption('Industrielle', 'Industrielle'),
    AdminFieldOption('STT', 'STT'),
    AdminFieldOption('Générale', 'Générale'),
    AdminFieldOption('Administration', 'Administration'),
    AdminFieldOption('Anglophone', 'Anglophone'),
    AdminFieldOption('Francophone', 'Francophone'),
  ];

  static final List<AdminFieldSpec> _fields = [
    const AdminFieldSpec(key: 'nom', label: 'Nom', required: true),
    const AdminFieldSpec(key: 'matricule', label: 'Matricule', required: true),
    const AdminFieldSpec(key: 'email', label: 'Email'),
    const AdminFieldSpec(key: 'fonction', label: 'Fonction'),
    const AdminFieldSpec(
      key: 'section',
      label: 'Section',
      type: AdminFieldType.select,
      options: _sections,
    ),
    AdminFieldSpec(
      key: 'specialite_id',
      label: 'Spécialité de base (affectation)',
      type: AdminFieldType.select,
      optionsEndpoint: '/specialites',
      optionLabel: (s) => '${s['code']} · ${s['nom']}',
    ),
    const AdminFieldSpec(key: 'grade', label: 'Grade'),
    const AdminFieldSpec(key: 'tel', label: 'Téléphone'),
    const AdminFieldSpec(key: 'poste', label: 'Poste'),
    const AdminFieldSpec(
      key: 'heures_dues',
      label: 'Heures dues par semaine',
      type: AdminFieldType.number,
    ),
    const AdminFieldSpec(
      key: 'abattement',
      label: 'Abattement (heures par semaine)',
      type: AdminFieldType.number,
    ),
    const AdminFieldSpec(
      key: 'date_prise_service',
      label: 'Date de prise de service',
      type: AdminFieldType.date,
    ),
    const AdminFieldSpec(
      key: 'password',
      label: 'Mot de passe',
      type: AdminFieldType.password,
      helperText:
          'Connexion mobile. Vide : ChangeMe123! à la création, inchangé en '
          'modification. Obligatoire pour un compte administrateur.',
    ),
    const AdminFieldSpec(
      key: 'est_admin',
      label: 'Compte administrateur',
      type: AdminFieldType.checkbox,
    ),
  ];

  Future<void> _openDetails(
    BuildContext context,
    Map<String, dynamic> item,
  ) async {
    await showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      useSafeArea: true,
      showDragHandle: true,
      builder: (_) => _PersonnelDetailsSheet(
        item: item,
        onEdit: () async {
          Navigator.pop(context);
          await _key.currentState?.editItem(item);
        },
        onDelete: () async {
          Navigator.pop(context);
          await _key.currentState?.deleteItem(item);
        },
        onChangePassword: () async {
          Navigator.pop(context);
          await _changePassword(context, item);
        },
        onManagePhoto: () async {
          Navigator.pop(context);
          await _openPhotoMenu(context, item);
        },
      ),
    );
  }

  Future<void> _changePassword(
    BuildContext context,
    Map<String, dynamic> item,
  ) async {
    final changed = await showModalBottomSheet<bool>(
      context: context,
      isScrollControlled: true,
      builder: (_) => _PersonnelPasswordSheet(item: item),
    );
    if (changed != true || !context.mounted) return;
    ScaffoldMessenger.of(context)
      ..hideCurrentSnackBar()
      ..showSnackBar(
        SnackBar(
          content: Text(
            'Mot de passe de ${item['nom'] ?? 'ce compte'} modifié.',
          ),
          backgroundColor: AuditronColors.brand700,
        ),
      );
  }

  Future<void> _changePhoto(
    BuildContext context,
    Map<String, dynamic> item,
    SourcePhoto source,
  ) async {
    final photo = await recupererPhoto(source);
    if (photo == null) return;

    try {
      await AdminApiClient.instance.sendMultipart(
        '/personnel/${item['id']}/photo',
        fileField: 'photo',
        fileBytes: photo.bytes,
        filename: photo.name,
      );
      await _key.currentState?.refresh();
    } on ApiException catch (e) {
      if (context.mounted) {
        ScaffoldMessenger.of(
          context,
        ).showSnackBar(SnackBar(content: Text(e.message)));
      }
    }
  }

  Future<void> _deletePhoto(
    BuildContext context,
    Map<String, dynamic> item,
  ) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (_) => AlertDialog(
        title: const Text('Supprimer cette photo ?'),
        content: Text(item['nom']?.toString() ?? ''),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context, false),
            child: const Text('Annuler'),
          ),
          TextButton(
            onPressed: () => Navigator.pop(context, true),
            child: const Text('Supprimer'),
          ),
        ],
      ),
    );
    if (confirmed != true) return;

    try {
      await AdminApiClient.instance.delete('/personnel/${item['id']}/photo');
      await _key.currentState?.refresh();
      if (context.mounted) {
        ScaffoldMessenger.of(context)
          ..hideCurrentSnackBar()
          ..showSnackBar(
            const SnackBar(
              content: Text('Suppression réussie.'),
              backgroundColor: AuditronColors.brand700,
            ),
          );
      }
    } on ApiException catch (e) {
      if (context.mounted) {
        ScaffoldMessenger.of(
          context,
        ).showSnackBar(SnackBar(content: Text(e.message)));
      }
    }
  }

  Future<void> _openPhotoMenu(
    BuildContext context,
    Map<String, dynamic> item,
  ) async {
    final hasPhoto = item['photo_url'] != null;
    final choice = await showModalBottomSheet<String>(
      context: context,
      builder: (_) => SafeArea(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            ListTile(
              leading: const Icon(Symbols.photo_camera_rounded),
              title: const Text('Prendre une photo'),
              onTap: () => Navigator.pop(context, 'camera'),
            ),
            ListTile(
              leading: const Icon(Symbols.image_rounded),
              title: const Text('Choisir un fichier'),
              onTap: () => Navigator.pop(context, 'fichier'),
            ),
            if (hasPhoto)
              ListTile(
                leading: const Icon(Symbols.delete_rounded),
                title: const Text('Supprimer la photo'),
                onTap: () => Navigator.pop(context, 'delete'),
              ),
          ],
        ),
      ),
    );
    if (choice == 'camera' && context.mounted) {
      await _changePhoto(context, item, SourcePhoto.camera);
    } else if (choice == 'fichier' && context.mounted) {
      await _changePhoto(context, item, SourcePhoto.fichier);
    } else if (choice == 'delete' && context.mounted) {
      await _deletePhoto(context, item);
    }
  }

  @override
  Widget build(BuildContext context) {
    return AdminCrudScreen(
      key: _key,
      title: 'Personnel',
      resourcePath: '/personnel',
      cacheKey: 'admin_personnel',
      icon: Symbols.badge_rounded,
      fields: _fields,
      onItemTap: _openDetails,
      itemTitle: (item) => item['nom']?.toString() ?? '—',
      itemSubtitle: (item) => [
        item['matricule'],
        item['fonction'],
        item['section'],
      ].where((v) => v != null && v.toString().isNotEmpty).join(' · '),
      searchFields: const [
        'nom',
        'matricule',
        'email',
        'fonction',
        'section',
        'grade',
        'tel',
        'poste',
      ],
      searchHint: 'Rechercher un nom, matricule, email…',
      headerActions: (context, refresh) => [
        SpreadsheetActionsBar(entity: 'personnel', onImported: refresh),
      ],
      customListBuilder: (context, items, onEdit, onDelete) =>
          ListView.separated(
            physics: const AlwaysScrollableScrollPhysics(),
            padding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
            itemCount: items.length,
            separatorBuilder: (_, _) => const SizedBox(height: 8),
            itemBuilder: (context, index) {
              final item = Map<String, dynamic>.from(items[index] as Map);
              final matricule = item['matricule']?.toString() ?? '';
              final role = [item['fonction'], item['section']]
                  .where(
                    (value) => value != null && value.toString().isNotEmpty,
                  )
                  .join(' · ');
              return Semantics(
                button: true,
                hint: 'Ouvrir la fiche du personnel',
                child: Card(
                  clipBehavior: Clip.antiAlias,
                  child: InkWell(
                    onTap: () => _openDetails(context, item),
                    child: Padding(
                      padding: const EdgeInsets.all(16),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.stretch,
                        children: [
                          Text(
                            item['nom']?.toString() ?? '—',
                            style: Theme.of(context).textTheme.titleMedium
                                ?.copyWith(color: AuditronColors.ink900),
                          ),
                          if (matricule.isNotEmpty) ...[
                            const SizedBox(height: 6),
                            Text(
                              matricule,
                              style: const TextStyle(
                                color: AuditronColors.ink500,
                              ),
                            ),
                          ],
                          if (role.isNotEmpty) ...[
                            const SizedBox(height: 6),
                            Text(
                              role,
                              style: const TextStyle(
                                color: AuditronColors.ink500,
                              ),
                            ),
                          ],
                          if (item['est_admin'] == true) ...[
                            const SizedBox(height: 8),
                            const Text(
                              'Compte administrateur',
                              style: TextStyle(
                                color: AuditronColors.orange700,
                                fontWeight: FontWeight.w700,
                              ),
                            ),
                          ],
                        ],
                      ),
                    ),
                  ),
                ),
              );
            },
          ),
    );
  }
}

class _PersonnelDetailsSheet extends StatelessWidget {
  final Map<String, dynamic> item;
  final Future<void> Function() onEdit;
  final Future<void> Function() onDelete;
  final Future<void> Function() onChangePassword;
  final Future<void> Function() onManagePhoto;

  const _PersonnelDetailsSheet({
    required this.item,
    required this.onEdit,
    required this.onDelete,
    required this.onChangePassword,
    required this.onManagePhoto,
  });

  Future<Map<String, dynamic>> _loadAttendance() async {
    final data = await OfflineCache.instance.readThrough(
      'admin_personnel_${item['id']}_assiduite',
      () => AdminApiClient.instance.get('/personnel/${item['id']}/assiduite'),
    );
    return data is Map ? Map<String, dynamic>.from(data) : <String, dynamic>{};
  }

  @override
  Widget build(BuildContext context) {
    final details =
        [
              ('Matricule', item['matricule']),
              ('Email', item['email']),
              ('Fonction', item['fonction']),
              ('Section', item['section']),
              ('Grade', item['grade']),
              ('Téléphone', item['tel']),
              ('Poste', item['poste']),
              ('Heures dues', item['heures_dues']),
              ('Abattement (heures)', item['abattement']),
              ('Prise de service', item['date_prise_service']),
            ]
            .where(
              (entry) => entry.$2 != null && entry.$2.toString().isNotEmpty,
            )
            .toList();

    return SafeArea(
      child: Padding(
        padding: const EdgeInsets.fromLTRB(20, 12, 20, 20),
        child: SingleChildScrollView(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Text(
                item['nom']?.toString() ?? 'Personnel',
                style: Theme.of(context).textTheme.headlineSmall,
              ),
              if (item['photo_url'] is String &&
                  (item['photo_url'] as String).isNotEmpty) ...[
                const SizedBox(height: 12),
                Align(
                  alignment: Alignment.centerLeft,
                  child: ClipRRect(
                    borderRadius: BorderRadius.circular(8),
                    child: Image.network(
                      item['photo_url'] as String,
                      width: 88,
                      height: 88,
                      fit: BoxFit.cover,
                      errorBuilder: (_, _, _) => const SizedBox(
                        width: 88,
                        height: 88,
                        child: Icon(
                          Symbols.person_rounded,
                          color: AuditronColors.ink500,
                        ),
                      ),
                    ),
                  ),
                ),
              ],
              const SizedBox(height: 16),
              Wrap(
                spacing: 12,
                runSpacing: 12,
                children: [
                  SizedBox.square(
                    dimension: 48,
                    child: IconButton.filled(
                      onPressed: onEdit,
                      tooltip: 'Modifier',
                      style: IconButton.styleFrom(
                        backgroundColor: AuditronColors.orange700,
                        foregroundColor: Colors.white,
                      ),
                      icon: const Icon(Symbols.edit_rounded),
                    ),
                  ),
                  SizedBox.square(
                    dimension: 48,
                    child: IconButton.outlined(
                      onPressed: onManagePhoto,
                      tooltip: 'Gérer la photo',
                      icon: const Icon(Symbols.photo_camera_rounded),
                    ),
                  ),
                  SizedBox.square(
                    dimension: 48,
                    child: IconButton.outlined(
                      onPressed: onDelete,
                      tooltip: 'Supprimer',
                      style: IconButton.styleFrom(
                        foregroundColor: Colors.red.shade700,
                      ),
                      icon: const Icon(Symbols.delete_rounded),
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 16),
              SizedBox(
                width: double.infinity,
                child: OutlinedButton.icon(
                  onPressed: () => _openSchedule(context),
                  icon: const Icon(Symbols.calendar_month_rounded),
                  label: const Text('Emploi du temps'),
                ),
              ),
              const SizedBox(height: 10),
              SizedBox(
                width: double.infinity,
                child: OutlinedButton.icon(
                  onPressed: onChangePassword,
                  icon: const Icon(Symbols.lock_reset_rounded),
                  label: const Text('Modifier le mot de passe'),
                ),
              ),
              const SizedBox(height: 12),
              ...details.map(
                (entry) => ListTile(
                  contentPadding: EdgeInsets.zero,
                  dense: true,
                  title: Text(
                    entry.$1,
                    style: const TextStyle(
                      fontSize: 12,
                      fontWeight: FontWeight.w700,
                      color: AuditronColors.brand700,
                      letterSpacing: 0.3,
                    ),
                  ),
                  subtitle: Text(
                    entry.$2.toString(),
                    style: const TextStyle(
                      fontSize: 16,
                      fontWeight: FontWeight.w600,
                      color: AuditronColors.ink900,
                    ),
                  ),
                ),
              ),
              const Divider(height: 24),
              Text(
                'Assiduité du mois',
                style: Theme.of(context).textTheme.titleMedium,
              ),
              FutureBuilder<Map<String, dynamic>>(
                future: _loadAttendance(),
                builder: (context, snapshot) {
                  if (snapshot.connectionState != ConnectionState.done)
                    return const Padding(
                      padding: EdgeInsets.symmetric(vertical: 20),
                      child: Center(child: AuditronLoaderLogo(height: 64)),
                    );
                  if (snapshot.hasError)
                    return Padding(
                      padding: const EdgeInsets.symmetric(vertical: 12),
                      child: Text(
                        'Taux indisponible : ${snapshot.error}',
                        style: const TextStyle(color: Colors.red),
                      ),
                    );
                  final data = snapshot.data ?? const <String, dynamic>{};
                  final rate = data['taux_assiduite'] ?? 0;
                  return ListTile(
                    contentPadding: EdgeInsets.zero,
                    leading: const Icon(
                      Symbols.insights_rounded,
                      color: AuditronColors.brand700,
                    ),
                    title: Text(
                      '$rate%',
                      style: const TextStyle(
                        fontSize: 30,
                        fontWeight: FontWeight.w700,
                      ),
                    ),
                    subtitle: Text(
                      '${data['jours_presents'] ?? 0} / ${data['jours_attendus'] ?? 0} jours attendus selon l’emploi du temps',
                    ),
                  );
                },
              ),
            ],
          ),
        ),
      ),
    );
  }

  Future<void> _openSchedule(BuildContext context) async {
    await showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      builder: (_) => _TeacherScheduleSheet(item: item),
    );
  }
}

/// Modification du mot de passe d'un compte du personnel par un admin : pas
/// de mot de passe actuel à saisir, contrairement à `ChangePasswordScreen`
/// (self-service). Passe par `PUT /personnel/{id}` avec le seul champ
/// `password` — l'API le recopie sur le compte administrateur lié si
/// `est_admin`. En ligne uniquement : un mot de passe en clair n'a pas sa
/// place dans la file d'actions hors ligne.
class _PersonnelPasswordSheet extends StatefulWidget {
  final Map<String, dynamic> item;
  const _PersonnelPasswordSheet({required this.item});

  @override
  State<_PersonnelPasswordSheet> createState() =>
      _PersonnelPasswordSheetState();
}

class _PersonnelPasswordSheetState extends State<_PersonnelPasswordSheet> {
  // Même minimum que la validation de l'API (EnseignantController).
  static const _minLength = 6;

  final _formKey = GlobalKey<FormState>();
  final _newController = TextEditingController();
  final _confirmController = TextEditingController();
  bool _obscure = true;
  bool _submitting = false;
  String? _error;

  @override
  void dispose() {
    _newController.dispose();
    _confirmController.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (!(_formKey.currentState?.validate() ?? false)) return;

    setState(() {
      _submitting = true;
      _error = null;
    });
    try {
      await AdminApiClient.instance.put('/personnel/${widget.item['id']}', {
        'password': _newController.text,
      });
      if (mounted) Navigator.pop(context, true);
    } on ApiException catch (e) {
      if (mounted) {
        setState(() {
          _submitting = false;
          _error = e.statusCode == 0
              ? 'Pas de connexion au serveur : le mot de passe n’a pas été modifié.'
              : _firstMessage(e);
        });
      }
    }
  }

  String _firstMessage(ApiException e) {
    if (e.errors is Map && (e.errors as Map).isNotEmpty) {
      final firstFieldErrors = (e.errors as Map).values.first;
      if (firstFieldErrors is List && firstFieldErrors.isNotEmpty) {
        return firstFieldErrors.first.toString();
      }
    }
    return e.message;
  }

  @override
  Widget build(BuildContext context) {
    return SafeArea(
      child: Padding(
        // viewInsets : la feuille remonte au-dessus du clavier.
        padding: EdgeInsets.fromLTRB(
          20,
          12,
          20,
          MediaQuery.of(context).viewInsets.bottom + 20,
        ),
        child: SingleChildScrollView(
          child: Form(
            key: _formKey,
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Center(
                  child: Container(
                    width: 42,
                    height: 4,
                    decoration: BoxDecoration(
                      color: Colors.black26,
                      borderRadius: BorderRadius.circular(4),
                    ),
                  ),
                ),
                const SizedBox(height: 18),
                Text(
                  'Modifier le mot de passe',
                  style: Theme.of(context).textTheme.headlineSmall,
                ),
                Text(
                  widget.item['nom']?.toString() ?? 'Personnel',
                  style: const TextStyle(color: AuditronColors.ink500),
                ),
                const SizedBox(height: 16),
                TextFormField(
                  controller: _newController,
                  obscureText: _obscure,
                  autofocus: true,
                  decoration: InputDecoration(
                    labelText: 'Nouveau mot de passe',
                    suffixIcon: IconButton(
                      icon: Icon(
                        _obscure ? Symbols.visibility_off_rounded : Symbols.visibility_rounded,
                        size: 18,
                      ),
                      onPressed: () => setState(() => _obscure = !_obscure),
                    ),
                  ),
                  validator: (v) {
                    if (v == null || v.isEmpty) return 'Requis.';
                    if (v.length < _minLength) {
                      return '$_minLength caractères minimum.';
                    }
                    return null;
                  },
                ),
                const SizedBox(height: 12),
                TextFormField(
                  controller: _confirmController,
                  obscureText: _obscure,
                  decoration: const InputDecoration(
                    labelText: 'Confirmer le mot de passe',
                  ),
                  validator: (v) => v != _newController.text
                      ? 'Les mots de passe ne correspondent pas.'
                      : null,
                  onFieldSubmitted: (_) => _submitting ? null : _submit(),
                ),
                if (_error != null) ...[
                  const SizedBox(height: 12),
                  Text(_error!, style: const TextStyle(color: Colors.red)),
                ],
                const SizedBox(height: 20),
                Row(
                  children: [
                    Expanded(
                      child: OutlinedButton(
                        onPressed: _submitting
                            ? null
                            : () => Navigator.pop(context, false),
                        child: const Text('Annuler'),
                      ),
                    ),
                    const SizedBox(width: 12),
                    Expanded(
                      child: FilledButton(
                        onPressed: _submitting ? null : _submit,
                        child: _submitting
                            ? const SizedBox(
                                height: 18,
                                width: 18,
                                child: CircularProgressIndicator(
                                  strokeWidth: 2,
                                  color: Colors.white,
                                ),
                              )
                            : const Text('Enregistrer'),
                      ),
                    ),
                  ],
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

class _TeacherScheduleSheet extends StatelessWidget {
  final Map<String, dynamic> item;
  const _TeacherScheduleSheet({required this.item});

  Future<List<Map<String, dynamic>>> _load() async {
    final data = await OfflineCache.instance.readThrough(
      'admin_personnel_${item['id']}_emplois',
      () => AdminApiClient.instance.getAllPages(
        '/emplois?enseignant_id=${item['id']}',
      ),
    );
    return (data as List? ?? const [])
        .whereType<Map>()
        .map((entry) => Map<String, dynamic>.from(entry))
        .toList();
  }

  @override
  Widget build(BuildContext context) {
    return SafeArea(
      child: Padding(
        padding: const EdgeInsets.fromLTRB(20, 12, 20, 20),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Center(
              child: Container(
                width: 42,
                height: 4,
                decoration: BoxDecoration(
                  color: Colors.black26,
                  borderRadius: BorderRadius.circular(4),
                ),
              ),
            ),
            const SizedBox(height: 18),
            Text(
              'Emploi du temps',
              style: Theme.of(context).textTheme.headlineSmall,
            ),
            Text(
              item['nom']?.toString() ?? 'Enseignant',
              style: const TextStyle(color: AuditronColors.ink500),
            ),
            const SizedBox(height: 12),
            Flexible(
              child: FutureBuilder<List<Map<String, dynamic>>>(
                future: _load(),
                builder: (context, snapshot) {
                  if (snapshot.connectionState != ConnectionState.done)
                    return const Center(
                      child: Padding(
                        padding: EdgeInsets.all(28),
                        child: CircularProgressIndicator(),
                      ),
                    );
                  if (snapshot.hasError)
                    return Padding(
                      padding: const EdgeInsets.all(16),
                      child: Text(
                        'Impossible de charger l’emploi du temps : ${snapshot.error}',
                        style: const TextStyle(color: Colors.red),
                      ),
                    );
                  final byDay = <int, List<Map<String, dynamic>>>{};
                  for (final course in snapshot.data ?? const [])
                    byDay
                        .putIfAbsent(
                          (course['jour'] as num?)?.toInt() ?? 0,
                          () => [],
                        )
                        .add(course);
                  if (byDay.isEmpty)
                    return const Padding(
                      padding: EdgeInsets.all(24),
                      child: Text('Aucun cours planifié.'),
                    );
                  final today = DateTime.now().weekday;
                  final days = byDay.keys.toList()
                    ..sort(
                      (a, b) =>
                          ((a - today + 7) % 7).compareTo((b - today + 7) % 7),
                    );
                  return ListView(
                    shrinkWrap: true,
                    children: [
                      for (final day in days)
                        ExpansionTile(
                          initiallyExpanded: day == today,
                          title: Text(
                            _dayName(day),
                            style: TextStyle(
                              fontWeight: day == today
                                  ? FontWeight.w700
                                  : FontWeight.w400,
                              color: day == today
                                  ? AuditronColors.brand700
                                  : null,
                            ),
                          ),
                          subtitle: day == today
                              ? const Text("Aujourd'hui")
                              : null,
                          children: [
                            for (final course
                                in (byDay[day]!..sort(
                                  (a, b) => '${a['heure_debut']}'.compareTo(
                                    '${b['heure_debut']}',
                                  ),
                                )))
                              ListTile(
                                leading: Icon(
                                  Symbols.schedule_rounded,
                                  color: AuditronColors.brand700,
                                ),
                                title: Text(
                                  '${course['heure_debut']}–${course['heure_fin']}',
                                ),
                                subtitle: Text(
                                  '${course['classe']?['nom'] ?? 'Classe'} · ${course['discipline']?['nom'] ?? 'Matière'}${course['salle'] != null ? ' · ${course['salle']}' : ''}',
                                ),
                              ),
                          ],
                        ),
                    ],
                  );
                },
              ),
            ),
          ],
        ),
      ),
    );
  }

  static String _dayName(int day) =>
      const {
        1: 'Lundi',
        2: 'Mardi',
        3: 'Mercredi',
        4: 'Jeudi',
        5: 'Vendredi',
        6: 'Samedi',
        7: 'Dimanche',
      }[day] ??
      'Jour inconnu';
}
