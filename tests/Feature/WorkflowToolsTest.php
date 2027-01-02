<?php

namespace Tests\Feature;

use Anthropic\Beta\Messages\BetaRawContentBlockDeltaEvent;
use Anthropic\Beta\Messages\MessageCreateParams;
use Anthropic\Client;
use App\Assistant\Assistant;
use App\Assistant\ClaudeAssistant;
use App\Assistant\FakeAssistant;
use App\Assistant\Reply;
use App\Assistant\SystemPrompt;
use App\Assistant\ToolBox;
use App\Assistant\Tools;
use App\Assistant\WorkflowTools;
use App\Models\ActivityLog;
use App\Models\Chat;
use App\Models\ChatMessage;
use App\Models\FirmSetting;
use App\Models\LegalCase;
use App\Models\User;
use App\Support\Firm;
use App\Support\Workflow;
use App\Support\WorkflowRefused;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The assistant changing a case's workflow from a chat: what it may change, what it is told,
 * what the person sees, and undoing it.
 */
class WorkflowToolsTest extends TestCase
{
    use RefreshDatabase;

    /** What the stand-in assistant was given, and what its tool calls answered. */
    private array $seen = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    /**
     * A small workflow as the Case screen saves it: two opening steps, a step that needs its document,
     * a step whose time runs from that one, and a step with outcomes that open or skip the last two.
     */
    private function flow(): array
    {
        $step = fn (int $id, string $stage, string $name, array $more = []) => $more + [
            'id' => $id, 'stage' => $stage, 'name' => $name, 'guide' => '', 'months' => 0, 'days' => 0, 'workdays' => false, 'from' => 'start',
            'optional' => false, 'needFile' => false, 'attach' => '', 'docType' => '', 'outcomes' => [], 'judgment' => false, 'appeal' => false,
            't0' => '2026-12-31T02:00:00.000Z', 'done' => null, 'skipped' => false, 'skipBy' => 0, 'outcome' => '', 'level' => '', 'file' => '',
        ];

        return ['tpl' => 'Litigasi Sivil - Defendan', 'role' => 'Defendan', 'side' => 'respondent', 'started' => '2026-12-31T02:00:00.000Z', 'judgment' => null, 'added' => [],
            'steps' => [
                $step(11, 'Pembukaan Fail', 'Semakan Konflik', ['days' => 3]),
                $step(12, 'Pembukaan Fail', 'Buka lejar akaun klien', ['optional' => true]),
                $step(13, 'Respon', 'Terima Writ', ['needFile' => true, 'attach' => 'Salinan Writ', 'docType' => 'Court document']),
                $step(14, 'Respon', 'Failkan Memorandum Kehadiran', ['days' => 14, 'from' => 13]),
                $step(15, 'Keputusan', 'Keputusan mahkamah', ['outcomes' => [['name' => 'Rayuan', 'opens' => [16], 'skips' => [17]], ['name' => 'Tiada rayuan', 'opens' => [], 'skips' => [16]]]]),
                $step(16, 'Keputusan', 'Failkan Notis Rayuan'),
                $step(17, 'Penutupan Fail', 'Arkib fail'),
                $step(18, 'Keputusan', 'Penghakiman', ['judgment' => true]),
            ]];
    }

    private function names(array $flow): array
    {
        return array_column($flow['steps'], 'name');
    }

    private function step(array $flow, int $id): array
    {
        return collect($flow['steps'])->firstWhere('id', $id);
    }

    /** A case with the workflow above and two files in its folder. */
    private function newCase(User $user, string $name = 'Sale of the house'): LegalCase
    {
        $id = $this->actingAs($user)->postJson('/cases', ['name' => $name, 'client' => 'Sample Client Sdn Bhd', 'flow' => json_encode($this->flow())])->assertCreated()->json('id');

        foreach (['Notice of demand.txt' => 'Pay within 14 days.', 'Writ.txt' => 'The writ.'] as $file => $content) {
            $this->post('/cases/'.$id.'/files', ['file' => UploadedFile::fake()->createWithContent($file, $content)], ['Accept' => 'application/json'])->assertCreated();
        }

        return LegalCase::findOrFail($id);
    }

