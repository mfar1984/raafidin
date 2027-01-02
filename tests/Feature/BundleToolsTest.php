<?php

namespace Tests\Feature;

use App\Assistant\Assistant;
use App\Assistant\BundleTools;
use App\Assistant\Reply;
use App\Assistant\SystemPrompt;
use App\Assistant\Tools;
use App\Models\Chat;
use App\Models\LegalCase;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The assistant building a case's bundles of documents from a chat: what it may change,
 * what the person sees, and undoing it.
 */
class BundleToolsTest extends TestCase
{
    use RefreshDatabase;

    /** What the stand-in assistant was given, and what its tool calls answered. */
    private array $seen = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    /** A case the firm defends, with three documents in its folder. */
    private function newCase(User $user, array $more = []): LegalCase
    {
        $flow = ['tpl' => 'Sample workflow', 'role' => 'Defendan', 'side' => 'respondent', 'started' => '2026-12-01T02:00:00.000Z', 'judgment' => null, 'added' => [], 'steps' => []];
        $id = $this->actingAs($user)->postJson('/cases', $more + ['name' => 'Sample claim', 'client' => 'Sample Client Sdn Bhd', 'authority' => 'Sample Sessions Court', 'number' => 'SC-1/2026', 'flow' => json_encode($flow)])
            ->assertCreated()->json('id');

        foreach (['Writ.txt' => 'The writ.', 'Statement_of-claim.txt' => 'The claim.', 'Letter 3 Jan.txt' => 'A letter.'] as $file => $content) {
            $this->post('/cases/'.$id.'/files', ['file' => UploadedFile::fake()->createWithContent($file, $content)], ['Accept' => 'application/json'])->assertCreated();
        }

        return LegalCase::findOrFail($id);
    }

    private function tools(LegalCase $case, User $user): BundleTools
    {
        return new BundleTools([$case->id => $case], $user);
    }

    /** An assistant that makes the given tool calls, then answers. */
    private function assistant(array $calls): void
    {
        $this->app->instance(Assistant::class, new class($calls, $this->seen) implements Assistant
        {
            public function __construct(private array $calls, private array &$seen) {}

            public function answer(string $system, array $messages, callable $onText, ?callable $onProgress = null, ?Tools $tools = null): Reply
            {
                $this->seen = ['messages' => $messages, 'tools' => array_column($tools?->definitions() ?? [], 'name'), 'results' => []];

                foreach ($tools ? $this->calls : [] as [$name, $input]) {
                    $this->seen['results'][] = $tools->run($name, $input);
                }
                $tools?->settled();
                $onText('Done.');

                return new Reply('Done.', 'end_turn', 'claude-opus-5-6', 100, 20);
            }
        });
    }

    /** @return list<array{event: string, data: array}> */
    private function events(string $body): array
    {
        $events = [];

        foreach (array_filter(explode("\n\n", $body)) as $block) {
            preg_match('/^event: (.+)\ndata: (.+)$/s', $block, $m);
            $events[] = ['event' => $m[1], 'data' => json_decode($m[2], true)];
        }

        return $events;
    }

