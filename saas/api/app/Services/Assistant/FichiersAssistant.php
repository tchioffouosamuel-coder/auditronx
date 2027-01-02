<?php

namespace App\Services\Assistant;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Smalot\PdfParser\Parser as PdfParser;
use Throwable;
use ZipArchive;

/** Extraction bornée du texte des documents joints à l'assistant. */
class FichiersAssistant
{
    public function extraire(UploadedFile $fichier, array $limites): string
    {
        $extension = strtolower($fichier->getClientOriginalExtension());

        try {
            $texte = match ($extension) {
                'pdf' => (new PdfParser)->parseFile($fichier->getRealPath())->getText(),
                'docx' => $this->docx($fichier->getRealPath()),
                'xlsx' => $this->xlsx($fichier->getRealPath(), $limites),
                default => file_get_contents($fichier->getRealPath()),
            };
        } catch (Throwable) {
            throw ValidationException::withMessages([
                'fichiers' => "Le fichier « {$fichier->getClientOriginalName()} » n’a pas pu être lu.",
            ]);
        }

        $texte = trim((string) $texte);
        if ($texte === '') {
            throw ValidationException::withMessages([
                'fichiers' => "Aucun texte n’a pu être extrait de « {$fichier->getClientOriginalName()} ». Vérifiez que le document contient du texte sélectionnable.",
            ]);
        }

        return mb_substr($texte, 0, $limites['caracteres_fichier']);
    }

    private function docx(string $chemin): string
    {
        $archive = new ZipArchive;
        if ($archive->open($chemin) !== true) return '';
        $contenu = $archive->getFromName('word/document.xml');
        $archive->close();
        if ($contenu === false) return '';

        $xml = simplexml_load_string($contenu, \SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        if ($xml === false) return '';
        $xml->registerXPathNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
        $paragraphes = [];
        foreach ($xml->xpath('//w:p') ?: [] as $paragraphe) {
            $morceaux = $paragraphe->xpath('.//w:t') ?: [];
            $ligne = implode('', array_map(static fn ($morceau) => (string) $morceau, $morceaux));
            if ($ligne !== '') $paragraphes[] = $ligne;
        }

        return implode("\n", $paragraphes);
    }

    private function xlsx(string $chemin, array $limites): string
    {
        $classeur = IOFactory::load($chemin);
        $lignes = [];
        $taille = 0;
        foreach (array_slice($classeur->getAllSheets(), 0, $limites['xlsx_feuilles']) as $feuille) {
            $nom = $feuille->getTitle();
            $lignes[] = "Feuille : {$nom}";
            $taille += strlen($nom);
            $maxLigne = min((int) $feuille->getHighestRow(), $limites['xlsx_lignes']);
            $nombreColonnes = min($limites['xlsx_colonnes'], \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($feuille->getHighestDataColumn()));
            for ($ligne = 1; $ligne <= $maxLigne && $taille < $limites['caracteres_fichier']; $ligne++) {
                $cellules = [];
                $range = $feuille->getRowIterator($ligne, $ligne)->current()->getCellIterator(
                    'A',
                    \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($nombreColonnes),
                );
                $range->setIterateOnlyExistingCells(true);
                foreach ($range as $cellule) {
                    $valeur = $cellule->getValue();
                    $cellules[] = is_scalar($valeur) ? trim((string) $valeur) : '';
                }
                if (implode('', $cellules) !== '') {
                    $texteLigne = implode(' | ', $cellules);
                    $lignes[] = $texteLigne;
                    $taille += strlen($texteLigne);
                }
            }
            if ($taille >= $limites['caracteres_fichier']) break;
        }

        return implode("\n", $lignes);
    }
}