    /** An assistant that makes the given tool calls, then answers. */
    private function assistant(array $calls, string $text = 'Done.'): void
    {
        $this->app->instance(Assistant::class, new class($calls, $text, $this->seen) implements Assistant
        {
            public function __construct(private array $calls, private string $text, private array &$seen) {}

            public function answer(string $system, array $messages, callable $onText, ?callable $onProgress = null, ?Tools $tools = null): Reply
            {
                $this->seen = ['messages' => $messages, 'tools' => $tools, 'results' => []];

                foreach ($tools ? $this->calls : [] as [$name, $input]) {
                    $this->seen['results'][] = $tools->run($name, $input);
                }
                $tools?->settled();
                $onText($this->text);

                return new Reply($this->text, 'end_turn', 'claude-opus-5-6', 100, 20);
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

    /* ---------- The workflow itself ---------- */

    public function test_a_step_is_added_where_it_belongs(): void
    {
        $files = ['Notice of demand.txt', 'Writ.txt'];

        // Before a step: it takes that step's place and its stage.
        $made = Workflow::add($this->flow(), ['name' => 'Terima Notis Tuntutan', 'before_step' => 13, 'files' => ['notice of demand.TXT'], 'guide' => 'Rekod tarikh notis diterima.'], $files);
        $this->assertSame(['Semakan Konflik', 'Buka lejar akaun klien', 'Terima Notis Tuntutan', 'Terima Writ'], array_slice($this->names($made['flow']), 0, 4));
        $step = $this->step($made['flow'], $made['id']);
        $this->assertSame(19, $made['id']);
        $this->assertSame('Respon', $step['stage']);
        $this->assertSame('Notice of demand.txt', $step['file']);
        $this->assertSame('Rekod tarikh notis diterima.', $step['guide']);
        $this->assertNull($step['done']);
        $this->assertSame('Added the step “Terima Notis Tuntutan” to the stage “Respon”: linked “Notice of demand.txt”', $made['line']);
        // Every field the Case screen reads is there.
        $this->assertEqualsCanonicalizing(array_keys($this->flow()['steps'][0]), array_keys($step));

        // After a step, in a new stage of its own.
        $made = Workflow::add($this->flow(), ['name' => 'Jawab Notis Tuntutan', 'after_step' => 12, 'stage' => 'Pra-Tindakan'], $files);
        $this->assertSame('Jawab Notis Tuntutan', $this->names($made['flow'])[2]);
        $this->assertSame('Pra-Tindakan', $this->step($made['flow'], $made['id'])['stage']);

        // With only a stage: the end of that stage. With nothing: the end of the workflow, in its last stage.
        $made = Workflow::add($this->flow(), ['name' => 'Semak caveat', 'stage' => 'Respon'], $files);
        $this->assertSame('Semak caveat', $this->names($made['flow'])[4]);
        $made = Workflow::add($this->flow(), ['name' => 'Last'], $files);
        $this->assertSame('Last', $this->names($made['flow'])[8]);
        $this->assertSame('Keputusan', $this->step($made['flow'], $made['id'])['stage']);

        // A case with no workflow gets one.
        $made = Workflow::add(null, ['name' => 'First', 'stage' => 'Mula'], []);
        $this->assertSame('Custom workflow', $made['flow']['tpl']);
        $this->assertSame(1, $made['id']);
    }

    public function test_a_time_limit_runs_from_a_date_or_from_another_step(): void
    {
        $made = Workflow::add($this->flow(), ['name' => 'Jawab notis', 'deadline_days' => 14, 'deadline_from_date' => '2026-12-03'], []);
        $step = $this->step($made['flow'], $made['id']);
        $this->assertSame(14, $step['days']);
        $this->assertSame('start', $step['from']);
        // Noon in Malaysia, as the screen stores a moment.
        $this->assertSame('2026-12-03T04:00:00.000Z', $step['t0']);
        $this->assertStringContainsString('time limit: 14 days from 3 Dec 2026', $made['line']);

        $changed = Workflow::change($made['flow'], ['step_id' => $made['id'], 'deadline_months' => 1, 'deadline_days' => 0, 'deadline_from_step' => 13], []);
        $step = $this->step($changed['flow'], $made['id']);
        $this->assertSame([1, 0, 13], [$step['months'], $step['days'], $step['from']]);
        $this->assertStringContainsString('time limit: 1 month after step 13 is done', $changed['line']);

        foreach ([
            ['deadline_days' => 14, 'deadline_from_date' => '2026-02-31'],
            ['deadline_days' => 14, 'deadline_from_date' => '3 December 2026'],
            ['deadline_days' => 14, 'deadline_from_step' => 99],
            ['deadline_days' => 14, 'deadline_from_step' => 13, 'deadline_from_date' => '2026-12-03'],
            ['deadline_from_step' => 13],
            ['deadline_days' => -1],
            ['deadline_days' => 'soon'],
        ] as $bad) {
            try {
                Workflow::add($this->flow(), ['name' => 'X'] + $bad, []);
                $this->fail('Should have been refused: '.json_encode($bad));
            } catch (WorkflowRefused) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_a_step_is_changed_moved_and_linked_to_files(): void
    {
        $files = ['Notice of demand.txt', 'Writ.txt'];

        $changed = Workflow::change($this->flow(), ['step_id' => 13, 'name' => 'Terima Writ & Pernyataan Tuntutan', 'files' => ['Writ.txt', 'Notice of demand.txt'], 'optional' => true, 'document_needed' => ''], $files);
        $step = $this->step($changed['flow'], 13);
        $this->assertSame('Terima Writ & Pernyataan Tuntutan', $step['name']);
        $this->assertSame('Writ.txt, Notice of demand.txt', $step['file']);
        $this->assertFalse($step['needFile']);
        $this->assertSame('Changed the step “Terima Writ”: renamed to “Terima Writ & Pernyataan Tuntutan”, optional, no document needed, linked “Writ.txt”, “Notice of demand.txt”', $changed['line']);

        // Moved to another stage's place, it joins that stage.
        $moved = Workflow::change($this->flow(), ['step_id' => 17, 'after_step' => 11], $files);
        $this->assertSame(['Semakan Konflik', 'Arkib fail', 'Buka lejar akaun klien'], array_slice($this->names($moved['flow']), 0, 3));
        $this->assertSame('Pembukaan Fail', $this->step($moved['flow'], 17)['stage']);

        // An empty list unlinks.
        $unlinked = Workflow::change($changed['flow'], ['step_id' => 13, 'files' => []], $files);
        $this->assertSame('', $this->step($unlinked['flow'], 13)['file']);

        foreach ([
            ['step_id' => 13, 'files' => ['Missing.pdf']],
            ['step_id' => 99, 'name' => 'X'],
            ['step_id' => 13],
            ['step_id' => 13, 'name' => 'Terima Writ'],
            ['step_id' => 13, 'name' => ''],
            ['step_id' => 13, 'colour' => 'red'],
            ['step_id' => 13, 'after_step' => 13],
            ['step_id' => 13, 'document_type' => 'Poem'],
            ['name' => 'No id'],
        ] as $bad) {
            try {
                Workflow::change($this->flow(), $bad, $files);
                $this->fail('Should have been refused: '.json_encode($bad));
            } catch (WorkflowRefused $e) {
                $this->assertNotSame('', $e->getMessage());
            }
        }
    }

    public function test_a_step_is_marked_done_the_way_the_case_screen_does_it(): void
    {
        $files = ['Writ.txt'];
        $this->travelTo('2027-01-02 09:00:00');

        // With the date it happened.
        $done = Workflow::change($this->flow(), ['step_id' => 11, 'status' => 'done', 'done_on' => '2026-12-31'], $files);
        $this->assertSame('2026-12-31T04:00:00.000Z', $this->step($done['flow'], 11)['done']);
        $this->assertSame('Changed the step “Semakan Konflik”: marked done on 31 Dec 2026', $done['line']);

        // Without a date: now.
        $done = Workflow::change($this->flow(), ['step_id' => 11, 'status' => 'done'], $files);
        $this->assertSame(now()->utc()->format('Y-m-d\TH:i:s.v\Z'), $this->step($done['flow'], 11)['done']);

        // A step that needs its document takes it in the same call.
        $done = Workflow::change($this->flow(), ['step_id' => 13, 'status' => 'done', 'files' => ['Writ.txt']], $files);
        $this->assertNotNull($this->step($done['flow'], 13)['done']);

        // An outcome makes other steps unnecessary; opening the step again brings them back.
        $done = Workflow::change($this->flow(), ['step_id' => 15, 'outcome' => 'tiada rayuan'], $files);
        $this->assertSame('Tiada rayuan', $this->step($done['flow'], 15)['outcome']);
        $this->assertTrue($this->step($done['flow'], 16)['skipped']);
        $this->assertSame(15, $this->step($done['flow'], 16)['skipBy']);
        $open = Workflow::change($done['flow'], ['step_id' => 15, 'status' => 'open'], $files);
        $this->assertNull($this->step($open['flow'], 15)['done']);
        $this->assertFalse($this->step($open['flow'], 16)['skipped']);
        $this->assertSame($this->flow(), $open['flow']);

        // An optional step can be marked not needed.
        $skipped = Workflow::change($this->flow(), ['step_id' => 12, 'status' => 'not_needed'], $files);
        $this->assertTrue($this->step($skipped['flow'], 12)['skipped']);

        foreach ([
            ['step_id' => 13, 'status' => 'done'],                              // needs its document
            ['step_id' => 15, 'status' => 'done'],                              // needs an outcome
            ['step_id' => 15, 'status' => 'done', 'outcome' => 'Menang'],       // not one of its outcomes
            ['step_id' => 16, 'status' => 'done'],                              // waits for the outcome of step 15
            ['step_id' => 18, 'status' => 'done'],                              // the judgment is recorded on the Case screen
            ['step_id' => 11, 'status' => 'done', 'done_on' => '2027-01-03'],   // not yet
            ['step_id' => 11, 'status' => 'done', 'outcome' => 'Selesai'],      // has no outcomes
            ['step_id' => 11, 'status' => 'not_needed'],                        // not optional
            ['step_id' => 11, 'status' => 'finished'],
            ['step_id' => 11, 'status' => 'open', 'done_on' => '2026-12-31'],
        ] as $bad) {
            try {
                Workflow::change($this->flow(), $bad, $files);
                $this->fail('Should have been refused: '.json_encode($bad));
            } catch (WorkflowRefused $e) {
                $this->assertNotSame('', $e->getMessage());
            }
        }
    }

    public function test_deleting_a_step_sets_right_the_steps_that_pointed_at_it(): void
    {
        $gone = Workflow::remove($this->flow(), ['step_id' => 13]);
        $this->assertNotContains('Terima Writ', $this->names($gone['flow']));
        $this->assertSame('start', $this->step($gone['flow'], 14)['from']);
        $this->assertStringContainsString('[14] Failkan Memorandum Kehadiran', $gone['note']);

        $gone = Workflow::remove($this->flow(), ['step_id' => 16]);
        $this->assertSame([[], []], array_column($this->step($gone['flow'], 15)['outcomes'], 'opens'));
        $this->assertSame([[17], []], array_column($this->step($gone['flow'], 15)['outcomes'], 'skips'));

        // A step that the deleted one had made unnecessary is open again.
        $done = Workflow::change($this->flow(), ['step_id' => 15, 'outcome' => 'Rayuan'], []);
        $this->assertTrue($this->step($done['flow'], 17)['skipped']);
        $gone = Workflow::remove($done['flow'], ['step_id' => 15]);
        $this->assertFalse($this->step($gone['flow'], 17)['skipped']);

        $this->expectException(WorkflowRefused::class);
        Workflow::remove($this->flow(), ['step_id' => 99]);
    }

    public function test_the_steps_are_listed_for_the_assistant_with_their_ids(): void
    {
        $flow = Workflow::change($this->flow(), ['step_id' => 11, 'status' => 'done', 'done_on' => '2026-12-31'], [])['flow'];
        $lines = Workflow::listing($flow);

        $this->assertSame('[11] Pembukaan Fail > Semakan Konflik. Done on 31 Dec 2026. 3 days from 31 Dec 2026.', $lines[0]);
        $this->assertSame('[12] Pembukaan Fail > Buka lejar akaun klien. Open. No time limit. Optional.', $lines[1]);
        $this->assertSame('[13] Respon > Terima Writ. Open. No time limit. Needs a document before it can be marked done: Salinan Writ (Court document).', $lines[2]);
        $this->assertSame('[14] Respon > Failkan Memorandum Kehadiran. Open. 14 days after step 13 is done.', $lines[3]);
        $this->assertStringContainsString('Outcomes to choose from when it is done: Rayuan; Tiada rayuan.', $lines[4]);
        $this->assertStringContainsString('Waiting for the outcome of an earlier step', $lines[5]);
        $this->assertSame([], Workflow::listing(null));
    }

    /* ---------- From a chat ---------- */

    public function test_the_assistant_is_told_the_steps_and_the_files_of_the_case(): void
    {
        $user = User::factory()->create();
        $case = $this->newCase($user);
        $this->assistant([]);

        $this->postJson('/chats/ask', ['text' => 'Understand the case.', 'case_ids' => [$case->id]])->assertOk()->streamedContent();

        $told = $this->seen['messages'][0]['context'];
        $this->assertStringContainsString('Case id: '.$case->id, $told);
        $this->assertStringContainsString('[13] Respon > Terima Writ. Open.', $told);
        $this->assertStringContainsString('Files in the case folder, by name: Notice of demand.txt; Writ.txt', $told);
        $this->assertInstanceOf(ToolBox::class, $this->seen['tools']);
        $this->assertSame(['add_workflow_step', 'update_workflow_step', 'delete_workflow_step'], array_slice(array_column($this->seen['tools']->definitions(), 'name'), 3, 3));

        // A chat about no case has no workflow to change.
        $this->postJson('/chats/ask', ['text' => 'What is the limitation period for contract?'])->assertOk()->streamedContent();
        $this->assertNotContains('add_workflow_step', array_column($this->seen['tools']?->definitions() ?? [], 'name'));

        $prompt = SystemPrompt::text();
        $this->assertStringContainsString('# The workflow of a case', $prompt);
        $this->assertStringContainsString('add_workflow_step, update_workflow_step and delete_workflow_step', $prompt);
    }

    public function test_the_assistant_changes_the_workflow_and_the_chat_shows_what_changed(): void
    {
        $user = User::factory()->create();
        $case = $this->newCase($user);
        $this->assistant([
            ['add_workflow_step', ['case_id' => $case->id, 'name' => 'Terima Notis Tuntutan', 'before_step' => 13, 'stage' => 'Pra-Tindakan', 'files' => ['Notice of demand.txt'], 'status' => 'done', 'done_on' => '2026-12-03']],
            ['update_workflow_step', ['case_id' => $case->id, 'step_id' => 13, 'files' => ['Writ.txt']]],
            ['delete_workflow_step', ['case_id' => $case->id, 'step_id' => 12]],
            ['update_workflow_step', ['case_id' => $case->id, 'step_id' => 99, 'name' => 'Nothing']],
            ['delete_workflow_step', ['case_id' => $case->id + 50, 'step_id' => 11]],
            ['drop_everything', ['case_id' => $case->id]],
        ], 'I added the notice.');

        $body = $this->postJson('/chats/ask', ['text' => 'Put the workflow in order.', 'case_ids' => [$case->id]])->assertOk()->streamedContent();

        // The three real changes are made; the three that cannot be are refused with a reason, and change nothing.
        $this->assertSame([false, false, false, true, true, true], array_column($this->seen['results'], 'error'));
        $this->assertStringContainsString('Its step id is 19.', $this->seen['results'][0]['text']);
        $this->assertStringContainsString('no step with the id 99', $this->seen['results'][3]['text']);
        $this->assertStringContainsString('No case with that id is in this chat', $this->seen['results'][4]['text']);

        $flow = $case->fresh()->flow;
        $this->assertSame(['Semakan Konflik', 'Terima Notis Tuntutan', 'Terima Writ'], array_slice($this->names($flow), 0, 3));
        $this->assertSame('Notice of demand.txt', $this->step($flow, 19)['file']);
        $this->assertSame('2026-12-03T04:00:00.000Z', $this->step($flow, 19)['done']);
        $this->assertSame('Writ.txt', $this->step($flow, 13)['file']);

        // The screen hears of each change as it is made, then gets the case as it now stands, then the whole list.
        $events = $this->events($body);
        $lines = array_values(array_filter(array_column(array_column(array_filter($events, fn ($e) => $e['event'] === 'workflow'), 'data'), 'line')));
        $this->assertSame([
            'Added the step “Terima Notis Tuntutan” to the stage “Pra-Tindakan”: linked “Notice of demand.txt”, marked done on 3 Dec 2026',
            'Changed the step “Terima Writ”: linked “Writ.txt”',
            'Deleted the step “Buka lejar akaun klien”',
        ], $lines);
        $sent = collect($events)->first(fn ($e) => $e['event'] === 'workflow' && isset($e['data']['cases']))['data']['cases'];
        $this->assertSame($case->id, $sent[0]['id']);
        $this->assertSame($flow, $sent[0]['flow']);

        $done = collect($events)->firstWhere('event', 'done')['data'];
        $this->assertSame([['case' => $case->id, 'kind' => 'workflow', 'name' => 'Sale of the house', 'lines' => $lines, 'undone' => false]], $done['changes']);

        // Kept with the answer, so the chat shows it again later. The copy for undoing never goes to the browser.
        $answer = ChatMessage::where('role', 'assistant')->firstOrFail();
        $this->assertSame($this->flow(), $answer->workflow_changes[0]['before']);
        $shown = $this->getJson('/chats/'.Chat::firstOrFail()->id)->assertOk()->json('turns.0.changes');
        $this->assertSame($done['changes'], $shown);

        // Each change is in the log under the name of the person who asked.
        $this->assertSame(3, ActivityLog::where('action', 'The assistant changed a workflow')->where('user_id', $user->id)->count());
        $this->assertDatabaseHas('activity_logs', ['type' => 'Case', 'detail' => 'Sale of the house: Deleted the step “Buka lejar akaun klien”']);
    }

    public function test_a_later_question_in_the_chat_still_reaches_the_case_and_hears_what_changed(): void
    {
        $user = User::factory()->create();
        $case = $this->newCase($user);
        $this->assistant([]);
        $this->postJson('/chats/ask', ['text' => 'Understand the case.', 'case_ids' => [$case->id]])->assertOk()->streamedContent();
        $chat = Chat::firstOrFail();

        // No folder is sent with the second question, yet the chat is still about the case.
        $this->assistant([['add_workflow_step', ['case_id' => $case->id, 'name' => 'Terima Notis Tuntutan', 'before_step' => 13]]]);
        $this->postJson('/chats/ask', ['text' => 'Add the notice.', 'chat_id' => $chat->id])->assertOk()->streamedContent();
        $this->assertFalse($this->seen['results'][0]['error']);
        // Nothing about the case had changed before this question, so its details were not sent again.
        $this->assertArrayNotHasKey('context', $this->seen['messages'][2]);

        // The next question carries the workflow as it now stands.
        $this->assistant([]);
        $this->postJson('/chats/ask', ['text' => 'And now?', 'chat_id' => $chat->id])->assertOk()->streamedContent();
        $this->assertStringContainsString('[19] Respon > Terima Notis Tuntutan. Open.', $this->seen['messages'][4]['context']);
    }

    public function test_only_a_person_who_may_open_the_case_can_have_its_workflow_changed(): void
    {
        $owner = User::factory()->create();
        $case = $this->newCase($owner);
        $other = User::factory()->create();
        FirmSetting::updateOrCreate(['key' => 'security'], ['value' => ['caseaccess' => 'members']]);
        app()->forgetInstance('firm.settings');

        // Their own chat cannot name a case that is closed to them.
        $tools = new WorkflowTools([$case->id => $case], $other);
        $result = $tools->run('delete_workflow_step', ['case_id' => $case->id, 'step_id' => 11]);
        $this->assertTrue($result['error']);
        $this->assertSame($this->flow(), $case->fresh()->flow);
        $this->assertSame([], $tools->changes());

        $this->assistant([]);
        $this->actingAs($other)->postJson('/chats/ask', ['text' => 'Open it.', 'case_ids' => [$case->id]])->assertStatus(422);
    }

    public function test_the_changes_of_an_answer_can_be_undone(): void
    {
        $user = User::factory()->create();
        $case = $this->newCase($user);
        $this->assistant([
            ['add_workflow_step', ['case_id' => $case->id, 'name' => 'Terima Notis Tuntutan', 'before_step' => 13]],
            ['delete_workflow_step', ['case_id' => $case->id, 'step_id' => 12]],
        ]);
        $this->postJson('/chats/ask', ['text' => 'Put the workflow in order.', 'case_ids' => [$case->id]])->assertOk()->streamedContent();
        $chat = Chat::firstOrFail();
        $question = $chat->messages()->where('role', 'user')->firstOrFail();
        $this->assertNotSame($this->flow(), $case->fresh()->flow);

        // Someone else's chat does not exist for them.
        $this->actingAs(User::factory()->create())->postJson('/chats/'.$chat->id.'/turns/'.$question->id.'/undo')->assertNotFound();

        $undone = $this->actingAs($user)->postJson('/chats/'.$chat->id.'/turns/'.$question->id.'/undo')->assertOk();
        $this->assertSame($this->flow(), $case->fresh()->flow);
        $this->assertTrue($undone->json('changes.0.undone'));
        $this->assertSame($this->flow(), $undone->json('cases.0.flow'));
        $this->assertDatabaseHas('activity_logs', ['type' => 'Case', 'action' => 'Undid the assistant’s workflow changes', 'detail' => 'Sale of the house']);
        $this->assertTrue($this->getJson('/chats/'.$chat->id)->json('turns.0.changes.0.undone'));

        // Once only.
        $this->postJson('/chats/'.$chat->id.'/turns/'.$question->id.'/undo')->assertStatus(422)->assertJsonValidationErrors('changes');
    }

    public function test_changes_are_not_undone_over_a_later_change_on_the_case_screen(): void
    {
        $user = User::factory()->create();
        $case = $this->newCase($user);
        $this->assistant([['delete_workflow_step', ['case_id' => $case->id, 'step_id' => 12]]]);
        $this->postJson('/chats/ask', ['text' => 'Tidy up.', 'case_ids' => [$case->id]])->assertOk()->streamedContent();
        $chat = Chat::firstOrFail();
        $question = $chat->messages()->where('role', 'user')->firstOrFail();

        // The screen saving the same workflow again changes nothing, so undo would still work...
        $after = $case->fresh()->flow;
        $this->postJson('/cases/'.$case->id, ['_method' => 'PUT', 'flow' => json_encode($after)])->assertOk();
        $this->assertSame(Workflow::mark($after), ChatMessage::where('role', 'assistant')->firstOrFail()->workflow_changes[0]['after']);

        // ...but once a lawyer has ticked a step, the answer's changes stay.
        $after['steps'][0]['done'] = '2027-01-02T03:00:00.000Z';
        $this->postJson('/cases/'.$case->id, ['_method' => 'PUT', 'flow' => json_encode($after)])->assertOk();

        $this->postJson('/chats/'.$chat->id.'/turns/'.$question->id.'/undo')->assertStatus(422)
            ->assertJsonPath('errors.changes.0', fn (string $said) => str_contains($said, 'has been changed since this answer'));
        $this->assertSame($after, $case->fresh()->flow);
    }

    public function test_changes_made_before_an_answer_failed_are_still_shown(): void
    {
        $user = User::factory()->create();
        $case = $this->newCase($user);
        $id = $case->id;
        $this->app->instance(Assistant::class, new class($id) implements Assistant
        {
            public function __construct(private int $id) {}

            public function answer(string $system, array $messages, callable $onText, ?callable $onProgress = null, ?Tools $tools = null): Reply
            {
                $tools->run('delete_workflow_step', ['case_id' => $this->id, 'step_id' => 12]);

                throw new \App\Assistant\AssistantError('Claude is busy right now. Ask again in a moment.', '');
            }
        });

        $body = $this->postJson('/chats/ask', ['text' => 'Tidy up.', 'case_ids' => [$case->id]])->assertOk()->streamedContent();
        $done = collect($this->events($body))->firstWhere('event', 'done')['data'];

        $this->assertSame('Claude is busy right now. Ask again in a moment.', $done['error']);
        $this->assertSame(['Deleted the step “Buka lejar akaun klien”'], $done['changes'][0]['lines']);
    }

    public function test_the_sample_assistant_changes_a_workflow_when_asked(): void
    {
        $user = User::factory()->create();
        $case = $this->newCase($user);
        $this->app->instance(Assistant::class, new FakeAssistant);

        $body = $this->postJson('/chats/ask', ['text' => 'Fix the workflow.', 'case_ids' => [$case->id]])->assertOk()->streamedContent();
        $done = collect($this->events($body))->firstWhere('event', 'done')['data'];

        $this->assertCount(2, $done['changes'][0]['lines']);
        $flow = $case->fresh()->flow;
        $this->assertSame('Sample step added by the sample assistant', $flow['steps'][0]['name']);
        $this->assertSame('Notice of demand.txt', $flow['steps'][0]['file']);
        $this->assertNotNull($this->step($flow, 11)['done']);

        // Without the word, it leaves the workflow alone.
        $this->postJson('/chats/ask', ['text' => 'Summarise the case.', 'case_ids' => [$case->id]])->assertOk()->streamedContent();
        $this->assertSame($flow, $case->fresh()->flow);
    }

    /* ---------- With Claude ---------- */

    /** The events Claude streams for one message, in the API's own form. */
    private function streamed(array $blocks, string $stop, int $input, int $output): array
    {
        $events = [['type' => 'message_start', 'message' => ['id' => 'msg_test', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-6', 'content' => [],
            'stop_reason' => null, 'stop_sequence' => null, 'usage' => ['input_tokens' => $input, 'output_tokens' => 1, 'cache_read_input_tokens' => 0, 'cache_creation_input_tokens' => 0]]]];

        foreach ($blocks as $i => $block) {
            if (isset($block['text'])) {
                $events[] = ['type' => 'content_block_start', 'index' => $i, 'content_block' => ['type' => 'text', 'text' => '']];
                $events[] = ['type' => 'content_block_delta', 'index' => $i, 'delta' => ['type' => 'text_delta', 'text' => $block['text']]];
            } else {
                $events[] = ['type' => 'content_block_start', 'index' => $i, 'content_block' => ['type' => 'tool_use', 'id' => $block['id'], 'name' => $block['name'], 'input' => (object) []]];
                $events[] = ['type' => 'content_block_delta', 'index' => $i, 'delta' => ['type' => 'input_json_delta', 'partial_json' => json_encode($block['input'])]];
            }
            $events[] = ['type' => 'content_block_stop', 'index' => $i];
        }

        $events[] = ['type' => 'message_delta', 'delta' => ['stop_reason' => $stop, 'stop_sequence' => null], 'usage' => ['output_tokens' => $output]];
        $events[] = ['type' => 'message_stop'];

        return $events;
    }

    /** Claude, answering from a script instead of the network. Notes every request it would have made. */
    private function scripted(array $rounds, array &$requests): ClaudeAssistant
    {
        config(['assistant.key' => 'test-key', 'assistant.thinking_titles' => false]);

        return new class($rounds, $requests) extends ClaudeAssistant
        {
            public function __construct(private array $rounds, private array &$requests) {}

            protected function stream(Client $client, string $system, array $sent, bool $titles, array $tools = [], bool $closing = false): iterable
            {
                $this->requests[] = ['sent' => $sent, 'tools' => $tools, 'closing' => $closing];

                foreach (array_shift($this->rounds) ?? [] as $event) {
                    yield $event['type'] === 'content_block_delta' ? BetaRawContentBlockDeltaEvent::fromArray($event) : $event;
                }
            }
        };
    }

    public function test_claude_uses_a_tool_and_then_carries_on_with_the_answer(): void
    {
        $user = User::factory()->create();
        $case = $this->newCase($user);
        $tools = new WorkflowTools([$case->id => $case], $user);
        $requests = [];
        $claude = $this->scripted([
            $this->streamed([
                ['text' => 'I will add the notice.'],
                ['id' => 'toolu_1', 'name' => 'add_workflow_step', 'input' => ['case_id' => $case->id, 'name' => 'Terima Notis Tuntutan', 'before_step' => 13]],
                ['id' => 'toolu_2', 'name' => 'update_workflow_step', 'input' => ['case_id' => $case->id, 'step_id' => 99, 'name' => 'Nothing']],
            ], 'tool_use', 1000, 60),
            $this->streamed([['text' => 'The notice is in the workflow now.']], 'end_turn', 1100, 40),
        ], $requests);

        $pieces = [];
        $reply = $claude->answer('System.', [['role' => 'user', 'content' => 'Add the notice.']], function (string $piece) use (&$pieces) {
            $pieces[] = $piece;
        }, null, $tools);

        // One answer, written across two requests.
        $this->assertSame("I will add the notice.\n\nThe notice is in the workflow now.", $reply->text);
        $this->assertSame($reply->text, implode('', $pieces));
        $this->assertSame('end_turn', $reply->stopReason);
        $this->assertSame([2100, 100], [$reply->inputTokens, $reply->outputTokens]);
        $this->assertSame(1140, $reply->contextTokens);
        // Opus 5.6 at US$4 and US$20 for a million tokens: 2,100 in and 100 out.
        $this->assertSame(0.0104, $reply->costUsd);

        $this->assertContains('Terima Notis Tuntutan', $this->names($case->fresh()->flow));
        $this->assertCount(1, $tools->changes()[0]['lines']);

        // The second request carries Claude's own turn back, then what each call did.
        $this->assertCount(2, $requests);
        $this->assertSame(['add_workflow_step', 'update_workflow_step', 'delete_workflow_step'], array_column($requests[0]['tools'], 'name'));
        $wire = MessageCreateParams::parseRequest(ClaudeAssistant::request('System.', $requests[1]['sent'], false, $requests[1]['tools']), null)[0];
        $this->assertSame(['user', 'assistant', 'user'], array_column($wire['messages'], 'role'));
        $this->assertSame(['text', 'tool_use', 'tool_use'], array_column($wire['messages'][1]['content'], 'type'));
        $this->assertSame('toolu_1', $wire['messages'][1]['content'][1]['id']);
        $this->assertSame(['case_id' => $case->id, 'name' => 'Terima Notis Tuntutan', 'before_step' => 13], $wire['messages'][1]['content'][1]['input']);
        $results = $wire['messages'][2]['content'];
        $this->assertSame(['tool_result', 'toolu_1', false], [$results[0]['type'], $results[0]['tool_use_id'], $results[0]['is_error']]);
        $this->assertStringContainsString('Added the step “Terima Notis Tuntutan”', $results[0]['content']);
        $this->assertSame(['toolu_2', true], [$results[1]['tool_use_id'], $results[1]['is_error']]);
        $this->assertSame('add_workflow_step', $wire['tools'][0]['name']);
        $this->assertSame(['case_id', 'name'], $wire['tools'][0]['input_schema']['required']);
        $this->assertArrayNotHasKey('tool_choice', $wire);
    }

    public function test_claude_is_told_to_finish_in_words_after_too_many_rounds_of_tool_calls(): void
    {
        $user = User::factory()->create();
        $case = $this->newCase($user);
        $tools = new WorkflowTools([$case->id => $case], $user);
        $requests = [];
        $rounds = [];
        for ($i = 1; $i <= 24; $i++) {
            $rounds[] = $this->streamed([['id' => 'toolu_'.$i, 'name' => 'add_workflow_step', 'input' => ['case_id' => $case->id, 'name' => 'Step '.$i]]], 'tool_use', 100, 10);
        }
        $rounds[] = $this->streamed([['text' => 'I added twenty-three steps and stopped there.']], 'end_turn', 100, 10);
        $claude = $this->scripted($rounds, $requests);

        $reply = $claude->answer('System.', [['role' => 'user', 'content' => 'Add many steps.']], fn () => null, null, $tools);

        $this->assertSame('I added twenty-three steps and stopped there.', $reply->text);
        $this->assertCount(25, $requests);
        $this->assertSame([false, true], [$requests[23]['closing'], $requests[24]['closing']]);
        // The twenty-fourth call was not carried out, and Claude was told so.
        $this->assertCount(23, $tools->changes()[0]['lines']);
        $last = end($requests[24]['sent'])['content'][0];
        $this->assertTrue($last['isError']);
        $this->assertStringContainsString('No more tools can be used in this answer', $last['content']);
        $this->assertSame(['type' => 'none'], ClaudeAssistant::request('System.', $requests[24]['sent'], false, $requests[24]['tools'], true)['toolChoice']);
    }

    public function test_a_chat_is_measured_by_what_claude_held_not_by_what_several_requests_added_up_to(): void
    {
        $user = User::factory()->create();
        $chat = Chat::create(['user_id' => $user->id, 'title' => 'Long']);
        $chat->messages()->create(['role' => 'user', 'content' => 'Q']);
        $answer = $chat->messages()->create(['role' => 'assistant', 'content' => 'A', 'input_tokens' => 900000, 'output_tokens' => 5000, 'context_tokens' => 120000]);

        $this->assertFalse($chat->isLong(Firm::archiveAfter()));

        $answer->update(['context_tokens' => null]);
        $this->assertTrue($chat->isLong(Firm::archiveAfter()));
    }
}
