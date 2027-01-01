<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\LitPeriodeConseil;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Traits\AccessiblesClasses;
use App\Models\Bulletin;
use App\Models\Classe;
use App\Services\CalculBulletin;
use App\Services\ImpressionBulletin;
use App\Services\PerimetreEncadrement;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use ZipArchive;

/**
 * Impression des bulletins et du PV de conseil (§bulletins APC, lot 6).
 *
 * Tout s'imprime depuis l'instantané du lot 5 — voir ImpressionBulletin. Un
 * brouillon s'imprime aussi, sans filigrane : le conseil relit sur papier
 * avant de valider, et le document est d'emblée remettable.
 */
class BulletinPdfController extends Controller
{
    use AccessiblesClasses, LitPeriodeConseil;

    /** GET /api/bulletins/{bulletin}/pdf — un élève. */
    public function bulletin(Request $request, Bulletin $bulletin)
    {
        $this->assertPeutAccederClasse($request->user(), (int) $bulletin->classe_id);

        $bulletin->loadMissing('inscription.eleve');
        $eleve = $bulletin->inscription?->eleve;
        $repere = $eleve?->matricule_national ?: ($eleve?->nom_complet ?? (string) $bulletin->inscription_id);

        return ImpressionBulletin::pdfBulletins(collect([$bulletin]))
            ->download(ImpressionBulletin::nomFichier('bulletin', $repere, $bulletin->periode, $bulletin->annee_scolaire));
    }

    /** GET /api/bulletins/{bulletin}/donnees — données d'impression pour le navigateur. */
    public function bulletinDonnees(Request $request, Bulletin $bulletin)
    {
        $this->assertPeutAccederClasse($request->user(), (int) $bulletin->classe_id);

        $bulletin->loadMissing('classe');
        $classe = $bulletin->classe;
        abort_unless($classe !== null, 404);

        $trimestreCourant = $bulletin->type === Bulletin::TYPE_ANNUEL ? 3 : (int) $bulletin->trimestre - 1;
        $historique = [];
        for ($trimestre = 1; $trimestre <= $trimestreCourant; $trimestre++) {
            $precedent = $this->courants($classe, $bulletin->annee_scolaire, (string) $trimestre)
                ->where('inscription_id', $bulletin->inscription_id);
            if ($precedent->isNotEmpty()) {
                $historique[(string) $trimestre] = ImpressionBulletin::pages($precedent);
            }
        }

        return response()->json([
            'pages' => ImpressionBulletin::pages(collect([$bulletin])),
            'historique' => $historique,
        ]);
    }

    /** GET /api/bulletins/classe/{classe}/pdf?periode=&annee= — toute la classe, une page par élève. */
    public function classe(Request $request, Classe $classe)
    {
        $this->assertPeutAccederClasse($request->user(), $classe->id);

        [$annee, $periode] = $this->periodeEtAnnee($request);
        $bulletins = $this->courants($classe, $annee, $periode);

        if ($bulletins->isEmpty()) {
            return $this->rien($classe);
        }

        return ImpressionBulletin::pdfBulletins($bulletins)
            ->download(ImpressionBulletin::nomFichier('bulletins', $classe->code, $periode, $annee));
    }

    /** GET /api/bulletins/classe/{classe}/donnees?periode=&annee= — données d'impression pour le navigateur. */
    public function classeDonnees(Request $request, Classe $classe)
    {
        $this->assertPeutAccederClasse($request->user(), $classe->id);

        [$annee, $periode] = $this->periodeEtAnnee($request);
        $bulletins = $this->courants($classe, $annee, $periode);

        if ($bulletins->isEmpty()) {
            return $this->rien($classe);
        }

        $trimestreCourant = $periode === Bulletin::PERIODE_ANNUELLE ? 3 : (int) $periode - 1;
        $historique = [];

        for ($trimestre = 1; $trimestre <= $trimestreCourant; $trimestre++) {
            $precedents = $this->courants($classe, $annee, (string) $trimestre);
            if ($precedents->isNotEmpty()) {
                $historique[(string) $trimestre] = ImpressionBulletin::pages($precedents);
            }
        }

        return response()->json([
            'pages' => ImpressionBulletin::pages($bulletins),
            'historique' => $historique,
        ]);
    }

