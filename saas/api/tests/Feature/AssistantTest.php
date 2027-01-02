<?php

namespace Tests\Feature;

use App\Models\Accreditation;
use App\Models\AssistantConsommation;
use App\Models\AssistantConversation;
use App\Models\AuditLog;
use App\Models\Classe;
use App\Models\Eleve;
use App\Models\Enseignant;
use App\Models\Inscription;
use App\Models\User;
use App\Services\AnneeScolaire;
use App\Services\Assistant\CatalogueOutils;
use App\Tenancy\TenantManager;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Assistant IA : aucun appel réel, les fournisseurs sont simulés. */
class AssistantTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<int, array<string, mixed>> requêtes reçues par le faux Anthropic */
    private array $recues = [];

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        config([
            'assistant.modele_defaut' => 'gpt-luna',
            'assistant.repli' => [],
            'assistant.fournisseurs.anthropic.cle' => null,
            'assistant.fournisseurs.openai.cle' => 'cle-openai',
            'assistant.fournisseurs.gemini.cle' => null,
            'assistant.fournisseurs.deepseek.cle' => null,
        ]);
    }

    private function connecte(?Accreditation $accreditation = null): User
    {
        $user = User::factory()->create(['accreditation_id' => $accreditation?->id]);
        $this->withToken($user->createToken('backoffice')->plainTextToken);
        app(TenantManager::class)->exigeCourant()->forceFill([
            'assistant_actif' => true,
            'assistant_user_ids' => [$user->id],
        ])->save();

        return $user;
    }

    private function inscrit(Classe $classe, string $nom): Inscription
    {
        $eleve = Eleve::create([
            'nom' => $nom, 'prenoms' => 'Aline', 'sexe' => 'F', 'matricule_national' => 'MN-'.$nom,
            'date_naissance' => '2008-03-14', 'lieu_naissance' => 'Ebolowa',
        ]);

        return Inscription::create(['eleve_id' => $eleve->id, 'classe_id' => $classe->id, 'annee_scolaire' => AnneeScolaire::courante()]);
    }

    private function texte(string $texte): array
    {
        return [
            'choices' => [['finish_reason' => 'stop', 'message' => ['role' => 'assistant', 'content' => $texte]]],
            'usage' => ['prompt_tokens' => 1000, 'completion_tokens' => 100, 'total_tokens' => 1100, 'prompt_tokens_details' => ['cached_tokens' => 400]],
        ];
    }

    private function appel(string $outil, array|string $arguments): array
    {
        return [
            'choices' => [['finish_reason' => 'tool_calls', 'message' => [
                'role' => 'assistant', 'content' => null,
                'tool_calls' => [[
                    'id' => 'appel_1', 'type' => 'function',
                    'function' => ['name' => $outil, 'arguments' => is_string($arguments) ? $arguments : json_encode($arguments)],
                    'extra_content' => ['google' => ['thought_signature' => 'sig']],
                ]],
            ]]],
            'usage' => ['prompt_tokens' => 1000, 'completion_tokens' => 50, 'total_tokens' => 1050],
        ];
    }

    /** Ce que le modèle a reçu en retour de son appel d'outil. */
    private function resultatOutil(): string
    {
        return collect(Http::recorded()->last()[0]['messages'])->last()['content'];
    }

    private function fauxOpenAI(array ...$reponses): void
    {
        $sequence = Http::sequence();
        foreach ($reponses as $r) {
            $sequence->push($r);
        }
        Http::fake(['api.openai.com/*' => $sequence]);
    }

    private function fauxAnthropic(Response ...$reponses): void
    {
        $pile = HandlerStack::create(new MockHandler($reponses));
        $pile->push(Middleware::tap(function ($requete) {
            $this->recues[] = json_decode((string) $requete->getBody(), true);
        }));
        $client = new GuzzleClient(['handler' => $pile]);
        $this->app->bind(GuzzleClient::class, fn () => $client);
    }

    private function messageAnthropic(array $contenu, string $fin): Response
    {
        return new Response(200, ['Content-Type' => 'application/json'], json_encode([
            'id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-sonnet-5-6',
            'content' => $contenu, 'stop_reason' => $fin, 'stop_sequence' => null,
            'usage' => ['input_tokens' => 100, 'output_tokens' => 50, 'cache_read_input_tokens' => 2000, 'cache_creation_input_tokens' => 300],
        ]));
    }

    /* ------------------------------ Accès ------------------------------ */

    public function test_eteint_pour_un_etablissement_non_autorise_ou_sans_cle(): void
    {
        $user = $this->connecte();
        $etablissement = app(TenantManager::class)->exigeCourant();

        $etablissement->forceFill(['assistant_actif' => false])->save();
        $this->getJson('/api/assistant')->assertOk()->assertExactJson(['actif' => false]);
        $this->postJson('/api/assistant/messages', ['message' => 'Bonjour'])->assertForbidden();

        $etablissement->forceFill([
            'assistant_actif' => true,
            'assistant_user_ids' => [$user->id],
        ])->save();
        config(['assistant.fournisseurs.openai.cle' => '']);
        $this->getJson('/api/assistant')->assertExactJson(['actif' => false]);
    }

    public function test_reserve_au_backoffice(): void
    {
        $enseignant = Enseignant::factory()->create();
        $this->withToken($enseignant->createToken('web-teacher')->plainTextToken);

        $this->getJson('/api/assistant')->assertForbidden();
        $this->postJson('/api/assistant/messages', ['message' => 'Bonjour'])->assertForbidden();
    }

    public function test_ne_propose_que_les_modeles_dont_la_cle_existe_et_ne_montre_aucune_cle(): void
    {
        $this->connecte();
        config(['assistant.modele_defaut' => 'claude-sonnet', 'assistant.fournisseurs.deepseek.cle' => 'cle-secrete']);

        $reponse = $this->getJson('/api/assistant')->assertOk()->assertJsonPath('modele_defaut', 'gpt-sol');

        $this->assertEqualsCanonicalizing(
            ['gpt-sol', 'gpt-luna', 'deepseek-flash', 'deepseek-pro'],
            array_column($reponse->json('modeles'), 'code'),
        );
        $this->assertStringNotContainsString('cle-', $reponse->getContent());
        $this->postJson('/api/assistant/messages', ['message' => 'Bonjour', 'modele' => 'claude-sonnet'])->assertUnprocessable();
    }

    public function test_transmet_le_texte_d_un_fichier_joint_au_modele(): void
    {
        $this->connecte();
        $this->fauxOpenAI($this->texte('Document lu.'));

        $this->post('/api/assistant/messages', [
            'message' => 'Résume ce fichier.',
            'fichiers' => [UploadedFile::fake()->createWithContent('notes.txt', 'Contenu confidentiel pour le test.')],
        ], ['Accept' => 'application/json'])->assertOk();

        $messages = Http::recorded()->last()[0]['messages'];
        $dernier = collect($messages)->last();
        $this->assertSame('user', $dernier['role']);
        $this->assertStringContainsString('Contenu du fichier « notes.txt » :', $dernier['content']);
        $this->assertStringContainsString('Contenu confidentiel pour le test.', $dernier['content']);
        $this->assertDatabaseMissing('assistant_messages', ['contenu' => 'Contenu confidentiel pour le test.']);
    }

    /* ------------------------------ Boucle ------------------------------ */

    public function test_repond_en_lisant_lapi_sans_transmettre_les_donnees_sensibles(): void
    {
        $this->connecte();
        $classe = Classe::create(['nom' => '2nde F4', 'code' => '2F4', 'niveau' => 'Seconde']);
        $this->inscrit($classe, 'NGONO');
        $this->fauxOpenAI($this->appel('rechercher_eleves', ['q' => 'NGONO']), $this->texte('NGONO Aline est en 2nde F4.'));

        $this->postJson('/api/assistant/messages', ['message' => 'Dans quelle classe est NGONO ?'])
            ->assertOk()
            ->assertJsonPath('message.contenu', 'NGONO Aline est en 2nde F4.')
            ->assertJsonPath('message.modele', 'gpt-luna');

        $resultat = $this->resultatOutil();
        $this->assertStringContainsString('NGONO', $resultat);
        $this->assertStringContainsString('2nde F4', $resultat);
        $this->assertStringNotContainsString('Ebolowa', $resultat);
        $this->assertStringNotContainsString('2008', $resultat);

        // Le message du modèle lui revient intact (signatures de Gemini).
        $envoyes = Http::recorded()->last()[0]['messages'];
        $this->assertSame('sig', $envoyes[2]['tool_calls'][0]['extra_content']['google']['thought_signature']);

        $mois = AssistantConsommation::duMois();
        $this->assertSame(1, $mois->demandes);
        // (1000×0,10 + 50×0,50 + 600×0,10 + 400×0,01 + 100×0,50) / 1e6
        $this->assertEqualsWithDelta(0.000239, $mois->cout_usd, 0.0000005);

        $journal = AuditLog::where('action', 'assistant.demande')->sole();
        $this->assertSame(['rechercher_eleves'], $journal->contexte['outils']);
        $this->assertStringNotContainsString('NGONO', json_encode($journal->contexte));
    }

    public function test_applique_le_perimetre_du_compte(): void
    {
        $permise = Classe::create(['nom' => 'Permise', 'code' => 'P1']);
        $interdite = Classe::create(['nom' => 'Interdite', 'code' => 'I1']);
        $this->inscrit($interdite, 'SECRET');
        $accreditation = Accreditation::create(['label' => 'Surveillant général']);
        $accreditation->classes()->attach($permise->id);
        $this->connecte($accreditation);

        $this->fauxOpenAI($this->appel('eleves_classe', ['classe_id' => $interdite->id]), $this->texte('Accès refusé.'));
        $this->postJson('/api/assistant/messages', ['message' => 'Élèves ?'])->assertOk();

        $this->assertStringContainsString('Accès refusé', $this->resultatOutil());
        $this->assertStringNotContainsString('SECRET', json_encode(Http::recorded()->last()[0]->data()));
    }

    public function test_un_argument_invalide_est_signale_au_modele_sans_planter(): void
    {
        $this->connecte();
        foreach ([['outil_invente', []], ['rechercher_eleves', '{illisible'], ['eleves_classe', ['classe_id' => '../users']], ['eleves_classe', []], ['tableau_de_bord', ['date' => 'hier']], ['lister_classes', ['role' => 'admin']]] as [$outil, $arguments]) {
            Http::swap(new \Illuminate\Http\Client\Factory);
            $this->fauxOpenAI($this->appel($outil, $arguments), $this->texte('ok'));
            \Illuminate\Support\Facades\RateLimiter::clear('assistant:'.$this->codeEtablissement.':'.User::first()->id);
            $this->postJson('/api/assistant/messages', ['message' => 'x'])->assertOk();
            $this->assertDatabaseHas('assistant_messages', ['contenu' => 'ok']);
            $this->assertTrue(\App\Models\AssistantMessage::latest('id')->first()->outils[0]['erreur'], "$outil");
        }
    }

    public function test_sarrete_si_le_modele_boucle(): void
    {
        $this->connecte();
        Http::fake(['api.openai.com/*' => Http::response($this->appel('lister_classes', []))]);

        $reponse = $this->postJson('/api/assistant/messages', ['message' => 'x'])->assertOk();

        $this->assertStringContainsString('trop d’étapes', $reponse->json('message.contenu'));
        Http::assertSentCount(config('assistant.limites.tours'));
    }

    public function test_raccourcit_un_resultat_trop_long_et_le_dit(): void
    {
        $this->connecte();
        $classe = Classe::create(['nom' => '2nde F4', 'code' => '2F4']);
        foreach (range(1, 30) as $i) {
            $this->inscrit($classe, "ELEVE$i");
        }
        config(['assistant.limites.caracteres_resultat' => 2000]);
        $this->fauxOpenAI($this->appel('eleves_classe', ['classe_id' => $classe->id]), $this->texte('ok'));
        $this->postJson('/api/assistant/messages', ['message' => 'x'])->assertOk();

        $resultat = json_decode($this->resultatOutil(), true);
        $this->assertStringContainsString('incomplet', $resultat['avertissement']);
        $this->assertNotEmpty($resultat['donnees']['eleves']);
        $this->assertLessThan(30, count($resultat['donnees']['eleves']));
        $this->assertSame(30, $resultat['donnees']['effectif']);
    }

    public function test_propose_un_document(): void
    {
        $this->connecte();
        $classe = Classe::create(['nom' => '2nde F4', 'code' => '2F4', 'systeme_notation' => 'classique']);
        $this->fauxOpenAI(
            $this->appel('preparer_document', ['type' => 'bulletins_classe', 'classe_id' => $classe->id, 'periode' => '1']),
            $this->texte('Voici les bulletins.'),
        );

        $this->postJson('/api/assistant/messages', ['message' => 'Bulletins 2F4'])->assertOk()
            ->assertJsonPath('message.documents.0.url', "/bulletins-classiques/classe/{$classe->id}/pdf?periode=1");
    }

    /* ------------------------------ Anthropic ------------------------------ */

    public function test_claude_passe_par_le_sdk_et_garde_ses_blocs_de_reflexion(): void
    {
        $this->connecte();
        config(['assistant.fournisseurs.anthropic.cle' => 'cle-anthropic']);
        $this->fauxAnthropic(
            $this->messageAnthropic([
                ['type' => 'thinking', 'thinking' => '', 'signature' => 'signature-x'],
                ['type' => 'tool_use', 'id' => 'toolu_1', 'name' => 'lister_classes', 'input' => new \stdClass],
            ], 'tool_use'),
            $this->messageAnthropic([['type' => 'text', 'text' => 'Aucune classe.']], 'end_turn'),
        );

        $this->postJson('/api/assistant/messages', ['message' => 'Mes classes ?', 'modele' => 'claude-sonnet'])
            ->assertOk()->assertJsonPath('message.contenu', 'Aucune classe.');

        [$premiere, $seconde] = $this->recues;
        $this->assertSame('claude-sonnet-5-6', $premiere['model']);
        $this->assertSame('default', $premiere['fallbacks']);
        $this->assertSame(['type' => 'ephemeral'], $premiere['system'][0]['cache_control']);
        $this->assertCount(count(app(CatalogueOutils::class)->tous()), $premiere['tools']);
        $this->assertSame('object', $premiere['tools'][0]['input_schema']['type']);

        $this->assertSame('signature-x', $seconde['messages'][1]['content'][0]['signature']);
        $this->assertSame('toolu_1', $seconde['messages'][2]['content'][0]['tool_use_id']);
        $this->assertFalse($seconde['messages'][2]['content'][0]['is_error']);
        // 2 × (100×2 + 2000×0,10 + 300×2,50 + 50×10) / 1e6
        $this->assertEqualsWithDelta(0.0033, AssistantConsommation::duMois()->cout_usd, 0.0000005);
    }

    /* ------------------------------ Pannes et quotas ------------------------------ */

    public function test_une_panne_ne_bascule_que_vers_un_repli_autorise(): void
    {
        $this->connecte();
        config(['assistant.fournisseurs.deepseek.cle' => 'cle-deepseek']);
        Http::fake([
            'api.openai.com/*' => Http::response(['error' => 'x'], 500),
            'api.deepseek.com/*' => Http::response($this->texte('Réponse de secours')),
        ]);

        // Sans repli configuré : rien ne part chez un autre fournisseur.
        $this->postJson('/api/assistant/messages', ['message' => 'x'])->assertStatus(503);
        Http::assertSentCount(1);

        config(['assistant.repli' => ['claude-haiku', 'deepseek-flash']]);
        $this->postJson('/api/assistant/messages', ['message' => 'x'])->assertOk()
            ->assertJsonPath('message.modele', 'deepseek-flash');
        $this->assertSame(['type' => 'disabled'], Http::recorded()->last()[0]['thinking']);
    }

    public function test_une_demande_restee_sans_reponse_est_ecartee_de_lhistorique(): void
    {
        $this->connecte();
        Http::fake(['api.openai.com/*' => Http::sequence()->push([], 500)->push($this->texte('A'))->push($this->texte('B'))]);

        $id = $this->postJson('/api/assistant/messages', ['message' => 'perdue'])->assertStatus(503)->json('conversation_id');
        $this->postJson('/api/assistant/messages', ['message' => 'deux', 'conversation_id' => $id])->assertOk();
        $this->postJson('/api/assistant/messages', ['message' => 'trois', 'conversation_id' => $id])->assertOk();

        $messages = array_slice(Http::recorded()->last()[0]['messages'], 1);
        $this->assertSame(['deux', 'A', 'trois'], array_column($messages, 'content'));
    }

    public function test_quotas(): void
    {
        $this->connecte();
        config(['assistant.limites.demandes_par_mois' => 1]);
        Http::fake(['api.openai.com/*' => Http::response($this->texte('ok'))]);

        $id = $this->postJson('/api/assistant/messages', ['message' => 'x'])->assertOk()->json('conversation.id');
        // Supprimer la conversation ne rend pas de quota.
        $this->deleteJson("/api/assistant/conversations/$id")->assertNoContent();
        $this->postJson('/api/assistant/messages', ['message' => 'x'])->assertStatus(429);

        config(['assistant.limites.demandes_par_mois' => 100, 'assistant.limites.cout_par_mois_usd' => 0.00001]);
        $this->postJson('/api/assistant/messages', ['message' => 'x'])->assertStatus(429);

        config(['assistant.limites.cout_par_mois_usd' => 50, 'assistant.limites.demandes_par_minute' => 3]);
        $this->postJson('/api/assistant/messages', ['message' => 'x'])->assertStatus(429);
        Http::assertSentCount(1);
    }

    public function test_une_conversation_est_privee(): void
    {
        $autre = User::factory()->create();
        $conversation = AssistantConversation::create(['user_id' => $autre->id, 'titre' => 'Privée']);
        $this->connecte();

        $this->getJson("/api/assistant/conversations/{$conversation->id}")->assertNotFound();
        $this->deleteJson("/api/assistant/conversations/{$conversation->id}")->assertNotFound();
        $this->postJson('/api/assistant/messages', ['message' => 'x', 'conversation_id' => $conversation->id])->assertNotFound();
        $this->getJson('/api/assistant')->assertJsonCount(0, 'conversations');
    }

    /* ------------------------------ Catalogue ------------------------------ */

    /** Chaque outil vise une route réelle et répond sans erreur serveur. */
    public function test_chaque_outil_lit_une_route_qui_repond(): void
    {
        $this->connecte();
        $classe = Classe::create(['nom' => '2nde F4', 'code' => '2F4', 'systeme_notation' => 'classique']);
        $this->inscrit($classe, 'NGONO');
        $enseignant = Enseignant::factory()->create();
        $valeurs = ['classe_id' => $classe->id, 'enseignant_id' => $enseignant->id, 'trimestre' => 1, 'grouper_par' => 'eleve,matiere'];
        $origine = \Illuminate\Http\Request::create('/api/assistant/messages', 'POST');
        $origine->headers->set('Authorization', $this->defaultHeaders['Authorization']);

        foreach (app(CatalogueOutils::class)->tous() as $nom => $outil) {
            if ($outil['chemin'] === null) {
                continue;
            }
            $arguments = array_intersect_key($valeurs, array_flip($outil['schema']['required']));
            $resultat = app(\App\Services\Assistant\ExecuteurOutils::class)->executer($origine, $nom, $arguments);
            $this->assertFalse($resultat['erreur'], "$nom : {$resultat['contenu']}");
        }

        $ids = [
            'matiere_statistiques' => \App\Models\Discipline::factory()->create()->id,
            'matieres_classe' => $classe->id, 'modules_classe' => $classe->id,
            'fiche_personnel' => $enseignant->id, 'cahier_de_texte' => $enseignant->id,
            'personnel_fonction' => \App\Models\Fonction::query()->value('id') ?? \App\Models\Fonction::create(['code' => 'F1', 'nom' => 'Fonction test'])->id,
        ];
        foreach (CatalogueOutils::RESSOURCES as $nom => [$chemin]) {
            $this->assertSame(str_contains($chemin, '{id}'), isset($ids[$nom]), $nom);
            $resultat = app(\App\Services\Assistant\ExecuteurOutils::class)->executer($origine, 'consulter', array_filter(['ressource' => $nom, 'id' => $ids[$nom] ?? null]));
            $this->assertFalse($resultat['erreur'], "$nom : {$resultat['contenu']}");
        }
    }

    public function test_consulter_filtre_les_listes_et_refuse_un_parametre_sans_effet(): void
    {
        $this->connecte();
        \App\Models\Discipline::factory()->create(['nom' => 'Mathématiques']);
        \App\Models\Discipline::factory()->create(['nom' => 'Histoire']);

        $this->fauxOpenAI($this->appel('consulter', ['ressource' => 'matieres', 'filtre' => 'MATHEMATIQUES']), $this->texte('ok'));
        $this->postJson('/api/assistant/messages', ['message' => 'x'])->assertOk();
        $this->assertSame(['Mathématiques'], array_column(json_decode($this->resultatOutil(), true), 'nom'));

        $origine = \Illuminate\Http\Request::create('/api/assistant/messages', 'POST');
        foreach ([['ressource' => 'matieres', 'classe_id' => 1], ['ressource' => 'matieres_classe'], ['ressource' => '/utilisateurs']] as $arguments) {
            $this->assertTrue(app(\App\Services\Assistant\ExecuteurOutils::class)->executer($origine, 'consulter', $arguments)['erreur']);
        }
    }

    /** L'image ne part pas ; son existence, si. */
    public function test_dit_si_un_eleve_a_une_photo_sans_la_transmettre(): void
    {
        $this->connecte();
        $classe = Classe::create(['nom' => '2nde F4', 'code' => '2F4']);
        $this->inscrit($classe, 'NGONO')->eleve->update(['photo_path' => 'secret/ngono.jpg']);

        $this->fauxOpenAI($this->appel('rechercher_eleves', ['q' => 'NGONO']), $this->texte('ok'));
        $this->postJson('/api/assistant/messages', ['message' => 'x'])->assertOk();

        $this->assertStringContainsString('"a_une_photo":true', $this->resultatOutil());
        $this->assertStringNotContainsString('ngono.jpg', $this->resultatOutil());
    }

    /* ------------------------------ Croisement des notes ------------------------------ */

    /** Deux classes classiques, deux enseignants homonymes, une classe APC. */
    private function notesCroisees(): array
    {
        $un = Classe::create(['nom' => 'Tle ESF', 'code' => 'TESF', 'niveau' => 'Tle', 'systeme_notation' => 'classique']);
        $deux = Classe::create(['nom' => '2nde F3', 'code' => '2F3', 'niveau' => '2nde', 'systeme_notation' => 'classique']);
        $apc = Classe::create(['nom' => '2nde APC', 'code' => 'APC1', 'niveau' => '2nde', 'systeme_notation' => 'apc']);
        [$a, $b] = [Enseignant::factory()->create(['nom' => 'ATANGANA']), Enseignant::factory()->create(['nom' => 'ATANGANA'])];
        $maths = \App\Models\Discipline::factory()->create(['nom' => 'Mathématiques']);
        $anglais = \App\Models\Discipline::factory()->create(['nom' => 'Anglais']);
        $m = fn (Classe $c, $d, ?Enseignant $e, int $coef) => \App\Models\ClasseDiscipline::create([
            'classe_id' => $c->id, 'discipline_id' => $d->id, 'enseignant_id' => $e?->id, 'coefficient' => $coef, 'ordre' => 1,
        ]);
        $note = fn (Inscription $i, $ligne, int $s, float $n) => \App\Models\NoteDiscipline::create([
            'inscription_id' => $i->id, 'classe_discipline_id' => $ligne->id, 'trimestre' => 1, 'sequence' => $s, 'note' => $n,
        ]);
        [$m1, $a1, $m2] = [$m($un, $maths, $a, 4), $m($un, $anglais, null, 1), $m($deux, $maths, $b, 4)];
        [$x, $y, $z] = [$this->inscrit($un, 'DJEMONG'), $this->inscrit($un, 'FOTSO'), $this->inscrit($deux, 'DJEMONGA')];
        $note($x, $m1, 1, 6);
        $note($x, $m1, 2, 10);   // trimestre : 8
        $note($x, $a1, 1, 18);
        $note($y, $m1, 1, 14);
        $note($y, $a1, 1, 9);
        $note($z, $m2, 1, 12);

        return compact('un', 'deux', 'apc', 'a', 'b', 'x', 'y', 'z');
    }

    public function test_reussite_par_enseignant(): void
    {
        ['a' => $a] = $this->notesCroisees();
        $this->connecte();

        // Deux homonymes restent deux groupes ; les matières sans enseignant sont dites telles.
        $r = $this->getJson('/api/stats/notes?grouper_par=enseignant&tri=taux_reussite')->assertOk()->json();
        $this->assertSame(3, $r['total_groupes']);
        $this->assertEquals([100, 50, 50], array_column($r['groupes'], 'taux_reussite'));
        $this->assertContains('Non attribué', array_column($r['groupes'], 'enseignant'));

        $this->getJson("/api/stats/notes?grouper_par=matiere&enseignant_id={$a->id}")->assertOk()
            ->assertJsonCount(1, 'groupes')
            ->assertJsonPath('groupes.0.matiere', 'Mathématiques')
            ->assertJsonPath('groupes.0.moyenne', 11)
            ->assertJsonPath('groupes.0.nombre', 2);
    }

    public function test_profil_dun_eleve_et_rang_sur_toute_la_classe(): void
    {
        $this->notesCroisees();
        $this->connecte();

        $r = $this->getJson('/api/stats/notes?grouper_par=eleve,classe,matiere&eleve=aline djemong&tri=moyenne&ordre=asc')->assertOk()->json('groupes');
        $this->assertCount(3, $r); // DJEMONG (2 matières) et DJEMONGA
        $this->assertSame('Mathématiques', $r[0]['matiere']);
        $this->assertEquals([8, 11, 4], [$r[0]['moyenne'], $r[0]['moyenne_classe'], $r[0]['coefficient']]);

        // (8×4 + 18×1) / 5 = 10 ; FOTSO (14×4 + 9) / 5 = 13.
        $this->getJson('/api/stats/notes?grouper_par=eleve,trimestre&mesure=moyennes_generales&eleve=djemong&classe_id='.Classe::where('code', 'TESF')->value('id'))
            ->assertOk()->assertJsonCount(1, 'groupes')
            ->assertJsonPath('groupes.0.moyenne', 10)
            ->assertJsonPath('groupes.0.rang', 2)
            ->assertJsonPath('groupes.0.classes', 2);

        $this->getJson('/api/stats/notes?grouper_par=eleve,sequence&matiere=math&eleve=djemong&classe_id='.Classe::where('code', 'TESF')->value('id'))
            ->assertOk()->assertJsonPath('groupes.0.moyenne', 6)->assertJsonPath('groupes.1.moyenne', 10);
    }

    public function test_croisement_ramene_lapc_sur_20_et_refuse_lincoherent(): void
    {
        ['apc' => $apc] = $this->notesCroisees();
        $module = \App\Models\Module::create([
            'specialite_id' => \App\Models\Specialite::create(['code' => 'SPX', 'nom' => 'Spécialité X'])->id,
            'niveau' => '2nde', 'code' => 'MX1', 'intitule' => 'Module X', 'bloc' => array_key_first((array) \App\Models\Module::BLOCS), 'credit' => 2, 'volume_horaire' => 20, 'ordre' => 1,
        ]);
        $ligne = \App\Models\ClasseModule::create(['classe_id' => $apc->id, 'module_id' => $module->id, 'credit' => 2, 'ordre' => 1]);
        \App\Models\NoteModule::create(['inscription_id' => $this->inscrit($apc, 'APCELEVE')->id, 'classe_module_id' => $ligne->id, 'trimestre' => 1, 'moyenne_uea' => 40, 'note_integratrice' => 30]);
        $this->connecte();

        $this->getJson('/api/stats/notes?grouper_par=systeme&systeme=apc')->assertOk()->assertJsonPath('groupes.0.moyenne', 14);
        $this->getJson('/api/stats/notes?grouper_par=systeme,sequence&systeme=apc')->assertOk()->assertJsonCount(0, 'groupes')->assertJsonCount(1, 'precisions');
        $this->getJson('/api/stats/notes?grouper_par=enseignant&mesure=moyennes_generales')->assertStatus(422);
        $this->getJson('/api/stats/notes?grouper_par=telephone')->assertStatus(422);
    }

    public function test_le_croisement_respecte_le_perimetre(): void
    {
        ['deux' => $deux] = $this->notesCroisees();
        $accreditation = Accreditation::create(['label' => 'Surveillant général']);
        $accreditation->classes()->attach($deux->id);
        $this->connecte($accreditation);

        $this->getJson('/api/stats/notes?grouper_par=classe')->assertOk()
            ->assertJsonCount(1, 'groupes')->assertJsonPath('groupes.0.classe', '2nde F3');
    }

    public function test_previent_le_modele_au_dernier_tour(): void
    {
        $this->connecte();
        config(['assistant.limites.tours' => 2]);
        $this->fauxOpenAI($this->appel('lister_classes', []), $this->texte('réponse partielle'));

        $this->postJson('/api/assistant/messages', ['message' => 'x'])->assertOk()->assertJsonPath('message.contenu', 'réponse partielle');
        $this->assertStringContainsString('réponds maintenant', $this->resultatOutil());
    }

    public function test_moyennes_par_sequence(): void
    {
        $classe = Classe::create(['nom' => 'Tle ESF', 'code' => 'TESF', 'systeme_notation' => 'classique']);
        $a = $this->inscrit($classe, 'ALPHA');
        $b = $this->inscrit($classe, 'BETA');
        $matieres = collect([3, 1])->map(fn (int $coef, int $i) => \App\Models\ClasseDiscipline::create([
            'classe_id' => $classe->id, 'discipline_id' => \App\Models\Discipline::factory()->create()->id, 'coefficient' => $coef, 'ordre' => $i + 1,
        ]));
        // [inscription, matière, séquence, note] ; BETA n'a pas de note en matière 2, séquence 1.
        foreach ([[$a, 0, 1, 10], [$a, 1, 1, 14], [$a, 0, 2, 18], [$a, 1, 2, 18], [$b, 0, 1, 12], [$b, 0, 2, 9], [$b, 1, 2, 9]] as [$i, $m, $s, $note]) {
            \App\Models\NoteDiscipline::create(['inscription_id' => $i->id, 'classe_discipline_id' => $matieres[$m]->id, 'trimestre' => 1, 'sequence' => $s, 'note' => $note]);
        }
        $url = "/api/notes-classiques/sequences?classe_id={$classe->id}&trimestre=1";

        $this->connecte();
        $this->getJson("$url&inscription_id={$a->id}")->assertOk()
            ->assertJsonCount(1, 'eleves')
            ->assertJsonPath('eleves.0.sequences.0.moyenne', 11) // (10×3 + 14×1) / 4
            ->assertJsonPath('eleves.0.sequences.0.rang', 2)
            ->assertJsonPath('eleves.0.sequences.1.rang', 1)
            ->assertJsonPath('eleves.0.matieres.1.notes.0.note', 14);
        $this->getJson("$url&inscription_id={$b->id}")->assertOk()
            ->assertJsonPath('eleves.0.sequences.0.moyenne', 12)
            ->assertJsonPath('eleves.0.sequences.0.matieres_notees', 1);
        $this->getJson($url)->assertOk()->assertJsonCount(2, 'eleves')->assertJsonMissingPath('eleves.0.matieres');
        $this->getJson("$url&inscription_id=99999")->assertNotFound();

        $apc = Classe::create(['nom' => '2nde APC', 'code' => 'APC1', 'systeme_notation' => 'apc']);
        $this->getJson("/api/notes-classiques/sequences?classe_id={$apc->id}&trimestre=1")->assertStatus(422);
    }

    public function test_les_moyennes_par_sequence_respectent_le_perimetre(): void
    {
        $classe = Classe::create(['nom' => 'Interdite', 'code' => 'I1', 'systeme_notation' => 'classique']);
        $permise = Classe::create(['nom' => 'Permise', 'code' => 'P1']);
        $accreditation = Accreditation::create(['label' => 'Surveillant général']);
        $accreditation->classes()->attach($permise->id);
        $this->connecte($accreditation);

        $this->getJson("/api/notes-classiques/sequences?classe_id={$classe->id}&trimestre=1")->assertForbidden();
    }

    /* ------------------------------ Périmètre des fiches élèves ------------------------------ */

    public function test_un_enseignant_ne_lit_que_les_eleves_de_ses_classes(): void
    {
        $sienne = Classe::create(['nom' => 'Sienne', 'code' => 'S1']);
        $autre = Classe::create(['nom' => 'Autre', 'code' => 'A1']);
        $visible = $this->inscrit($sienne, 'VISIBLE');
        $cache = $this->inscrit($autre, 'CACHE');
        $enseignant = Enseignant::factory()->create();
        $discipline = \App\Models\Discipline::factory()->create();
        \App\Models\ClasseDiscipline::create(['classe_id' => $sienne->id, 'discipline_id' => $discipline->id, 'enseignant_id' => $enseignant->id, 'coefficient' => 2, 'ordre' => 1]);
        $this->withToken($enseignant->createToken('web-teacher')->plainTextToken);

        $this->getJson('/api/eleves')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.nom', 'VISIBLE');
        $this->getJson('/api/inscriptions')->assertOk()->assertJsonPath('total', 1);
        $this->getJson("/api/eleves/{$visible->eleve_id}")->assertOk();
        $this->getJson("/api/eleves/{$cache->eleve_id}")->assertForbidden();
        $this->getJson("/api/inscriptions/{$cache->id}")->assertForbidden();
        $this->getJson("/api/classes/{$sienne->id}/eleves")->assertOk();
        $this->getJson("/api/classes/{$autre->id}/eleves")->assertForbidden();
    }

    public function test_une_accreditation_limitee_ne_lit_pas_les_inscriptions_des_autres_classes(): void
    {
        $permise = Classe::create(['nom' => 'Permise', 'code' => 'P1']);
        $interdite = Classe::create(['nom' => 'Interdite', 'code' => 'I1']);
        $this->inscrit($permise, 'VISIBLE');
        $cache = $this->inscrit($interdite, 'CACHE');
        $accreditation = Accreditation::create(['label' => 'Surveillant général']);
        $accreditation->classes()->attach($permise->id);
        $this->connecte($accreditation);

        $this->getJson('/api/inscriptions')->assertOk()->assertJsonPath('total', 1);
        $this->getJson("/api/inscriptions/{$cache->id}")->assertForbidden();
        $this->getJson("/api/eleves/{$cache->eleve_id}")->assertForbidden();
    }
}
