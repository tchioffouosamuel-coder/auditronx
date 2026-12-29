import 'dart:typed_data';

import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';
import 'package:material_symbols_icons/symbols.dart';
import 'package:permission_handler/permission_handler.dart';

/// Source d'une photo : la caméra de l'appareil, ou un fichier existant.
enum SourcePhoto { camera, fichier }

/// Une photo choisie, prête à envoyer en multipart.
class PhotoChoisie {
  const PhotoChoisie(this.bytes, this.name);

  final Uint8List bytes;
  final String name;
}

/// Feuille de choix « Prendre une photo » / « Choisir un fichier ».
/// Renvoie la source retenue, ou null si l'utilisateur annule.
Future<SourcePhoto?> choisirSourcePhoto(BuildContext context) {
  return showModalBottomSheet<SourcePhoto>(
    context: context,
    builder: (_) => SafeArea(
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          ListTile(
            leading: const Icon(Symbols.photo_camera_rounded),
            title: const Text('Prendre une photo'),
            onTap: () => Navigator.pop(context, SourcePhoto.camera),
          ),
          ListTile(
            leading: const Icon(Symbols.image_rounded),
            title: const Text('Choisir un fichier'),
            onTap: () => Navigator.pop(context, SourcePhoto.fichier),
          ),
        ],
      ),
    ),
  );
}

/// Récupère une photo depuis la source demandée. `camera` ouvre l'appareil
/// photo (image_picker), `fichier` ouvre le sélecteur de fichiers. Renvoie null
/// si l'utilisateur annule ou si la lecture échoue.
Future<PhotoChoisie?> recupererPhoto(SourcePhoto source) async {
  if (source == SourcePhoto.camera) {
    // Le manifeste déclare la permission CAMERA (mobile_scanner) : Android
    // exige alors un accord explicite avant la capture par image_picker.
    final statut = await Permission.camera.request();
    if (!statut.isGranted) return null;

    final XFile? image = await ImagePicker().pickImage(
      source: ImageSource.camera,
      imageQuality: 85,
      maxWidth: 1600,
    );
    if (image == null) return null;
    return PhotoChoisie(await image.readAsBytes(), image.name);
  }

  final result = await FilePicker.platform.pickFiles(type: FileType.image, withData: true);
  final picked = result?.files.single;
  if (picked?.bytes == null) return null;
  return PhotoChoisie(picked!.bytes!, picked.name);
}