    /** GET /api/bulletins/classe/{classe}/pv?periode=&annee= — procès-verbal du conseil. */
    public function pv(Request $request, Classe $classe)
    {
        $this->assertPeutAccederClasse($request->user(), $classe->id);

        [$annee, $periode] = $this->periodeEtAnnee($request);
        // Recalcul à chaque demande de PV : on part toujours de notes à jour,
        // sans quoi le PV reflèterait un calcul figé plus ancien. Sauté quand
        // les bulletins sont validés (signés) ou la maquette vide.
        $this->recalculerSiPossible($classe, $annee, $periode);
        $bulletins = $this->courants($classe, $annee, $periode);

        if ($bulletins->isEmpty()) {
            return $this->rien($classe);
        }

        return ImpressionBulletin::pdfPv($classe, $annee, $periode, $bulletins)
            ->download(ImpressionBulletin::nomFichier('pv-conseil', $classe->code, $periode, $annee));
    }

    /**
     * GET /api/bulletins/classe/{classe}/pv-word — le même PV, en Word éditable.
     *
     * Le PV HTML est renvoyé avec l'en-tête Word : Word l'ouvre nativement et on
     * peut le modifier avant signature (pas de dépendance .docx à installer).
     */
    public function pvWord(Request $request, Classe $classe)
    {
        $this->assertPeutAccederClasse($request->user(), $classe->id);

        [$annee, $periode] = $this->periodeEtAnnee($request);
        $this->recalculerSiPossible($classe, $annee, $periode);
        $bulletins = $this->courants($classe, $annee, $periode);

        if ($bulletins->isEmpty()) {
            return $this->rien($classe);
        }

        $html = view('pdf.pv-conseil', [
            ...ImpressionBulletin::pv($classe, $annee, $periode, $bulletins),
            'word' => true,
        ])->render();

        $nom = Str::replaceLast('.pdf', '.doc', ImpressionBulletin::nomFichier('pv-conseil', $classe->code, $periode, $annee));

        return response($html, 200, [
            'Content-Type' => 'application/msword; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$nom.'"',
        ]);
    }

    /**
     * Recalcule les bulletins de la classe avant une impression, pour partir de
     * valeurs à jour. Sans effet (silencieux) quand le recalcul est refusé :
     * période validée — on conserve la version signée — ou maquette/inscriptions
     * vides.
     */
    private function recalculerSiPossible(Classe $classe, string $annee, string $periode): void
    {
        try {
            CalculBulletin::generer($classe, $annee, $periode);
        } catch (ValidationException) {
            // Période validée (version signée conservée) ou maquette vide : normal.
        } catch (\Throwable $e) {
            // Un aléa de recalcul ne doit pas bloquer l'impression : on garde
            // les bulletins existants et on trace.
            \Illuminate\Support\Facades\Log::warning('PV : recalcul ignoré', [
                'classe' => $classe->code, 'periode' => $periode, 'erreur' => $e->getMessage(),
            ]);
        }
    }

    /** GET /api/bulletins/classe/{classe}/tableau-honneur?periode=&annee= — le tableau d'honneur. */
    public function tableauHonneur(Request $request, Classe $classe)
    {
        $this->assertPeutAccederClasse($request->user(), $classe->id);

        [$annee, $periode] = $this->periodeEtAnnee($request);
        $bulletins = $this->courants($classe, $annee, $periode);

        if ($bulletins->isEmpty()) {
            return $this->rien($classe);
        }

        return ImpressionBulletin::pdfTableauHonneur($classe, $annee, $periode, $bulletins)
            ->download(ImpressionBulletin::nomFichier('tableau-honneur', $classe->code, $periode, $annee));
    }

    /** GET /api/bulletins/classe/{classe}/certificats?periode=&annee= — un diplôme par élève distingué. */
    public function certificats(Request $request, Classe $classe)
    {
        $this->assertPeutAccederClasse($request->user(), $classe->id);

        [$annee, $periode] = $this->periodeEtAnnee($request);
        $bulletins = $this->courants($classe, $annee, $periode);

        if ($bulletins->isEmpty()) {
            return $this->rien($classe);
        }

        return ImpressionBulletin::pdfCertificats($classe, $annee, $periode, $bulletins)
            ->download(ImpressionBulletin::nomFichier('certificats-honneur', $classe->code, $periode, $annee));
    }

    /** GET /api/bulletins/tableaux-honneur?periode=&annee= — toutes les classes, une par page. */
    public function tableauxHonneur(Request $request)
    {
        [$annee, $periode] = $this->periodeEtAnnee($request);
        $bulletins = $this->tousCourants($annee, $periode, PerimetreEncadrement::classeIds($request->user()));

        if ($bulletins->isEmpty()) {
            return response()->json(['message' => 'Aucun bulletin calculé pour cette période.'], 404);
        }

        return ImpressionBulletin::pdfTableauxHonneur($annee, $periode, $bulletins)
            ->download('tableaux-honneur-'.$this->suffixe($periode).'-'.str_replace('/', '-', $annee).'.pdf');
    }

