<?php

namespace Tests\Feature;

use App\Assistant\Assistant;
use App\Assistant\Reply;
use App\Models\Chat;
use App\Models\ChatFile;
use App\Models\FirmSetting;
use App\Models\LegalCase;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CasesTest extends TestCase
{
    use RefreshDatabase;

    private array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function user(): User
    {
        return User::factory()->create();
    }

    private function assistant(): void
    {
        $this->app->instance(Assistant::class, new class($this->sent) implements Assistant
        {
            public function __construct(private array &$sent) {}

            public function answer(string $system, array $messages, callable $onText, ?callable $onProgress = null, ?\App\Assistant\Tools $tools = null): Reply
            {
                $this->sent = $messages;

                return new Reply('Answer.', 'end_turn');
            }
        });
    }

    private function pdf(int $pages = 1): string
    {
        $kids = '';
        for ($i = 0; $i < $pages; $i++) {
            $kids .= ($i + 3)." 0 obj << /Type /Page /Parent 2 0 R >> endobj\n";
        }

        return "%PDF-1.4\n1 0 obj << /Type /Catalog /Pages 2 0 R >> endobj\n2 0 obj << /Type /Pages /Count ".$pages." >> endobj\n".$kids."trailer << /Root 1 0 R >>\n%%EOF";
    }

    private function newCase(User $user, string $name = 'Unpaid invoices claim'): int
    {
        return $this->actingAs($user)->postJson('/cases', ['name' => $name, 'client' => 'Sample Client Sdn Bhd'])->assertCreated()->json('id');
    }

    private function addFile(User $user, int $case, string $name, string $content)
    {
        return $this->actingAs($user)->post('/cases/'.$case.'/files', ['file' => UploadedFile::fake()->createWithContent($name, $content)], ['Accept' => 'application/json']);
    }

    /** The names of the files the assistant was sent with one message. */
    private function sentNames(int $message): array
    {
        return collect($this->sent[$message]['files'] ?? [])->map(fn ($f) => $f->name)->values()->all();
    }

    public function test_a_visitor_cannot_see_or_change_cases(): void
    {
        $this->get('/cases')->assertRedirect('/login');
        $this->postJson('/cases', ['name' => 'X'])->assertUnauthorized();
        $this->putJson('/settings/firm/templates', ['value' => '[]'])->assertUnauthorized();
    }

    public function test_a_case_is_registered_and_everyone_in_the_firm_sees_it(): void
    {
        $id = $this->newCase($this->user());

        $this->actingAs($this->user())->getJson('/cases')->assertOk()
            ->assertJsonPath('cases.0.id', $id)
            ->assertJsonPath('cases.0.name', 'Unpaid invoices claim')
            ->assertJsonPath('cases.0.client', 'Sample Client Sdn Bhd')
            ->assertJsonPath('cases.0.flow', null)
            ->assertJsonPath('cases.0.bundles', [])
            ->assertJsonPath('cases.0.files', []);

        $this->assertDatabaseHas('activity_logs', ['action' => 'Registered a case']);
    }

    public function test_a_case_needs_a_name(): void
    {
        $this->actingAs($this->user())->postJson('/cases', ['client' => 'Someone'])->assertStatus(422)->assertJsonValidationErrors('name');
    }

    public function test_the_workflow_and_bundles_come_back_exactly_as_they_were_saved(): void
    {
        $user = $this->user();
        $id = $this->newCase($user);

        $flow = ['tpl' => 101, 'role' => '', 'side' => 'applicant', 'started' => '2026-12-01T02:00:00.000Z', 'judgment' => null, 'added' => [],
            'steps' => [['id' => 7, 'name' => 'File the claim', 'guide' => '', 'days' => 14, 'outcomes' => [], 'done' => null, 'skipped' => false, 'file' => '']]];
        $bundles = [['id' => 1, 'type' => 'idb', 'vol' => '', 'court' => '', 'start' => 1, 'generated' => null,
            'rows' => [['id' => 3, 'fileId' => 9, 'file' => 'a.pdf', 'desc' => '', 'date' => '2026-11-30', 'part' => 'A', 'pages' => 4, 'checked' => true]]]];

        $this->putJson('/cases/'.$id, ['number' => 'BA-22NCvC-1-01/2027', 'flow' => json_encode($flow), 'bundles' => json_encode($bundles)])->assertOk();

        $this->getJson('/cases')->assertOk()
            ->assertJsonPath('cases.0.name', 'Unpaid invoices claim')
            ->assertJsonPath('cases.0.number', 'BA-22NCvC-1-01/2027')
            ->assertJsonPath('cases.0.flow', $flow)
            ->assertJsonPath('cases.0.bundles', $bundles);

        // Taking the workflow away again, and leaving the bundles alone.
        $this->putJson('/cases/'.$id, ['flow' => 'null'])->assertOk();
        $this->getJson('/cases')->assertJsonPath('cases.0.flow', null)->assertJsonPath('cases.0.bundles', $bundles);

        $this->putJson('/cases/'.$id, ['flow' => '{not json'])->assertStatus(422);
        $this->putJson('/cases/'.$id, ['bundles' => json_encode(['x' => str_repeat('a', 1024 * 1024)])])->assertStatus(422);
    }

    public function test_the_firm_settings_are_saved_and_come_back(): void
    {
        $user = User::factory()->admin()->create();

        $this->actingAs($user)->getJson('/cases')->assertOk()->assertJsonPath('settings', []);

        $templates = [['id' => 101, 'name' => 'Civil claim', 'desc' => '', 'active' => true, 'steps' => [['id' => 1, 'name' => 'File', 'outcomes' => []]]]];
        $this->putJson('/settings/firm/templates', ['value' => json_encode($templates)])->assertOk();
        $this->putJson('/settings/firm/workdays', ['value' => json_encode(['weekend' => 'fri', 'holidays' => ['2027-01-01']])])->assertOk();
        $this->putJson('/settings/firm/other', ['value' => '[]'])->assertNotFound();

        $this->actingAs($this->user())->getJson('/cases')
            ->assertJsonPath('settings.templates', $templates)
            ->assertJsonPath('settings.workdays.weekend', 'fri')
            ->assertJsonPath('settings.workdays.holidays', ['2027-01-01']);

        // Deleting every template is a saved choice too: it comes back as an empty list, not as "never saved".
        $this->putJson('/settings/firm/templates', ['value' => '[]'])->assertForbidden();
        $this->actingAs($user)->putJson('/settings/firm/templates', ['value' => '[]'])->assertOk();
        $this->assertSame([], FirmSetting::everything()['templates']);
    }

    public function test_a_file_goes_into_the_case_folder_and_anyone_in_the_firm_can_open_it(): void
    {
        $user = $this->user();
        $id = $this->newCase($user);

        $file = $this->addFile($user, $id, 'Statement of claim.pdf', $this->pdf(3))->assertCreated()
            ->assertJsonPath('name', 'Statement of claim.pdf')->assertJsonPath('kind', 'pdf')->assertJsonPath('pages', 3)->json('id');

        $kept = ChatFile::find($file);
        $this->assertSame($id, $kept->legal_case_id);
        $this->assertStringStartsWith('case-files/'.$id.'/', $kept->path);
        Storage::disk('local')->assertExists($kept->path);

        $other = $this->user();
        $this->actingAs($other)->getJson('/cases')->assertJsonPath('cases.0.files.0.id', $file)->assertJsonPath('cases.0.files.0.pages', 3);
        $this->actingAs($other)->get('/chats/files/'.$file)->assertOk();

        // A case file is not taken back the way an unsent chat upload is, and is not swept away overnight.
        $this->actingAs($other)->deleteJson('/chats/files/'.$file)->assertStatus(409);
        $kept->forceFill(['created_at' => now()->subDays(3)])->save();
        $this->artisan('files:prune');
        $this->assertNotNull(ChatFile::find($file));
    }

    public function test_a_file_the_folder_cannot_take_is_refused_with_the_reason(): void
    {
        $user = $this->user();
        $id = $this->newCase($user);

        $this->addFile($user, $id, 'old.doc', 'x')->assertStatus(422)->assertJsonValidationErrors('file');
        $this->addFile($user, $id, 'broken.pdf', 'not a pdf')->assertStatus(422)->assertJsonValidationErrors('file');
        $this->assertSame(0, ChatFile::count());
        $this->addFile($user, 999, 'a.pdf', $this->pdf())->assertNotFound();
    }

    public function test_a_folder_file_can_be_deleted_and_a_chat_keeps_the_one_it_used(): void
    {
        $user = $this->user();
        $this->assistant();
        $id = $this->newCase($user);
        $used = $this->addFile($user, $id, 'used.txt', 'The contract was signed in March.')->json('id');
        $spare = $this->addFile($user, $id, 'spare.txt', 'Nothing here.')->json('id');

        $this->actingAs($user)->postJson('/chats/ask', ['text' => 'When was it signed?', 'file_ids' => [$used]])->assertOk()->streamedContent();

        $path = ChatFile::find($spare)->path;
        $this->deleteJson('/cases/'.$id.'/files/'.$spare)->assertOk();
        $this->assertNull(ChatFile::find($spare));
        Storage::disk('local')->assertMissing($path);

        $this->deleteJson('/cases/'.$id.'/files/'.$used)->assertOk();
        $this->assertNull(ChatFile::find($used)->legal_case_id);
        Storage::disk('local')->assertExists(ChatFile::find($used)->path);
        $this->getJson('/cases')->assertJsonPath('cases.0.files', []);

        // A file of another case is not reachable through this one.
        $second = $this->newCase($user, 'Second case');
        $theirs = $this->addFile($user, $second, 'b.txt', 'B')->json('id');
        $this->deleteJson('/cases/'.$id.'/files/'.$theirs)->assertNotFound();
    }

    public function test_deleting_a_case_deletes_its_folder(): void
    {
        $user = $this->user();
        $id = $this->newCase($user);
        $file = $this->addFile($user, $id, 'a.txt', 'A')->json('id');
        $path = ChatFile::find($file)->path;

        $this->actingAs($this->user())->deleteJson('/cases/'.$id)->assertOk();

        $this->assertSame(0, LegalCase::count());
        $this->assertNull(ChatFile::find($file));
        Storage::disk('local')->assertMissing($path);
        $this->assertDatabaseHas('activity_logs', ['action' => 'Deleted a case']);
    }

    public function test_a_case_folder_brought_into_a_chat_reaches_the_assistant_once(): void
    {
        $owner = $this->user();
        $this->assistant();
        $id = $this->newCase($owner);
        $this->addFile($owner, $id, 'claim.txt', 'The claim is for RM 50,000.');
        $this->addFile($owner, $id, 'defence.txt', 'The defence denies the debt.');

        // Someone else in the firm asks about the folder.
        $asker = $this->user();
        $body = $this->actingAs($asker)->postJson('/chats/ask', ['text' => 'Summarise the case.', 'case_ids' => [$id]])->assertOk()->streamedContent();

        $this->assertSame(['claim.txt', 'defence.txt'], $this->sentNames(0));
        $this->assertStringContainsString('"folder":"Unpaid invoices claim"', $body);

        $chat = Chat::where('user_id', $asker->id)->firstOrFail();
        $this->getJson('/chats/'.$chat->id)->assertJsonPath('turns.0.files.0.folder', 'Unpaid invoices claim')->assertJsonPath('turns.0.files.1.name', 'defence.txt');

        // A follow-up with the same folder: the two files are already in the chat, only the new one is added.
        $this->addFile($owner, $id, 'reply.txt', 'The reply joins issue.');
        $this->actingAs($asker)->postJson('/chats/ask', ['text' => 'And the reply?', 'chat_id' => $chat->id, 'case_ids' => [$id]])->assertOk()->streamedContent();

        $this->assertSame(['claim.txt', 'defence.txt'], $this->sentNames(0));
        $this->assertSame(['reply.txt'], $this->sentNames(2));
        $this->assertSame(3, ChatFile::has('messages')->count());

        // The case is deleted later: the chat keeps its files, and the person who asked can still open them.
        $this->actingAs($owner)->deleteJson('/cases/'.$id)->assertOk();
        $kept = ChatFile::has('messages')->firstOrFail();
        $this->assertNull($kept->legal_case_id);
        $this->actingAs($asker)->get('/chats/files/'.$kept->id)->assertOk();
        $this->actingAs($asker)->deleteJson('/chats/files/'.$kept->id)->assertNotFound();
        $this->actingAs($this->user())->get('/chats/files/'.$kept->id)->assertNotFound();
    }

    public function test_only_the_files_ticked_in_a_folder_reach_the_assistant(): void
    {
        $user = $this->user();
        $this->assistant();
        $id = $this->newCase($user);
        $claim = $this->addFile($user, $id, 'claim.txt', 'The claim is for RM 50,000.')->json('id');
        $this->addFile($user, $id, 'defence.txt', 'The defence denies the debt.');
        $reply = $this->addFile($user, $id, 'reply.txt', 'The reply joins issue.')->json('id');

        // A file of another case cannot be slipped in with this folder.
        $other = $this->newCase($user, 'Tenancy dispute');
        $lease = $this->addFile($user, $other, 'lease.txt', 'The lease runs for three years.')->json('id');

        $this->postJson('/chats/ask', ['text' => 'What is claimed?', 'case_ids' => [$id], 'case_files' => [$id => [$claim, $lease]]])->assertOk()->streamedContent();

        $this->assertSame(['claim.txt'], $this->sentNames(0));
        $this->assertStringContainsString('brought only these documents into the chat with this question: claim.txt.', $this->sent[0]['context']);

        // A second file of the folder is brought later: the first is already in the chat.
        $chat = Chat::where('user_id', $user->id)->firstOrFail();
        $this->postJson('/chats/ask', ['text' => 'And the reply?', 'chat_id' => $chat->id, 'case_ids' => [$id], 'case_files' => [$id => [$claim, $reply]]])->assertOk()->streamedContent();

        $this->assertSame(['reply.txt'], $this->sentNames(2));
        $this->assertStringContainsString('this question: reply.txt.', $this->sent[2]['context']);

        // The whole folder afterwards brings what is left, and nothing is said about a choice.
        $this->postJson('/chats/ask', ['text' => 'And the defence?', 'chat_id' => $chat->id, 'case_ids' => [$id]])->assertOk()->streamedContent();

        $this->assertSame(['defence.txt'], $this->sentNames(4));
        $this->assertStringNotContainsString('brought only these documents', (string) ($this->sent[4]['context'] ?? ''));

        $this->postJson('/chats/ask', ['text' => 'Q', 'case_ids' => [$id], 'case_files' => [$id => ['x']]])->assertStatus(422);
    }

    public function test_the_case_details_go_to_the_assistant_with_the_folder(): void
    {
        $user = $this->user();
        $this->assistant();
        $id = $this->newCase($user, 'Sale of the house');
        $this->addFile($user, $id, 'notice.txt', 'Notice of demand.');

        $flow = ['tpl' => 'Litigasi Sivil - Defendan', 'role' => 'Defendan', 'side' => 'respondent', 'started' => '2026-12-31T02:00:00.000Z', 'judgment' => null, 'added' => [],
            'steps' => [
                ['id' => 1, 'name' => 'Conflict check', 'done' => '2026-12-31T03:00:00.000Z', 'skipped' => false, 'outcomes' => []],
                ['id' => 2, 'name' => 'Not needed', 'done' => null, 'skipped' => true, 'outcomes' => []],
                ['id' => 3, 'name' => 'File the defence', 'done' => null, 'skipped' => false, 'outcomes' => []],
            ]];
        $this->postJson('/cases/'.$id, ['_method' => 'PUT', 'number' => 'KCH-22NCvC-1/1-2027', 'flow' => json_encode($flow)])->assertOk();

        $this->postJson('/chats/ask', ['text' => 'Understand the case.', 'case_ids' => [$id]])->assertOk()->streamedContent();

        $told = $this->sent[0]['context'];
        $this->assertStringContainsString('The firm acts for: Sample Client Sdn Bhd', $told);
        $this->assertStringContainsString("The client's role in this matter: Defendan, the side that answers the claim", $told);
        $this->assertStringContainsString('Workflow the case follows: Litigasi Sivil - Defendan', $told);
        $this->assertStringContainsString('Case number: KCH-22NCvC-1/1-2027', $told);
        $this->assertStringContainsString('1 step marked done so far. Last step marked done: Conflict check. First step not yet done: File the defence.', $told);

        // Claude gets the details first, then the files, then the question.
        $blocks = \App\Assistant\ClaudeAssistant::content($this->sent[0]);
        $this->assertSame($told, $blocks[0]['text']);
        $this->assertStringContainsString('Attached file: notice.txt', $blocks[1]['text']);
        $this->assertSame('Understand the case.', $blocks[2]['text']);

        // The same folder again: nothing new to say. After the role changes, the new details are sent.
        $chat = Chat::firstOrFail();
        $this->postJson('/chats/ask', ['text' => 'Again.', 'chat_id' => $chat->id, 'case_ids' => [$id]])->assertOk()->streamedContent();
        $this->assertArrayNotHasKey('context', $this->sent[2]);

        $flow['role'] = 'Plaintif';
        $flow['side'] = 'applicant';
        $this->postJson('/cases/'.$id, ['flow' => json_encode($flow)], ['X-HTTP-Method-Override' => 'PUT'])->assertOk();
        $this->postJson('/chats/ask', ['text' => 'Now?', 'chat_id' => $chat->id, 'case_ids' => [$id]])->assertOk()->streamedContent();
        $this->assertArrayHasKey('context', $this->sent[0]);
        $this->assertStringContainsString("The client's role in this matter: Plaintif, the side that brings the claim", $this->sent[4]['context']);

        // A case with no workflow says only what is known.
        $bare = $this->newCase($user, 'Bare case');
        $this->assertStringNotContainsString('role', LegalCase::find($bare)->brief());
        $this->postJson('/cases/'.$bare, [], ['X-HTTP-Method-Override' => 'DELETE'])->assertOk();
        $this->assertNull(LegalCase::find($bare));
    }

    public function test_a_folder_that_is_gone_or_too_big_is_refused(): void
    {
        $user = $this->user();
        $this->assistant();
        $id = $this->newCase($user);
        $this->addFile($user, $id, 'long.pdf', $this->pdf(4));
        $this->addFile($user, $id, 'short.pdf', $this->pdf(2));

        $this->actingAs($user)->postJson('/chats/ask', ['text' => 'Q', 'case_ids' => [999]])->assertStatus(422)->assertJsonValidationErrors('text');

        config(['assistant.files.pdf_pages' => 5]);
        $this->postJson('/chats/ask', ['text' => 'Q', 'case_ids' => [$id]])->assertStatus(422)->assertJsonValidationErrors('text');

        config(['assistant.files.pdf_pages' => 600, 'assistant.files.folder_files' => 1]);
        $this->postJson('/chats/ask', ['text' => 'Q', 'case_ids' => [$id]])->assertStatus(422)->assertJsonValidationErrors('text');

        $this->assertSame(0, Chat::count());
    }
}