    public function test_a_bundle_is_built_from_the_case_folder_as_the_case_screen_would(): void
    {
        $user = User::factory()->create();
        $case = $this->newCase($user);
        $tools = $this->tools($case, $user);
        $files = $case->files()->pluck('id', 'name');

        $result = $tools->run('save_case_bundle', ['case_id' => $case->id, 'kind' => 'pliding', 'documents' => [
            ['file' => 'Writ.txt', 'description' => 'Writ Saman bertarikh 2.1.2026', 'date' => '2026-01-02', 'pages' => 4],
            ['file' => 'statement_of-claim.txt'],
        ]]);

        $this->assertFalse($result['error']);
        $this->assertStringContainsString('Added the bundle “Ikatan Pliding (Jilid 1)” with 2 documents. Its bundle id is 1.', $result['text']);

        $bundle = $case->fresh()->bundles[0];
        // The cover starts from the register, with the client on the side the firm acts for.
        $this->assertSame(['id' => 1, 'type' => 'pliding', 'vol' => 'Jilid 1', 'court' => 'Sample Sessions Court', 'number' => 'SC-1/2026', 'p1' => '', 'p2' => 'Sample Client Sdn Bhd', 'start' => 1, 'generated' => null],
            array_diff_key($bundle, ['rows' => 1]));
        $this->assertSame(['id' => 1, 'fileId' => $files['Writ.txt'], 'file' => 'Writ.txt', 'desc' => 'Writ Saman bertarikh 2.1.2026', 'date' => '2026-01-02', 'part' => '', 'pages' => 4, 'checked' => false], $bundle['rows'][0]);
        // What was not sent is filled as the screen fills it: a description from the file name, the day it was uploaded, one page.
        $this->assertSame(['id' => 2, 'fileId' => $files['Statement_of-claim.txt'], 'file' => 'Statement_of-claim.txt', 'desc' => 'Statement of claim', 'part' => '', 'pages' => 1, 'checked' => false],
            array_diff_key($bundle['rows'][1], ['date' => 1]));
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', $bundle['rows'][1]['date']);
        $this->assertDatabaseHas('activity_logs', ['type' => 'Case', 'action' => 'The assistant changed a bundle', 'detail' => 'Sample claim: Added the bundle “Ikatan Pliding (Jilid 1)” with 2 documents']);

        $read = $tools->run('read_case_bundles', ['case_id' => $case->id])['text'];
        $this->assertStringContainsString('[bundle 1] Ikatan Pliding (Jilid 1). Kind: pliding. Court on the cover: Sample Sessions Court. Case number: SC-1/2026. First party: not set. Second party: Sample Client Sdn Bhd. First page number: 1.', $read);
        $this->assertStringContainsString('1. Writ.txt | Writ Saman bertarikh 2.1.2026 | date: 2026-01-02 | pages 1 to 4 (4)', $read);
        $this->assertStringContainsString('2. Statement_of-claim.txt | Statement of claim', $read);
        $this->assertStringContainsString('| pages 5 (1)', $read);
    }

    public function test_changing_a_bundle_keeps_a_lawyers_tick_only_on_rows_that_did_not_change(): void
    {
        $user = User::factory()->create();
        $case = $this->newCase($user);
        $tools = $this->tools($case, $user);
        $tools->run('save_case_bundle', ['case_id' => $case->id, 'documents' => [['file' => 'Writ.txt', 'date' => '2026-01-02'], ['file' => 'Letter 3 Jan.txt', 'date' => '2026-01-03']]]);

        // A lawyer ticks both rows and marks the bundle as final on the Case screen.
        $bundles = $case->fresh()->bundles;
        $bundles[0]['rows'][0]['checked'] = $bundles[0]['rows'][1]['checked'] = true;
        $bundles[0]['generated'] = '2026-12-31T02:00:00.000Z';
        $case->update(['bundles' => $bundles]);

        $result = $tools->run('save_case_bundle', ['case_id' => $case->id, 'bundle_id' => 1, 'first_party' => 'Sample Plaintiff Bhd', 'documents' => [
            ['file' => 'Letter 3 Jan.txt', 'part' => 'B'],
            ['file' => 'Statement_of-claim.txt', 'date' => ''],
            ['file' => 'Writ.txt', 'part' => 'A', 'date' => '2026-01-02'],
        ]]);
        $this->assertStringContainsString('Changed the bundle “Ikatan Dokumen Bersama (Jilid 1)”: cover details and documents (3)', $result['text']);

        $bundle = $case->fresh()->bundles[0];
        // The common bundle stays in part order: A, B, then rows with no part.
        $this->assertSame(['Writ.txt', 'Letter 3 Jan.txt', 'Statement_of-claim.txt'], array_column($bundle['rows'], 'file'));
        $this->assertSame(['A', 'B', ''], array_column($bundle['rows'], 'part'));
        // Rows keep their ids; a new row gets a new one. Every row that changed waits to be checked again.
        $this->assertSame([1, 2, 3], array_column($bundle['rows'], 'id'));
        $this->assertSame([false, false, false], array_column($bundle['rows'], 'checked'));
        $this->assertSame('', $bundle['rows'][2]['date']);
        $this->assertSame('Sample Plaintiff Bhd', $bundle['p1']);
        $this->assertNull($bundle['generated']);

        // A row sent again unchanged keeps its tick.
        $bundles = $case->fresh()->bundles;
        $bundles[0]['rows'][0]['checked'] = true;
        $case->update(['bundles' => $bundles]);
        $tools->run('save_case_bundle', ['case_id' => $case->id, 'bundle_id' => 1, 'documents' => [['file' => 'Writ.txt'], ['file' => 'Letter 3 Jan.txt', 'part' => 'C']]]);
        $this->assertSame([true, false], array_column($case->fresh()->bundles[0]['rows'], 'checked'));

        // Only the cover.
        $tools->run('save_case_bundle', ['case_id' => $case->id, 'bundle_id' => 1, 'volume' => 'Jilid 2', 'first_page' => 51]);
        $bundle = $case->fresh()->bundles[0];
        $this->assertSame(['Jilid 2', 51, 2], [$bundle['vol'], $bundle['start'], count($bundle['rows'])]);

        $this->assertStringContainsString('Deleted the bundle “Ikatan Dokumen Bersama (Jilid 2)”', $tools->run('delete_case_bundle', ['case_id' => $case->id, 'bundle_id' => 1])['text']);
        $this->assertSame([], $case->fresh()->bundles);
        $this->assertCount(3, $case->fresh()->files);
    }

