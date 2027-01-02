<?php

namespace Tests\Feature;

use App\Assistant\Assistant;
use App\Assistant\CaseTools;
use App\Assistant\Reply;
use App\Assistant\SystemPrompt;
use App\Assistant\Tools;
use App\Models\Chat;
use App\Models\ChatFile;
use App\Models\FirmSetting;
use App\Models\LegalCase;
use App\Models\User;
use App\Support\Workflow;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The assistant registering a case from a chat: the template it starts from, the documents that go
 * into the folder, working on the new case in the same answer, and undoing the registration.
 */
class CaseToolsTest extends TestCase
{
    use RefreshDatabase;

    /** What the stand-in assistant was given, and what its tool calls answered. */
    private array $seen = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    /** Two templates: one a case can follow, and one that is switched off. */
    private function keep(): void
    {
        $step = fn (int $id, string $stage, string $name, array $more = []) => $more + ['id' => $id, 'stage' => $stage, 'name' => $name, 'guide' => '', 'months' => 0, 'days' => 0,
            'workdays' => false, 'from' => 'start', 'optional' => false, 'needFile' => false, 'attach' => '', 'docType' => '', 'outcomes' => [], 'judgment' => false, 'appeal' => false, 'form' => ''];

        FirmSetting::create(['key' => 'templates', 'value' => [
            ['id' => 7, 'active' => true, 'name' => 'Sample defence', 'desc' => 'The client is sued.', 'section' => 'Civil', 'side' => 'respondent', 'role' => 'Defendan', 'steps' => [
                $step(40, 'Respon', 'Terima writ', ['needFile' => true, 'attach' => 'Salinan writ', 'docType' => 'Court document']),
                $step(41, 'Respon', 'Failkan memorandum kehadiran', ['days' => 14, 'from' => 40]),
                $step(42, 'Pliding', 'Failkan pembelaan', ['days' => 14, 'from' => 41, 'outcomes' => [['name' => 'Dengan tuntutan balas', 'opens' => [43], 'skips' => []], ['name' => 'Tanpa tuntutan balas', 'opens' => [], 'skips' => [43]]]]),
                $step(43, 'Pliding', 'Terima jawapan kepada tuntutan balas'),
            ]],
            ['id' => 8, 'active' => false, 'name' => 'Old template', 'desc' => '', 'section' => 'Civil', 'side' => 'applicant', 'role' => 'Plaintif', 'steps' => [$step(50, 'Mula', 'Langkah lama')]],
        ]]);
    }

    /** A chat with one question, for tools that are tried without an answer being written. */
    private function tools(User $user, array $files = []): CaseTools
    {
        $chat = Chat::create(['user_id' => $user->id, 'title' => 'Sample chat']);
        $question = $chat->messages()->create(['role' => 'user', 'content' => 'Register this.']);
        $question->files()->attach(collect($files)->mapWithKeys(fn (int $id, int $i) => [$id => ['position' => $i]])->all());

        return new CaseTools($user, $chat, $question);
    }

    private function attach(string $name, string $content = 'Sample text.'): int
    {
        return $this->post('/chats/files', ['file' => UploadedFile::fake()->createWithContent($name, $content)], ['Accept' => 'application/json'])->assertCreated()->json('id');
    }

