<?php

namespace Tests\Feature;

use App\Assistant\Assistant;
use App\Assistant\Reply;
use App\Assistant\SystemPrompt;
use App\Assistant\TemplateTools;
use App\Assistant\Tools;
use App\Models\Chat;
use App\Models\FirmSetting;
use App\Models\User;
use App\Support\Templates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The assistant changing the firm's workflow templates from a chat: who may, what it may change,
 * what the person sees, and undoing it.
 */
class TemplateToolsTest extends TestCase
{
    use RefreshDatabase;

    /** What the stand-in assistant was given, and what its tool calls answered. */
    private array $seen = [];

    /** Two templates as the Settings screen saves them. */
    private function saved(): array
    {
        $step = fn (int $id, string $stage, string $name, array $more = []) => $more + [
            'id' => $id, 'stage' => $stage, 'name' => $name, 'guide' => '', 'months' => 0, 'days' => 0, 'workdays' => false, 'from' => 'start',
            'optional' => false, 'needFile' => false, 'attach' => '', 'docType' => '', 'outcomes' => [], 'judgment' => false, 'appeal' => false,
        ];

        return [
            ['id' => 1, 'active' => true, 'desc' => 'The client sues.', 'name' => 'Sample claim - Plaintif', 'section' => 'Civil', 'side' => 'applicant', 'role' => 'Plaintif', 'steps' => [
                $step(1, 'Pemfailan', 'Failkan writ'),
                $step(2, 'Penyerahan', 'Serah writ', ['outcomes' => [['name' => 'Hadir', 'opens' => [3], 'skips' => []]]]),
                $step(3, 'Pliding', 'Terima pembelaan', ['days' => 14, 'from' => 2, 'optional' => true]),
            ]],
            ['id' => 2, 'active' => false, 'desc' => '', 'name' => 'Sample appeal', 'section' => 'Any', 'side' => 'any', 'role' => '', 'steps' => [
                $step(4, 'Rayuan', 'Failkan notis rayuan', ['appeal' => true]),
            ]],
        ];
    }

    private function keep(): void
    {
        FirmSetting::create(['key' => 'templates', 'value' => $this->saved()]);
    }