    /** GET /api/bulletins/palmares?periode=&annee= — palmarès de l'établissement. */
    public function palmares(Request $request)
    {
        [$annee, $periode] = $this->periodeEtAnnee($request);
        $bulletins = $this->tousCourants($annee, $periode, PerimetreEncadrement::classeIds($request->user()));

        if ($bulletins->isEmpty()) {
            return response()->json(['message' => 'Aucun bulletin calculé pour cette période.'], 404);
        }

        return ImpressionBulletin::pdfPalmares($annee, $periode, $bulletins)
            ->download('palmares-'.$this->suffixe($periode).'-'.str_replace('/', '-', $annee).'.pdf');
    }

    /**
     * GET /api/bulletins/export-zip?periode=&annee=
     *
     * Un dossier par classe ayant des bulletins **validés**, avec les
     * bulletins et le PV. Les brouillons n'y entrent pas : une archive de
     * fin de trimestre part aux familles et aux archives, pas en relecture.
     *
     * Rendu synchrone : une quarantaine de classes demande quelques minutes.
     * Au-delà, il faudra une file d'attente (voir BULLETINS-APC.md).
     */
    public function zip(Request $request)
    {
        [$annee, $periode] = $this->periodeEtAnnee($request);

        // Périmètre d'accréditation : l'archive ne contient que les classes du
        // périmètre. `null` = accès total (toutes).
        $classeIds = PerimetreEncadrement::classeIds($request->user());

        $parClasse = Bulletin::query()
            ->where('annee_scolaire', $annee)
            ->where('periode', $periode)
            ->when($classeIds !== null, fn ($q) => $q->whereIn('classe_id', $classeIds))
            ->courants()
            ->where('statut', '!=', Bulletin::STATUT_BROUILLON)
            ->with(['lignes', 'inscription.eleve', 'classe.specialiteApc'])
            ->get()
            ->groupBy('classe_id');

        if ($parClasse->isEmpty()) {
            return response()->json(['message' => 'Aucun bulletin validé pour cette période.'], 404);
        }

        @set_time_limit(0);

        $chemin = tempnam(sys_get_temp_dir(), 'bulletins');
        $zip = new ZipArchive;
        $zip->open($chemin, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        foreach ($parClasse as $bulletins) {
            $classe = $bulletins->first()->classe;
            $code = $bulletins->first()->classe_code ?? $classe?->code ?? (string) $bulletins->first()->classe_id;
            $dossier = Str::slug($code) ?: 'classe-'.$bulletins->first()->classe_id;

            $zip->addFromString(
                $dossier.'/'.ImpressionBulletin::nomFichier('bulletins', $code, $periode, $annee),
                ImpressionBulletin::pdfBulletins($bulletins)->output(),
            );

            if ($classe !== null) {
                $zip->addFromString(
                    $dossier.'/'.ImpressionBulletin::nomFichier('pv-conseil', $code, $periode, $annee),
                    ImpressionBulletin::pdfPv($classe, $annee, $periode, $bulletins)->output(),
                );
            }
        }

        $zip->close();

        $nom = Str::slug('bulletins-'.($periode === Bulletin::PERIODE_ANNUELLE ? 'annuel' : 'T'.$periode).'-'.str_replace('/', '-', $annee)).'.zip';

        return response()->download($chemin, $nom, ['Content-Type' => 'application/zip'])->deleteFileAfterSend();
    }

    /** @return Collection<int, Bulletin> */
    private function courants(Classe $classe, string $annee, string $periode): Collection
    {
        return Bulletin::duConseil($classe->id, $annee, $periode)->courants()->get();
    }

    /**
     * Tous les bulletins courants d'une période. Restreint aux classes du
     * périmètre quand `$classeIds` est fourni ; `null` = toutes les classes.
     *
     * @param  array<int, int>|null  $classeIds
     * @return Collection<int, Bulletin>
     */
    private function tousCourants(string $annee, string $periode, ?array $classeIds = null): Collection
    {
        return Bulletin::query()
            ->where('annee_scolaire', $annee)
            ->where('periode', $periode)
            ->when($classeIds !== null, fn ($q) => $q->whereIn('classe_id', $classeIds))
            ->courants()
            ->with(['inscription.eleve', 'classe'])
            ->get();
    }

    private function suffixe(string $periode): string
    {
        return $periode === Bulletin::PERIODE_ANNUELLE ? 'annuel' : 'T'.$periode;
    }

    private function rien(Classe $classe)
    {
        return response()->json([
            'message' => "Aucun bulletin calculé pour la classe {$classe->code} à cette période : passez d'abord par le conseil de classe.",
        ], 404);
    }
}