    /** An assistant that makes the given tool calls, then answers. An input can be worked out from the results so far. */
    private function assistant(array $calls): void
    {
        $this->app->instance(Assistant::class, new class($calls, $this->seen) implements Assistant
        {
            public function __construct(private array $calls, private array &$seen) {}

            public function answer(string $system, array $messages, callable $onText, ?callable $onProgress = null, ?Tools $tools = null): Reply
            {
                $this->seen = ['messages' => $messages, 'tools' => array_column($tools?->definitions() ?? [], 'name'), 'results' => []];

                foreach ($tools ? $this->calls : [] as [$name, $input]) {
                    $this->seen['results'][] = $tools->run($name, is_callable($input) ? $input($this->seen['results']) : $input);
                }
                $tools?->settled();
                $this->seen['tools_after'] = array_column($tools?->definitions() ?? [], 'name');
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

    public function test_a_workflow_starts_from_a_template_as_the_case_screen_starts_it(): void
    {
        $this->keep();
        $template = FirmSetting::where('key', 'templates')->firstOrFail()->value[0];

        $flow = Workflow::start($template, CarbonImmutable::parse('2026-06-01T04:00:00Z'));

        $this->assertSame(['tpl' => 'Sample defence', 'role' => 'Defendan', 'side' => 'respondent', 'started' => '2026-06-01T04:00:00.000Z', 'judgment' => null, 'added' => []], array_diff_key($flow, ['steps' => 1]));
        // The steps are numbered afresh, and what points at a step follows its new number.
        $this->assertSame([1, 2, 3, 4], array_column($flow['steps'], 'id'));
        $this->assertSame(['start', 1, 2, 'start'], array_column($flow['steps'], 'from'));
        $this->assertSame([['name' => 'Dengan tuntutan balas', 'opens' => [4], 'skips' => []], ['name' => 'Tanpa tuntutan balas', 'opens' => [], 'skips' => [4]]], $flow['steps'][2]['outcomes']);
        // Every step is open, and keeps what the template says about it.
        $this->assertSame(['t0' => '2026-06-01T04:00:00.000Z', 'done' => null, 'skipped' => false, 'skipBy' => 0, 'outcome' => '', 'level' => '', 'file' => ''],
            array_intersect_key($flow['steps'][0], array_flip(['t0', 'done', 'skipped', 'skipBy', 'outcome', 'level', 'file'])));
        $this->assertSame(['Terima writ', true, 'Salinan writ', 'Court document'], [$flow['steps'][0]['name'], $flow['steps'][0]['needFile'], $flow['steps'][0]['attach'], $flow['steps'][0]['docType']]);
        $this->assertSame(14, $flow['steps'][1]['days']);

        // A more exact role replaces the template's.
        $this->assertSame('Defendan Kedua', Workflow::start($template, CarbonImmutable::now(), 'Defendan Kedua')['role']);
    }

    public function test_the_register_and_the_templates_are_listed_before_a_case_is_registered(): void
    {
        $this->keep();
        $user = User::factory()->create();
        $this->actingAs($user)->postJson('/cases', ['name' => 'Sample Bank Berhad v. Ali bin Abu', 'client' => 'Ali bin Abu', 'number' => 'SC-1/2026'])->assertCreated();
        $this->postJson('/cases', ['name' => 'Another matter', 'client' => 'Sample Client Sdn Bhd'])->assertCreated();
        $tools = $this->tools($user);

        $all = $tools->run('list_cases', [])['text'];
        $this->assertStringContainsString('[case 1] Sample Bank Berhad v. Ali bin Abu. Client: Ali bin Abu. Case number: SC-1/2026. No workflow yet.', $all);
        $this->assertStringContainsString('[case 2] Another matter. Client: Sample Client Sdn Bhd.', $all);

        $found = $tools->run('list_cases', ['search' => 'ali abu'])['text'];
        $this->assertStringContainsString('[case 1]', $found);
        $this->assertStringNotContainsString('[case 2]', $found);
        $this->assertStringContainsString('No case in the register matches "Nobody"', $tools->run('list_cases', ['search' => 'Nobody'])['text']);

        // Only the templates a case can follow are offered.
        $templates = $tools->run('list_case_templates', [])['text'];
        $this->assertStringContainsString('[template 7] Sample defence. Type of matter: Civil. Side: respondent (Defendan). Active. 4 steps in the stages: Respon; Pliding. The client is sued.', $templates);
        $this->assertStringNotContainsString('Old template', $templates);
        $this->assertStringContainsString('Failkan memorandum kehadiran', $tools->run('list_case_templates', ['template_id' => 7])['text']);
        $this->assertTrue($tools->run('list_case_templates', ['template_id' => 8])['error']);
    }

    public function test_a_case_is_registered_with_its_workflow_and_the_documents_of_the_chat(): void
    {
        $this->keep();
        $user = User::factory()->create();
        $this->actingAs($user);
        $letter = $this->attach('Pembelaan.txt');
        $other = $this->attach('Another matter.txt');
        $tools = $this->tools($user, [$letter, $other]);

        $result = $tools->run('register_case', ['name' => '  Sample Bank Berhad v.  Sample Client Sdn Bhd ', 'client' => 'Sample Client Sdn Bhd', 'court' => 'Sample Sessions Court',
            'case_number' => 'SC-9/2026', 'template_id' => 7, 'started_on' => '2026-06-01', 'files' => ['pembelaan.txt']]);

        $this->assertFalse($result['error'], $result['text']);
        $case = LegalCase::firstOrFail();
        $this->assertSame([$user->id, 'Sample Bank Berhad v. Sample Client Sdn Bhd', 'Sample Client Sdn Bhd', 'Sample Sessions Court', 'SC-9/2026'], [$case->user_id, $case->name, $case->client, $case->authority, $case->number]);
        $this->assertSame(['Sample defence', 'Defendan', 'respondent', 4], [$case->flow['tpl'], $case->flow['role'], $case->flow['side'], count($case->flow['steps'])]);
        $this->assertSame('2026-06-01', CarbonImmutable::parse($case->flow['started'])->timezone('Asia/Kuala_Lumpur')->format('Y-m-d'));
        $this->assertSame([], $case->bundles);

        // Only the document that was named went into the folder.
        $this->assertSame($case->id, ChatFile::findOrFail($letter)->legal_case_id);
        $this->assertNull(ChatFile::findOrFail($other)->legal_case_id);

        // The assistant is told the case id and the steps, so it can carry on with the workflow.
        $this->assertStringStartsWith('Registered the case “Sample Bank Berhad v. Sample Client Sdn Bhd” for Sample Client Sdn Bhd. Court: Sample Sessions Court, Case number: SC-9/2026. '
            .'Workflow: Sample defence (Defendan), 4 steps, counted from 1 Jun 2026. Put in the case folder: Pembelaan.txt. Its case id is '.$case->id.'.', $result['text']);
        $this->assertStringContainsString('Case id: '.$case->id, $result['text']);
        $this->assertStringContainsString('[2] Respon > Failkan memorandum kehadiran. Open. 14 days after step 1 is done.', $result['text']);
        $this->assertStringContainsString('Files in the case folder, by name: Pembelaan.txt', $result['text']);

        $this->assertSame([['case' => $case->id, 'kind' => 'case', 'name' => $case->name, 'lines' => [
            'Registered the case “Sample Bank Berhad v. Sample Client Sdn Bhd” for Sample Client Sdn Bhd',
            'Court: Sample Sessions Court, Case number: SC-9/2026',
            'Workflow: Sample defence (Defendan), 4 steps, counted from 1 Jun 2026',
            'Put in the case folder: Pembelaan.txt',
        ], 'before' => null, 'after' => '', 'files' => [$letter], 'undone' => false]], $tools->changes());
        $this->assertDatabaseHas('activity_logs', ['action' => 'The assistant registered a case', 'user_id' => $user->id]);
    }

    public function test_a_case_can_be_registered_with_little_and_a_wrong_registration_is_refused(): void
    {
        $this->keep();
        $user = User::factory()->create();
        $other = User::factory()->create();
        $this->actingAs($other);
        $theirs = $this->attach('Theirs.txt');
        $this->actingAs($user);
        $mine = $this->attach('Mine.txt');
        $tools = $this->tools($user, [$mine, $theirs]);

        // A name is enough: the rest can be added on the Case screen.
        $plain = $tools->run('register_case', ['name' => 'Sample Client Sdn Bhd: advice on a lease']);
        $this->assertFalse($plain['error'], $plain['text']);
        $this->assertStringContainsString('No workflow yet. Its case id is 1. No workflow was started: no template_id was given.', $plain['text']);
        $this->assertNull(LegalCase::findOrFail(1)->flow);

        $refused = function (array $input, string $why) use ($tools): void {
            $result = $tools->run('register_case', $input);
            $this->assertTrue($result['error'], $result['text']);
            $this->assertStringContainsString($why, $result['text']);
        };

        $refused(['name' => ' '], 'Give the case a name.');
        $refused(['name' => 'sample client sdn bhd: ADVICE on a lease'], 'is already in the register, with the case id 1');
        $refused(['name' => 'New matter', 'template_id' => 99], 'No template with that id can be chosen');
        $refused(['name' => 'New matter', 'template_id' => 8], 'No template with that id can be chosen');
        $refused(['name' => 'New matter', 'client_role' => 'Plaintif'], 'client_role goes with a template');
        $refused(['name' => 'New matter', 'started_on' => '01/06/2026'], 'started_on must be a real date');
        $refused(['name' => 'New matter', 'started_on' => '2099-01-01'], 'cannot be a day that has not come yet');
        $refused(['name' => 'New matter', 'files' => ['Missing.txt']], 'No document named "Missing.txt" was attached in this chat');
        // Someone else's document is not this person's to file, and one already in a folder stays where it is.
        $refused(['name' => 'New matter', 'files' => ['Theirs.txt']], 'The documents that can be put in the folder: Mine.txt.');
        $refused(['name' => 'New matter', 'owner' => 3], 'Unknown field: owner');
        $this->assertSame(1, LegalCase::count());

        // One answer registers only so many cases.
        foreach (range(2, CaseTools::MAX) as $n) {
            $this->assertFalse($tools->run('register_case', ['name' => 'Matter '.$n])['error']);
        }
        $refused(['name' => 'One more'], 'One answer registers up to '.CaseTools::MAX.' cases.');
    }

    public function test_from_a_chat_the_new_case_is_worked_on_in_the_same_answer_and_kept_by_the_chat(): void
    {
        $this->keep();
        $user = User::factory()->create();
        $this->actingAs($user);
        $letter = $this->attach('Writ.txt', 'The writ.');

        $this->assistant([
            ['list_cases', ['search' => 'Sample Client']],
            ['list_case_templates', []],
            ['register_case', ['name' => 'Sample Bank Berhad v. Sample Client Sdn Bhd', 'client' => 'Sample Client Sdn Bhd', 'template_id' => 7, 'files' => ['Writ.txt']]],
            ['update_workflow_step', fn (array $results) => ['case_id' => LegalCase::firstOrFail()->id, 'step_id' => 1, 'files' => ['Writ.txt'], 'status' => 'done', 'done_on' => '2026-06-01']],
        ]);

        $events = $this->events($this->post('/chats/ask', ['text' => 'Register this new client. We act for the defendant.', 'file_ids' => [$letter]])->assertOk()->streamedContent());

        // A chat about no case offers the tools to register one, and the workflow tools only once a case is there.
        $this->assertSame(['list_cases', 'list_case_templates', 'register_case'], array_slice($this->seen['tools'], 0, 3));
        $this->assertNotContains('update_workflow_step', $this->seen['tools']);
        $this->assertContains('update_workflow_step', $this->seen['tools_after']);
        $this->assertContains('save_case_bundle', $this->seen['tools_after']);
        $this->assertSame([false, false, false, false], array_column($this->seen['results'], 'error'), json_encode(array_column($this->seen['results'], 'text')));

        $case = LegalCase::firstOrFail();
        $this->assertNotNull($case->flow['steps'][0]['done']);
        $this->assertSame($case->id, ChatFile::findOrFail($letter)->legal_case_id);

        // The screen hears of the registration as it happens, then gets the case as it stands.
        $lines = array_values(array_filter($events, fn ($e) => $e['event'] === 'cases' && isset($e['data']['line'])));
        $this->assertSame('Registered the case “Sample Bank Berhad v. Sample Client Sdn Bhd” for Sample Client Sdn Bhd', $lines[0]['data']['line']);
        $sent = collect($events)->first(fn ($e) => $e['event'] === 'cases' && isset($e['data']['cases']));
        $this->assertSame([$case->id, 'Sample Bank Berhad v. Sample Client Sdn Bhd', ['Writ.txt']], [$sent['data']['cases'][0]['id'], $sent['data']['cases'][0]['name'], array_column($sent['data']['cases'][0]['files'], 'name')]);

        // The answer lists the registration first, then what it did to the new case.
        $changes = end($events)['data']['changes'];
        $this->assertSame([['case', $case->id, false], ['workflow', $case->id, false]], array_map(fn ($c) => [$c['kind'], $c['case'], $c['undone']], $changes));
        $this->assertArrayNotHasKey('files', $changes[0]);

        // The chat is about the case from now on: the next question gets its details.
        $chat = Chat::firstOrFail();
        $this->assertSame([$case->id], $chat->caseIds());
        $this->assistant([]);
        $this->post('/chats/ask', ['text' => 'What is the next step?', 'chat_id' => $chat->id])->assertOk()->streamedContent();
        $this->assertStringContainsString('Case id: '.$case->id, end($this->seen['messages'])['context']);
        $this->assertContains('add_workflow_step', $this->seen['tools']);

        $prompt = SystemPrompt::text();
        $this->assertStringContainsString('# Registering a case', $prompt);
        $this->assertStringContainsString('list_cases, list_case_templates and register_case', $prompt);
    }

    public function test_a_registration_can_be_undone_unless_documents_were_added_since(): void
    {
        $this->keep();
        $user = User::factory()->create();
        $this->actingAs($user);
        $letter = $this->attach('Writ.txt', 'The writ.');

        $this->assistant([
            ['register_case', ['name' => 'Sample Bank Berhad v. Sample Client Sdn Bhd', 'template_id' => 7, 'files' => ['Writ.txt']]],
            ['update_workflow_step', fn () => ['case_id' => LegalCase::firstOrFail()->id, 'step_id' => 2, 'status' => 'done']],
        ]);
        $this->post('/chats/ask', ['text' => 'Register this new client.', 'file_ids' => [$letter]])->assertOk()->streamedContent();

        $case = LegalCase::firstOrFail();
        $chat = Chat::firstOrFail();
        $undo = '/chats/'.$chat->id.'/turns/'.$chat->messages()->where('role', 'user')->firstOrFail()->id.'/undo';

        // Someone adds a document to the folder: deleting the case would delete it, so the registration stays.
        $added = $this->post('/cases/'.$case->id.'/files', ['file' => UploadedFile::fake()->createWithContent('Added later.txt', 'More.')], ['Accept' => 'application/json'])->assertCreated()->json('id');
        $this->postJson($undo, ['case' => $case->id, 'kind' => 'case'])->assertStatus(422)
            ->assertJsonPath('errors.changes.0', 'Documents have been added to the folder of “Sample Bank Berhad v. Sample Client Sdn Bhd” since this answer, so the registration cannot be undone here. Delete the case on the Case screen instead.');
        $this->assertNotNull(LegalCase::find($case->id));

        $this->delete('/cases/'.$case->id.'/files/'.$added)->assertOk();

        // Undone: the case leaves the register, with what the answer did to it, and the document stays in the chat.
        $undone = $this->postJson($undo, ['case' => $case->id, 'kind' => 'case'])->assertOk();
        $this->assertSame([$case->id], $undone->json('removed'));
        $this->assertSame([['case', true], ['workflow', true]], array_map(fn ($c) => [$c['kind'], $c['undone']], $undone->json('changes')));
        $this->assertNull(LegalCase::find($case->id));
        $this->assertNull(ChatFile::findOrFail($letter)->legal_case_id);
        $this->assertDatabaseHas('activity_logs', ['action' => 'Undid the assistant’s case registration']);

        // Nothing is left to undo, and the chat carries on without the case.
        $this->postJson($undo, ['case' => $case->id, 'kind' => 'case'])->assertStatus(422)->assertJsonPath('errors.changes.0', 'These changes were already undone.');
        $this->assistant([]);
        $this->post('/chats/ask', ['text' => 'And now?', 'chat_id' => $chat->id])->assertOk()->streamedContent();
        $this->assertNotContains('add_workflow_step', $this->seen['tools']);
    }

    public function test_documents_of_a_chat_go_into_the_folder_of_a_case_that_is_already_registered(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $case = LegalCase::findOrFail($this->postJson('/cases', ['name' => 'Sample Bank Berhad v. Sample Client Sdn Bhd', 'client' => 'Sample Client Sdn Bhd'])->assertCreated()->json('id'));
        $this->post('/cases/'.$case->id.'/files', ['file' => UploadedFile::fake()->createWithContent('Writ.txt', 'The writ.')], ['Accept' => 'application/json'])->assertCreated();

        $grounds = $this->attach('scan 1.txt', 'Grounds of judgment, sample.');
        $copy = $this->attach('Writ copy.txt', 'The writ.');
        $other = $this->attach('Writ.txt', 'Another writ altogether.');
        $tools = $this->tools($user, [$grounds, $copy, $other]);

        // What is refused: a case that is not there, a document that is not in the chat, the same bytes twice,
        // a name the folder already uses, and a new name that would change the kind of file.
        foreach ([
            [['case_id' => 999, 'files' => [['name' => 'scan 1.txt']]], 'No case with that id is in the register'],
            [['case_id' => $case->id, 'files' => []], 'files is a list of 1 to 30 documents'],
            [['case_id' => $case->id, 'files' => [['name' => 'Missing.txt']]], 'No document named "Missing.txt" was attached in this chat'],
            [['case_id' => $case->id, 'files' => [['name' => 'Writ copy.txt']]], 'is already in the folder of this case, byte for byte, as “Writ.txt”'],
            [['case_id' => $case->id, 'files' => [['name' => 'Writ.txt']]], 'already holds another document named “Writ.txt”'],
            [['case_id' => $case->id, 'files' => [['name' => 'scan 1.txt', 'save_as' => 'Grounds.pdf']]], 'must keep the file extension .txt'],
            [['case_id' => $case->id, 'files' => [['name' => 'scan 1.txt', 'folder' => 'x']]], 'Each entry of files is {name, save_as}'],
        ] as [$input, $why]) {
            $result = $tools->run('add_files_to_case', $input);
            $this->assertTrue($result['error']);
            $this->assertStringContainsString($why, $result['text']);
        }
        $this->assertSame(1, $case->files()->count());

        // Put in under a clearer name; the extension is added when it is left out.
        $done = $tools->run('add_files_to_case', ['case_id' => $case->id, 'files' => [['name' => 'scan 1.txt', 'save_as' => '2026-12-08 Grounds of judgment'], ['name' => 'Writ.txt', 'save_as' => 'Second writ.txt']]]);
        $this->assertFalse($done['error'], $done['text']);
        $this->assertStringContainsString('Put “2026-12-08 Grounds of judgment.txt” in the case folder, renamed from “scan 1.txt”. Put “Second writ.txt” in the case folder, renamed from “Writ.txt”. The folder of “Sample Bank Berhad v. Sample Client Sdn Bhd” now holds 3 files.', $done['text']);
        // The chat did not hold the case, so its details come with the result.
        $this->assertStringContainsString('Case id: '.$case->id, $done['text']);
        $this->assertSame(['Writ.txt', '2026-12-08 Grounds of judgment.txt', 'Second writ.txt'], $case->files()->reorder('id')->pluck('name')->all());
        $this->assertSame([['case' => $case->id, 'kind' => 'filed', 'files' => [$grounds, $other], 'names' => [$grounds => 'scan 1.txt', $other => 'Writ.txt']]],
            array_map(fn ($c) => array_intersect_key($c, array_flip(['case', 'kind', 'files', 'names'])), $tools->changes()));
        $this->assertDatabaseHas('activity_logs', ['action' => 'The assistant put a file in a case folder']);

        // A person who may not open the case cannot put anything in its folder.
        FirmSetting::updateOrCreate(['key' => 'security'], ['value' => array_merge(\App\Support\Firm::group('security'), ['caseaccess' => 'members'])]);
        app()->forgetInstance('firm.settings');
        $outsider = User::factory()->create(['role' => 'lawyer']);
        $mine = $this->actingAs($outsider)->attach('Mine.txt', 'Mine.');
        $this->assertStringContainsString('No case with that id is in the register', $this->tools($outsider, [$mine])->run('add_files_to_case', ['case_id' => $case->id, 'files' => [['name' => 'Mine.txt']]])['text']);
        $this->assertNull(ChatFile::findOrFail($mine)->legal_case_id);
    }

    public function test_from_a_chat_a_document_is_filed_linked_to_a_step_and_can_be_taken_out_again(): void
    {
        $this->keep();
        $user = User::factory()->create();
        $this->actingAs($user);
        $case = LegalCase::findOrFail($this->postJson('/cases', ['name' => 'Sample Bank Berhad v. Sample Client Sdn Bhd', 'client' => 'Sample Client Sdn Bhd'])->assertCreated()->json('id'));
        $case->update(['flow' => Workflow::start(FirmSetting::where('key', 'templates')->firstOrFail()->value[0], CarbonImmutable::now())]);
        $writ = $this->attach('scan.txt', 'The writ.');

        // The chat holds no case yet: the assistant finds it in the register, files the document, then links it.
        $this->assistant([
            ['list_cases', ['search' => 'Sample Client']],
            ['add_files_to_case', ['case_id' => $case->id, 'files' => [['name' => 'scan.txt', 'save_as' => 'Writ.txt']]]],
            ['update_workflow_step', ['case_id' => $case->id, 'step_id' => 1, 'files' => ['Writ.txt'], 'status' => 'done', 'done_on' => '2026-06-01']],
        ]);
        $events = $this->events($this->post('/chats/ask', ['text' => 'Keep this writ with the Sample Client case.', 'file_ids' => [$writ]])->assertOk()->streamedContent());

        $this->assertContains('add_files_to_case', $this->seen['tools']);
        $this->assertNotContains('update_workflow_step', $this->seen['tools']);
        $this->assertSame([false, false, false], array_column($this->seen['results'], 'error'), json_encode(array_column($this->seen['results'], 'text')));
        $this->assertSame('Writ.txt', $case->fresh()->flow['steps'][0]['file']);
        $this->assertSame(['Writ.txt'], $case->files()->pluck('name')->all());

        $lines = array_values(array_filter($events, fn ($e) => $e['event'] === 'cases' && isset($e['data']['line'])));
        $this->assertSame('Put “Writ.txt” in the case folder, renamed from “scan.txt”', $lines[0]['data']['line']);
        $changes = end($events)['data']['changes'];
        $this->assertSame([['filed', $case->id, false], ['workflow', $case->id, false]], array_map(fn ($c) => [$c['kind'], $c['case'], $c['undone']], $changes));
        $this->assertArrayNotHasKey('names', $changes[0]);

        // The chat is about the case from now on.
        $chat = Chat::firstOrFail();
        $this->assertSame([$case->id], $chat->caseIds());

        // Taken out again: the document leaves the folder under its old name and stays in the chat.
        $undo = '/chats/'.$chat->id.'/turns/'.$chat->messages()->where('role', 'user')->firstOrFail()->id.'/undo';
        $undone = $this->postJson($undo, ['case' => $case->id, 'kind' => 'filed'])->assertOk();
        $this->assertSame([['filed', true], ['workflow', false]], array_map(fn ($c) => [$c['kind'], $c['undone']], $undone->json('changes')));
        $this->assertSame([], $undone->json('cases.0.files'));
        $this->assertSame([null, 'scan.txt'], [ChatFile::findOrFail($writ)->legal_case_id, ChatFile::findOrFail($writ)->name]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'Undid the assistant’s filing of documents']);
        $this->postJson($undo, ['case' => $case->id, 'kind' => 'filed'])->assertStatus(422)->assertJsonPath('errors.changes.0', 'These changes were already undone.');

        $this->assertStringContainsString('With the tool add_files_to_case', SystemPrompt::text());
    }

    public function test_a_document_put_in_the_folder_of_a_case_registered_in_the_same_answer_goes_with_its_registration(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $a = $this->attach('Writ.txt', 'The writ.');
        $b = $this->attach('Letter.txt', 'A letter.');
        $tools = $this->tools($user, [$a, $b]);

        $tools->run('register_case', ['name' => 'Sample matter', 'files' => ['Writ.txt']]);
        $case = LegalCase::firstOrFail();
        $this->assertFalse($tools->run('add_files_to_case', ['case_id' => $case->id, 'files' => [['name' => 'Letter.txt']]])['error']);

        $changes = $tools->changes();
        $this->assertCount(1, $changes);
        $this->assertSame(['case', [$a, $b]], [$changes[0]['kind'], $changes[0]['files']]);
        $this->assertContains('Put “Letter.txt” in the case folder', $changes[0]['lines']);
    }
}