    /** An assistant that makes the given tool calls, then answers. */
    private function assistant(array $calls): void
    {
        $this->app->instance(Assistant::class, new class($calls, $this->seen) implements Assistant
        {
            public function __construct(private array $calls, private array &$seen) {}

            public function answer(string $system, array $messages, callable $onText, ?callable $onProgress = null, ?Tools $tools = null): Reply
            {
                $this->seen = ['tools' => array_column($tools?->definitions() ?? [], 'name'), 'results' => []];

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

    private function tools(?User $user = null): TemplateTools
    {
        return new TemplateTools($user ?? User::factory()->admin()->create());
    }

    private function templates(): array
    {
        return FirmSetting::findOrFail('templates')->value;
    }

    /* ---------- Who is offered the tools ---------- */

    public function test_only_the_people_who_may_change_settings_are_offered_the_tools(): void
    {
        $this->keep();
        $this->assistant([['delete_workflow_template', ['template_id' => 1]]]);

        $this->actingAs(User::factory()->create())->postJson('/chats/ask', ['text' => 'Delete the first template.'])->assertOk()->streamedContent();

        $this->assertNotContains('save_workflow_template', $this->seen['tools']);
        $this->assertTrue($this->seen['results'][0]['error']);
        $this->assertSame($this->saved(), $this->templates());

        $this->actingAs(User::factory()->admin()->create())->postJson('/chats/ask', ['text' => 'List the templates.'])->assertOk()->streamedContent();
        foreach (['list_workflow_templates', 'read_workflow_template', 'save_workflow_template', 'delete_workflow_template', 'add_template_step', 'update_template_step', 'delete_template_step'] as $tool) {
            $this->assertContains($tool, $this->seen['tools']);
        }
    }

    public function test_someone_who_lost_the_right_during_a_chat_is_refused(): void
    {
        $this->keep();
        $user = User::factory()->admin()->create();
        $tools = $this->tools($user);
        $user->fresh()->update(['role' => 'staff']);

        $result = $tools->run('delete_workflow_template', ['template_id' => 1]);

        $this->assertTrue($result['error']);
        $this->assertSame($this->saved(), $this->templates());
    }

    public function test_templates_that_never_reached_the_server_are_not_guessed(): void
    {
        $result = $this->tools()->run('list_workflow_templates', []);

        $this->assertTrue($result['error']);
        $this->assertStringContainsString('reload', $result['text']);
        $this->assertNull(FirmSetting::find('templates'));
    }

    /* ---------- Reading ---------- */

    public function test_the_templates_are_listed_and_read_with_their_ids(): void
    {
        $this->keep();
        $tools = $this->tools();

        $list = $tools->run('list_workflow_templates', [])['text'];
        $this->assertStringContainsString('[template 1] Sample claim - Plaintif. Type of matter: Civil. Side: applicant (Plaintif). Active. 3 steps in the stages: Pemfailan; Penyerahan; Pliding. The client sues.', $list);
        $this->assertStringContainsString('[template 2] Sample appeal. Type of matter: Any. Side: any. Not active. 1 step', $list);
        $this->assertStringNotContainsString('Sample appeal', $tools->run('list_workflow_templates', ['only_active' => true])['text']);

        $one = $tools->run('read_workflow_template', ['template_id' => 1])['text'];
        $this->assertStringContainsString('[1] Pemfailan: Failkan writ. No time limit.', $one);
        $this->assertStringContainsString('[2] Penyerahan: Serah writ. No time limit. Outcomes: "Hadir" opens 3.', $one);
        $this->assertStringContainsString('[3] Pliding: Terima pembelaan. Time allowed: 14 days from step 2 being done. Optional.', $one);

        $this->assertTrue($tools->run('read_workflow_template', ['template_id' => 9])['error']);
        // Reading changes nothing and leaves nothing to undo.
        $this->assertSame([], $tools->changes());
        $this->assertSame($this->saved(), $this->templates());
    }

    /* ---------- Whole templates ---------- */

    public function test_a_template_is_added_with_steps_that_point_at_each_other_by_key(): void
    {
        $this->keep();
        $tools = $this->tools();

        $result = $tools->run('save_workflow_template', ['name' => 'Fitnah - Plaintif', 'description' => 'The client was defamed.', 'section' => 'Civil', 'side' => 'applicant', 'role' => 'Plaintif', 'steps' => [
            ['key' => 'nod', 'stage' => 'NOD', 'name' => 'Hantar NOD fitnah', 'document_needed' => 'Salinan NOD', 'document_type' => 'Correspondence',
                'outcomes' => [['name' => 'Tiada jawapan', 'opens' => ['writ']], ['name' => 'Selesai', 'skips' => ['writ']]]],
            ['name' => 'Nilai jawapan', 'deadline_days' => 14, 'deadline_after' => 'nod', 'guide' => 'Amalan firma.'],
            ['key' => 'writ', 'stage' => 'Pliding', 'name' => 'Failkan writ', 'optional' => true],
            ['name' => 'Notis rayuan', 'appeal_deadline' => true],
        ]]);

        $this->assertFalse($result['error']);
        $this->assertStringContainsString('Added the template “Fitnah - Plaintif” with 4 steps. Its template id is 101.', $result['text']);
        $this->assertStringContainsString('nod = 5, writ = 7', $result['text']);

        $t = $this->templates()[2];
        $this->assertEquals(['id' => 101, 'name' => 'Fitnah - Plaintif', 'desc' => 'The client was defamed.', 'section' => 'Civil', 'side' => 'applicant', 'role' => 'Plaintif', 'active' => true],
            array_diff_key($t, ['steps' => 1]));
        $this->assertSame([5, 6, 7, 8], array_column($t['steps'], 'id'));
        // A step with no stage belongs to the stage before it.
        $this->assertSame(['NOD', 'NOD', 'Pliding', 'Pliding'], array_column($t['steps'], 'stage'));
        $this->assertSame([['name' => 'Tiada jawapan', 'opens' => [7], 'skips' => []], ['name' => 'Selesai', 'opens' => [], 'skips' => [7]]], $t['steps'][0]['outcomes']);
        $this->assertTrue($t['steps'][0]['needFile']);
        $this->assertSame('Correspondence', $t['steps'][0]['docType']);
        $this->assertSame([14, 5], [$t['steps'][1]['days'], $t['steps'][1]['from']]);
        $this->assertTrue($t['steps'][3]['appeal']);
        // Every step has the fields the Settings screen expects.
        $this->assertSame(array_keys($this->saved()[0]['steps'][0]), array_keys($t['steps'][2]));
        // The templates that were there are untouched.
        $this->assertSame($this->saved(), array_slice($this->templates(), 0, 2));
        $this->assertDatabaseHas('activity_logs', ['type' => 'Settings', 'action' => 'The assistant changed the workflow templates', 'detail' => 'Added the template “Fitnah - Plaintif” with 4 steps']);
    }

    public function test_a_template_that_is_wrong_is_refused_whole(): void
    {
        $this->keep();
        $tools = $this->tools();

        foreach ([
            [['section' => 'Civil'], 'Give the template a name.'],
            [['name' => 'sample claim - plaintif'], 'already a template named'],
            [['name' => 'New', 'section' => 'Tax'], 'section must be one of'],
            [['name' => 'New', 'side' => 'plaintiff'], 'side must be one of'],
            [['name' => 'New', 'colour' => 'red'], 'does not take "colour"'],
            [['name' => 'New', 'steps' => [['stage' => 'A']]], 'Step 1 of steps: Give the step a name.'],
            [['name' => 'New', 'steps' => [['name' => 'A', 'deadline_after' => 'nowhere']]], 'names the key "nowhere"'],
            [['name' => 'New', 'steps' => [['name' => 'A', 'key' => 'a'], ['name' => 'B', 'key' => 'a']]], 'used by two steps'],
            [['name' => 'New', 'steps' => [['name' => 'A', 'outcomes' => [['name' => 'X', 'opens' => ['gone']]]]]], 'names the key "gone"'],
            [['name' => 'New', 'steps' => [['name' => 'A', 'deadline_days' => -1]]], 'deadline_days must be a whole number'],
            [['name' => 'New', 'steps' => [['name' => 'A', 'document_needed' => 'X', 'document_type' => 'Letter']]], 'document_type must be one of'],
            [['template_id' => 9, 'name' => 'New'], 'no template with the id 9'],
            [['template_id' => 1, 'name' => 'Sample claim - Plaintif'], 'Nothing was changed'],
        ] as [$input, $why]) {
            $result = $tools->run('save_workflow_template', $input);
            $this->assertTrue($result['error'], $why);
            $this->assertStringContainsString($why, $result['text']);
        }

        $this->assertSame($this->saved(), $this->templates());
        $this->assertSame([], $tools->changes());
    }

    public function test_a_template_is_changed_without_touching_what_was_not_sent(): void
    {
        $this->keep();
        $tools = $this->tools();

        $result = $tools->run('save_workflow_template', ['template_id' => 2, 'name' => 'Sample appeal - civil', 'active' => true]);
        $this->assertSame('Changed the template “Sample appeal - civil”: name, made active. Its template id is 2. Cases that have already started are not changed by this.', $result['text']);
        $this->assertSame($this->saved()[1]['steps'], $this->templates()[1]['steps']);
        $this->assertSame('Any', $this->templates()[1]['section']);

        // Sending steps replaces them all, with ids no other step has.
        $tools->run('save_workflow_template', ['template_id' => 2, 'steps' => [['stage' => 'Rayuan', 'name' => 'Notis rayuan'], ['name' => 'Rekod rayuan']]]);
        $this->assertSame([5, 6], array_column($this->templates()[1]['steps'], 'id'));
        $this->assertSame($this->saved()[0], $this->templates()[0]);

        $tools->run('delete_workflow_template', ['template_id' => 1]);
        $this->assertSame(['Sample appeal - civil'], array_column($this->templates(), 'name'));
        $this->assertSame([
            'Changed the template “Sample appeal - civil”: name, made active',
            'Changed the template “Sample appeal - civil”: all steps replaced (2 steps)',
            'Deleted the template “Sample claim - Plaintif”',
        ], $tools->changes()[0]['lines']);
    }

    /* ---------- Single steps ---------- */

    public function test_steps_of_a_template_are_added_changed_moved_and_deleted(): void
    {
        $this->keep();
        $tools = $this->tools();

        $added = $tools->run('add_template_step', ['template_id' => 1, 'name' => 'Failkan afidavit penyampaian', 'after_step' => 2, 'deadline_days' => 7, 'deadline_after_step' => 2]);
        $this->assertStringContainsString('Template “Sample claim - Plaintif”: added the step “Failkan afidavit penyampaian” to the stage “Penyerahan”. Its step id is 5.', $added['text']);
        $steps = $this->templates()[0]['steps'];
        $this->assertSame([1, 2, 5, 3], array_column($steps, 'id'));
        $this->assertSame(['Penyerahan', 7, 2], [$steps[2]['stage'], $steps[2]['days'], $steps[2]['from']]);

        // With no place named it goes to the end of its stage.
        $tools->run('add_template_step', ['template_id' => 1, 'name' => 'Semak bayaran fi', 'stage' => 'Pemfailan']);
        $this->assertSame([1, 6, 2, 5, 3], array_column($this->templates()[0]['steps'], 'id'));

        $tools->run('update_template_step', ['template_id' => 1, 'step_id' => 3, 'guide' => 'A. 18 k. 2.', 'deadline_days' => 0, 'deadline_months' => 1, 'deadline_after_step' => 0, 'optional' => false]);
        $step = $this->templates()[0]['steps'][4];
        $this->assertSame(['A. 18 k. 2.', 0, 1, 'start', false, 'Terima pembelaan'], [$step['guide'], $step['days'], $step['months'], $step['from'], $step['optional'], $step['name']]);

        $moved = $tools->run('update_template_step', ['template_id' => 1, 'step_id' => 6, 'before_step' => 3]);
        $this->assertStringContainsString('changed the step “Semak bayaran fi” and moved it', $moved['text']);
        $steps = $this->templates()[0]['steps'];
        $this->assertSame([1, 2, 5, 6, 3], array_column($steps, 'id'));
        $this->assertSame('Pliding', $steps[3]['stage']);

        // Deleting a step sets right the steps that pointed at it.
        $tools->run('delete_template_step', ['template_id' => 1, 'step_id' => 2]);
        $steps = $this->templates()[0]['steps'];
        $this->assertSame([1, 5, 6, 3], array_column($steps, 'id'));
        $this->assertSame('start', $steps[1]['from']);

        foreach ([
            ['add_template_step', ['template_id' => 1, 'name' => 'X', 'after_step' => 4], 'no step with the id 4'],
            ['add_template_step', ['template_id' => 1, 'name' => 'X', 'after_step' => 1, 'before_step' => 3], 'not both'],
            ['update_template_step', ['template_id' => 1, 'step_id' => 3, 'deadline_after_step' => 3], 'another step of this template'],
            ['update_template_step', ['template_id' => 1, 'step_id' => 3, 'outcomes' => [['name' => 'X', 'opens' => [4]]]], 'not another step of this template'],
            ['update_template_step', ['template_id' => 1, 'step_id' => 3, 'name' => 'Terima pembelaan'], 'Nothing was changed'],
            ['delete_template_step', ['template_id' => 1, 'step_id' => 2], 'no step with the id 2'],
        ] as [$tool, $input, $why]) {
            $result = $tools->run($tool, $input);
            $this->assertTrue($result['error'], $why);
            $this->assertStringContainsString($why, $result['text']);
        }

        // A step can carry the text of a document a case generates, with its line breaks kept.
        $tools->run('update_template_step', ['template_id' => 1, 'step_id' => 1, 'document_text' => "# SAMPLE LETTER\r\n\r\nTo {firm}, from {client}.\nIC: [          ]\n"]);
        $this->assertSame("# SAMPLE LETTER\n\nTo {firm}, from {client}.\nIC: [          ]", $this->templates()[0]['steps'][0]['form']);
        $this->assertStringContainsString('[1] Pemfailan: Failkan writ. No time limit. Generates a document (59 characters of text).', $tools->run('read_workflow_template', ['template_id' => 1])['text']);
        $refused = $tools->run('update_template_step', ['template_id' => 1, 'step_id' => 1, 'document_text' => 'Dear {client_ic}']);
        $this->assertTrue($refused['error']);
        $this->assertStringContainsString('{client_ic}, which a case cannot fill', $refused['text']);

        // The other template was never touched.
        $this->assertSame($this->saved()[1], $this->templates()[1]);
    }

    /* ---------- In a chat ---------- */

    public function test_an_answer_shows_what_it_changed_and_it_can_be_undone(): void
    {
        $this->keep();
        $admin = User::factory()->admin()->create();
        $this->assistant([
            ['save_workflow_template', ['name' => 'Fitnah - Defendan', 'section' => 'Civil', 'side' => 'respondent', 'steps' => [['stage' => 'NOD', 'name' => 'Rekod terima NOD']]]],
            ['delete_template_step', ['template_id' => 1, 'step_id' => 3]],
        ]);

        $events = $this->events($this->actingAs($admin)->postJson('/chats/ask', ['text' => 'Add a defamation template.'])->assertOk()->streamedContent());
        $sent = array_values(array_filter($events, fn ($e) => $e['event'] === 'templates'));

        $this->assertSame('Added the template “Fitnah - Defendan” with 1 step', $sent[0]['data']['line']);
        // Once the changes are complete the screen is sent the templates as they now stand.
        $this->assertSame($this->templates(), end($sent)['data']['templates']);
        $this->assertCount(3, $this->templates());

        $done = end($events)['data'];
        $this->assertSame([['case' => 0, 'kind' => 'templates', 'name' => 'Workflow templates', 'lines' => [
            'Added the template “Fitnah - Defendan” with 1 step', 'Template “Sample claim - Plaintif”: deleted the step “Terima pembelaan”',
        ], 'undone' => false]], $done['changes']);

        $chat = Chat::firstOrFail();
        $question = $chat->messages()->where('role', 'user')->firstOrFail();

        // Someone who may not change settings cannot undo it, even in a chat they could open.
        $undo = '/chats/'.$chat->id.'/turns/'.$question->id.'/undo';
        $admin->update(['role' => 'staff']);
        $this->actingAs($admin->fresh())->postJson($undo, ['case' => 0, 'kind' => 'templates'])->assertStatus(422);
        $this->assertCount(3, $this->templates());
        $admin->update(['role' => 'admin']);

        $undone = $this->actingAs($admin->fresh())->postJson($undo, ['case' => 0, 'kind' => 'templates'])->assertOk();
        $this->assertSame($this->saved(), $this->templates());
        $this->assertSame($this->saved(), $undone->json('templates'));
        $this->assertTrue($undone->json('changes.0.undone'));
        $this->assertDatabaseHas('activity_logs', ['type' => 'Settings', 'action' => 'Undid the assistant’s template changes']);

        // Once only.
        $this->postJson($undo, ['case' => 0, 'kind' => 'templates'])->assertStatus(422)->assertJsonValidationErrors('changes');
    }

    public function test_templates_changed_since_the_answer_are_not_put_back(): void
    {
        $this->keep();
        $admin = User::factory()->admin()->create();
        $this->assistant([['delete_workflow_template', ['template_id' => 2]]]);
        $this->actingAs($admin)->postJson('/chats/ask', ['text' => 'Delete the appeal template.'])->assertOk()->streamedContent();
        $chat = Chat::firstOrFail();
        $question = $chat->messages()->where('role', 'user')->firstOrFail();

        // Someone renames a template on the Settings screen afterwards.
        $now = $this->templates();
        $now[0]['name'] = 'Renamed on the screen';
        $this->putJson('/settings/firm/templates', ['value' => json_encode($now)])->assertOk();

        $this->postJson('/chats/'.$chat->id.'/turns/'.$question->id.'/undo', ['case' => 0, 'kind' => 'templates'])
            ->assertStatus(422)->assertJsonPath('errors.changes.0', 'The templates have been changed since this answer, so the answer’s changes cannot be undone in one go. Change the templates in Settings instead.');
        $this->assertSame($now, $this->templates());
    }

    public function test_the_assistant_is_told_how_to_work_with_templates(): void
    {
        $prompt = SystemPrompt::text();

        $this->assertStringContainsString("# The firm's workflow templates", $prompt);
        $this->assertStringContainsString('save_workflow_template', $prompt);
        $this->assertStringContainsString('does not change the cases that have already started', $prompt);
    }

    public function test_a_mark_tells_changed_templates_apart(): void
    {
        $changed = $this->saved();
        $changed[0]['steps'][0]['name'] = 'Failkan saman';

        $this->assertSame(Templates::mark($this->saved()), Templates::mark($this->saved()));
        $this->assertNotSame(Templates::mark($this->saved()), Templates::mark($changed));
    }
}
