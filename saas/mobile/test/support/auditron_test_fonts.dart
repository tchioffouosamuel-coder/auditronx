import 'package:auditron_x_app/theme.dart';
import 'package:flutter/services.dart';

Future<void> loadAuditronTestFonts() async {
  // Charte : une seule famille, Lato (body et display pointent dessus).
  final assets = {
    AuditronFonts.body: const [
      'Lato-Regular.ttf',
      'Lato-Bold.ttf',
      'Lato-Black.ttf',
      'Lato-Italic.ttf',
    ],
  };
  for (final entry in assets.entries) {
    final loader = FontLoader(entry.key);
    for (final file in entry.value) {
      loader.addFont(rootBundle.load('assets/fonts/$file'));
    }
    await loader.load();
  }
}
