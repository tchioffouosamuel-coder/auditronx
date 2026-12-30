<?php

use App\Services\ReferentielPersonnel;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Le personnel pointe vers une Section et une Fonction au lieu de les porter
 * en texte libre (« Industrielle », « industrelle », « INDUSTRIELLE »…).
 *
 * « Administration » devient une section hors système (`systeme_id` nul) : elle
 * n'a pas de spécialité, mais règle les horaires et les périmètres.
 *
 * Aucun texte n'est perdu : une section non reconnue (« ss », « SOS »…) reste
 * écrite telle quelle, sans lien, jusqu'à ce qu'on la choisisse.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fonctions', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('nom')->unique();
            $table->string('nom_en')->nullable();
            $table->string('famille', 50)->default('Autre');
            $table->unsignedTinyInteger('niveau')->default(5);
            $table->boolean('administrative')->default(false);
            $table->boolean('est_chef')->default(false);
            $table->timestamps();
        });

        Schema::table('sections', function (Blueprint $table) {
            $table->unsignedBigInteger('systeme_id')->nullable()->change();
        });

        Schema::table('enseignants', function (Blueprint $table) {
            $table->foreignId('section_id')->nullable()->after('section')->constrained('sections')->nullOnDelete();
            $table->foreignId('fonction_id')->nullable()->after('fonction')->constrained('fonctions')->nullOnDelete();
        });

        DB::table('sections')->insert([
            'systeme_id' => null, 'code' => 'ADMIN', 'nom' => 'Administration',
            'actif' => true, 'ordre' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->relierSections();
        $this->relierFonctions();
    }

    private function relierSections(): void
    {
        $textes = DB::table('enseignants')->whereNotNull('section')->pluck('section')->unique();
        $familles = $textes->map(fn ($t) => ReferentielPersonnel::familleSection($t))->filter()->unique();
        $technique = $familles->intersect(['industrielle', 'commerciale'])->isNotEmpty();

        // Sections employées par le personnel mais absentes de la structure.
        $this->creerAuBesoin($familles, 'generale', $technique ? 'ESTP-FRANC' : 'ESG-FRANC', 'ENS-GEN', 'Section des Enseignements Généraux');
        $this->creerAuBesoin($familles, 'francophone', 'ESG-FRANC', 'FRANCOPHONE', 'Section Francophone');
        $this->creerAuBesoin($familles, 'anglophone', 'ESG-ANGL', 'ANGLOPHONE', 'Section Anglophone');

        foreach (DB::table('enseignants')->whereNotNull('section')->get(['id', 'section'])->groupBy('section') as $texte => $fiches) {
            if ($section = ReferentielPersonnel::section((string) $texte)) {
                DB::table('enseignants')->whereIn('id', $fiches->pluck('id'))
                    ->update(['section_id' => $section->id, 'section' => $section->nom]);
            }
        }
    }

    private function creerAuBesoin($familles, string $famille, string $codeSysteme, string $code, string $nom): void
    {
        if (! $familles->contains($famille) || ReferentielPersonnel::section($nom)) {
            return;
        }
        $systeme = DB::table('systemes')->where('code', $codeSysteme)->value('id');
        if ($systeme) {
            DB::table('sections')->insert([
                'systeme_id' => $systeme, 'code' => $code, 'nom' => $nom, 'actif' => true,
                'ordre' => (int) DB::table('sections')->where('systeme_id', $systeme)->max('ordre') + 1,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    private function relierFonctions(): void
    {
        foreach (array_keys(ReferentielPersonnel::FONCTIONS_USUELLES) as $nom) {
            ReferentielPersonnel::fonction($nom);
        }

        foreach (DB::table('enseignants')->whereNotNull('fonction')->get(['id', 'fonction'])->groupBy('fonction') as $texte => $fiches) {
            if ($fonction = ReferentielPersonnel::fonction((string) $texte)) {
                DB::table('enseignants')->whereIn('id', $fiches->pluck('id'))
                    ->update(['fonction_id' => $fonction->id, 'fonction' => $fonction->nom]);
            }
        }

        // Titre du chef d'établissement : celui réellement porté, à défaut Proviseur.
        $fonctions = DB::table('fonctions')->get(['id', 'nom']);
        $portees = DB::table('enseignants')->whereNull('deleted_at')->pluck('fonction_id')->filter()->unique();
        $chef = collect(['proviseur', 'principal', 'directeur', 'chef d etablissement'])
            ->map(fn ($titre) => $fonctions->first(fn ($f) => ReferentielPersonnel::normaliser($f->nom) === $titre && $portees->contains($f->id)))
            ->filter()->first() ?? $fonctions->firstWhere('nom', 'Proviseur');
        DB::table('fonctions')->where('id', $chef->id)->update(['est_chef' => true]);
    }

    public function down(): void
    {
        Schema::table('enseignants', function (Blueprint $table) {
            $table->dropConstrainedForeignId('section_id');
            $table->dropConstrainedForeignId('fonction_id');
        });
        Schema::dropIfExists('fonctions');
        DB::table('sections')->whereNull('systeme_id')->delete();
        Schema::table('sections', function (Blueprint $table) {
            $table->unsignedBigInteger('systeme_id')->nullable(false)->change();
        });
    }
};