    public function test_a_bundle_that_is_wrong_is_refused_whole(): void
    {
        $user = User::factory()->create();
        $case = $this->newCase($user);
        $tools = $this->tools($case, $user);
        $tools->run('save_case_bundle', ['case_id' => $case->id, 'kind' => 'own', 'documents' => [['file' => 'Writ.txt']]]);
        $before = $case->fresh()->bundles;

        foreach ([
            ['save_case_bundle', ['kind' => 'trial'], 'kind must be one of'],
            ['save_case_bundle', ['kind' => 'own'], 'already has "Ikatan Dokumen (Jilid 1)"'],
            ['save_case_bundle', ['kind' => 'idb', 'documents' => [['file' => 'Missing.pdf']]], 'Document 1 of documents: The case folder has no file named "Missing.pdf"'],
            ['save_case_bundle', ['kind' => 'idb', 'documents' => [['file' => 'Writ.txt'], ['file' => 'writ.txt']]], 'is in the list twice'],
            ['save_case_bundle', ['kind' => 'idb', 'documents' => [['file' => 'Writ.txt', 'date' => '3 Jan 2026']]], 'date must be a real date'],
            ['save_case_bundle', ['kind' => 'idb', 'documents' => [['file' => 'Writ.txt', 'part' => 'D']]], 'part must be A, B or C'],
            ['save_case_bundle', ['kind' => 'idb', 'documents' => [['file' => 'Writ.txt', 'pages' => 0]]], 'pages must be a whole number'],
            ['save_case_bundle', ['kind' => 'idb', 'documents' => [['file' => 'Writ.txt', 'checked' => true]]], 'does not take "checked"'],
            ['save_case_bundle', ['bundle_id' => 1, 'generated' => '2026-12-31'], 'does not take "generated"'],
            ['save_case_bundle', ['bundle_id' => 9, 'volume' => 'Jilid 2'], 'no bundle with the id 9'],
            ['save_case_bundle', ['bundle_id' => 1, 'volume' => 'Jilid 1'], 'Nothing was changed'],
            ['delete_case_bundle', ['bundle_id' => 9], 'no bundle with the id 9'],
        ] as [$tool, $input, $why]) {
            $result = $tools->run($tool, ['case_id' => $case->id] + $input);
            $this->assertTrue($result['error'], $why);
            $this->assertStringContainsString($why, $result['text']);
        }

        $this->assertSame($before, $case->fresh()->bundles);
        $this->assertCount(1, $tools->changes()[0]['lines']);
    }

    public function test_only_the_cases_of_the_chat_can_be_changed(): void
    {
        $user = User::factory()->create();
        $case = $this->newCase($user);
        $other = $this->newCase($user, ['name' => 'Another sample case']);

        $result = $this->tools($case, $user)->run('save_case_bundle', ['case_id' => $other->id, 'documents' => [['file' => 'Writ.txt']]]);

        $this->assertTrue($result['error']);
        $this->assertSame([], $other->fresh()->bundles ?? []);
    }

    public function test_an_answer_shows_what_it_changed_and_it_can_be_undone(): void
    {
        $user = User::factory()->create();
        $case = $this->newCase($user);
        $this->assistant([
            ['save_case_bundle', ['case_id' => $case->id, 'kind' => 'pliding', 'documents' => [['file' => 'Writ.txt'], ['file' => 'Statement_of-claim.txt']]]],
            ['save_case_bundle', ['case_id' => $case->id, 'bundle_id' => 1, 'court' => 'DALAM MAHKAMAH SESYEN DI SAMPLE']],
        ]);

        $events = $this->events($this->postJson('/chats/ask', ['text' => 'Prepare the bundle of pleadings.', 'case_ids' => [$case->id]])->assertOk()->streamedContent());

        foreach (['read_case_bundles', 'save_case_bundle', 'delete_case_bundle'] as $tool) {
            $this->assertContains($tool, $this->seen['tools']);
        }
        $sent = array_values(array_filter($events, fn ($e) => $e['event'] === 'bundles'));
        $this->assertSame(['case' => $case->id, 'line' => 'Added the bundle “Ikatan Pliding (Jilid 1)” with 2 documents'], $sent[0]['data']);
        // Once the changes are complete the screen is sent the case as it now stands.
        $this->assertCount(2, end($sent)['data']['cases'][0]['bundles'][0]['rows']);

        $this->assertSame([['case' => $case->id, 'kind' => 'bundles', 'name' => 'Sample claim', 'lines' => [
            'Added the bundle “Ikatan Pliding (Jilid 1)” with 2 documents', 'Changed the bundle “Ikatan Pliding (Jilid 1)”: cover details',
        ], 'undone' => false]], end($events)['data']['changes']);

        $chat = Chat::firstOrFail();
        $undo = '/chats/'.$chat->id.'/turns/'.$chat->messages()->where('role', 'user')->firstOrFail()->id.'/undo';

        $undone = $this->postJson($undo, ['case' => $case->id, 'kind' => 'bundles'])->assertOk();
        $this->assertSame([], $case->fresh()->bundles);
        $this->assertSame([], $undone->json('cases.0.bundles'));
        $this->assertTrue($undone->json('changes.0.undone'));
        $this->assertDatabaseHas('activity_logs', ['type' => 'Case', 'action' => 'Undid the assistant’s bundle changes', 'detail' => 'Sample claim']);

        $this->postJson($undo, ['case' => $case->id, 'kind' => 'bundles'])->assertStatus(422)->assertJsonValidationErrors('changes');
    }

    public function test_bundles_changed_since_the_answer_are_not_put_back(): void
    {
        $user = User::factory()->create();
        $case = $this->newCase($user);
        $this->assistant([['save_case_bundle', ['case_id' => $case->id, 'documents' => [['file' => 'Writ.txt']]]]]);
        $this->postJson('/chats/ask', ['text' => 'Prepare a bundle.', 'case_ids' => [$case->id]])->assertOk()->streamedContent();
        $chat = Chat::firstOrFail();

        // A lawyer ticks the row on the Case screen afterwards.
        $bundles = $case->fresh()->bundles;
        $bundles[0]['rows'][0]['checked'] = true;
        $this->putJson('/cases/'.$case->id, ['bundles' => json_encode($bundles)])->assertOk();

        $this->postJson('/chats/'.$chat->id.'/turns/'.$chat->messages()->where('role', 'user')->firstOrFail()->id.'/undo', ['case' => $case->id, 'kind' => 'bundles'])
            ->assertStatus(422)->assertJsonPath('errors.changes.0', 'The bundles of “Sample claim” have been changed since this answer, so the answer’s changes cannot be undone in one go. Change the bundles on the Case screen instead.');
        $this->assertSame($bundles, $case->fresh()->bundles);
    }

    public function test_the_assistant_is_told_of_the_bundles_and_how_to_build_one(): void
    {
        $user = User::factory()->create();
        $case = $this->newCase($user);
        $this->assertStringNotContainsString('Bundles of documents of this case', $case->brief());

        $this->tools($case, $user)->run('save_case_bundle', ['case_id' => $case->id, 'documents' => [['file' => 'Writ.txt']]]);
        $this->assertStringContainsString('Bundles of documents of this case: [bundle 1] Ikatan Dokumen Bersama (Jilid 1), 1 document.', $case->fresh()->brief());

        $prompt = SystemPrompt::text();
        $this->assertStringContainsString('# Bundles of documents', $prompt);
        $this->assertStringContainsString('You cannot tick a row as checked or mark a bundle as final.', $prompt);
    }
}
