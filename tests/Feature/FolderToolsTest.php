<?php

namespace Tests\Feature;

use App\Assistant\Assistant;
use App\Assistant\FolderTools;
use App\Assistant\Reply;
use App\Assistant\SystemPrompt;
use App\Assistant\Tools;
use App\Models\Chat;
use App\Models\ChatFile;
use App\Models\LegalCase;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The assistant tidying a case folder from a chat: which files it finds to be the same, which it may take out,
 * what the person sees, and putting the files back.
 */
class FolderToolsTest extends TestCase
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
     * A case whose folder holds the same affidavit three times, twice under one name, a Word version of it,
     * and a writ that is there once. Returns the case and the file ids by the order they were added.
     *
     * @return array{0: LegalCase, 1: list<int>}
     */
    private function newCase(User $user): array
    {
        $id = $this->actingAs($user)->postJson('/cases', ['name' => 'Sample claim', 'client' => 'Sample Client Sdn Bhd'])->assertCreated()->json('id');
        $ids = [];

        foreach ([['Affidavit reply.txt', 'The affidavit, as filed.'], ['Affidavit reply.txt', 'The affidavit, as filed.'], ['AFFIDAVIT REPLY (copy).txt', 'The affidavit, as filed.'],
            ['Affidavit reply.md', 'The affidavit, in Word.'], ['Writ.txt', 'The writ, which is there once.']] as [$name, $content]) {
            $ids[] = $this->post('/cases/'.$id.'/files', ['file' => UploadedFile::fake()->createWithContent($name, $content)], ['Accept' => 'application/json'])->assertCreated()->json('id');
        }

        return [LegalCase::findOrFail($id), $ids];
    }

    private function tools(LegalCase $case, User $user): FolderTools
    {
        return new FolderTools([$case->id => $case], $user);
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

    public function test_the_files_that_are_the_same_byte_for_byte_are_found(): void
    {
        $user = User::factory()->create();
        [$case, $f] = $this->newCase($user);

        $text = $this->tools($case, $user)->run('compare_case_files', ['case_id' => $case->id])['text'];

        $this->assertStringContainsString('[file '.$f[0].'] Affidavit reply.txt. 1 KB. Added ', $text);
        $this->assertStringContainsString('[file '.$f[4].'] Writ.txt.', $text);
        // The three copies are one set, whatever they are called. The Word version and the writ are not in it.
        $this->assertStringContainsString("Identical in content, byte for byte. Of each line one file is enough:\n- [file ".$f[0].'] Affidavit reply.txt = [file '.$f[1].'] Affidavit reply.txt = [file '.$f[2].'] AFFIDAVIT REPLY (copy).txt', $text);
        $this->assertSame(1, substr_count($text, "\n- [file "));

        // A folder with nothing twice says so.
        ChatFile::whereKey([$f[1], $f[2]])->get()->each->deleteWithContents();
        $this->assertStringContainsString('No two files are identical byte for byte.', $this->tools($case, $user)->run('compare_case_files', ['case_id' => $case->id])['text']);

        // Only a case of the chat can be looked at.
        $this->assertTrue($this->tools($case, $user)->run('compare_case_files', ['case_id' => $case->id + 1])['error']);
    }

    public function test_an_extra_copy_is_taken_out_and_kept_so_it_can_be_put_back(): void
    {
        $user = User::factory()->create();
        [$case, $f] = $this->newCase($user);
        $tools = $this->tools($case, $user);

        $result = $tools->run('remove_case_files', ['case_id' => $case->id, 'file_ids' => [$f[1], $f[2]]]);

        $this->assertFalse($result['error'], $result['text']);
        $this->assertSame('Removed “Affidavit reply.txt” (1 KB), identical to “Affidavit reply.txt”, which stays. Removed “AFFIDAVIT REPLY (copy).txt” (1 KB), identical to “Affidavit reply.txt”, which stays. '
            .'The folder now holds 3 files. What was removed is kept for 30 days, and the lawyer can put it back with Undo under your answer.', $result['text']);
        $this->assertSame([$f[0], $f[3], $f[4]], $case->files()->reorder('id')->pluck('id')->all());

        // The file is out of the folder but still on the server.
        $gone = ChatFile::findOrFail($f[1]);
        $this->assertSame([null, $case->id], [$gone->legal_case_id, $gone->removed_from]);
        $this->assertNotNull($gone->removed_at);
        Storage::disk('local')->assertExists($gone->path);

        $this->assertSame([['case' => $case->id, 'kind' => 'files', 'name' => 'Sample claim', 'lines' => [
            'Removed “Affidavit reply.txt” (1 KB), identical to “Affidavit reply.txt”, which stays',
            'Removed “AFFIDAVIT REPLY (copy).txt” (1 KB), identical to “Affidavit reply.txt”, which stays',
        ], 'before' => null, 'after' => '', 'files' => [$f[1], $f[2]], 'undone' => false]], $tools->changes());
        $this->assertDatabaseHas('activity_logs', ['action' => 'The assistant removed a file from a case folder', 'detail' => 'Sample claim: Affidavit reply.txt', 'user_id' => $user->id]);

        // After the days it is kept, it goes for good. One still inside that time stays.
        ChatFile::whereKey($f[1])->update(['removed_at' => now()->subDays(ChatFile::KEEP_DAYS + 1)]);
        ChatFile::purgeRemoved();
        $this->assertNull(ChatFile::find($f[1]));
        Storage::disk('local')->assertMissing($gone->path);
        $this->assertNotNull(ChatFile::find($f[2]));
    }

    public function test_a_file_that_is_not_an_extra_copy_stays_unless_the_lawyer_named_it(): void
    {
        $user = User::factory()->create();
        [$case, $f] = $this->newCase($user);
        $tools = $this->tools($case, $user);

        $refused = function (array $input, string $why) use ($tools, $case): void {
            $result = $tools->run('remove_case_files', ['case_id' => $case->id] + $input);
            $this->assertTrue($result['error'], $result['text']);
            $this->assertStringContainsString($why, $result['text']);
        };

        // Every copy of a document at once would remove the document; so would a file that is there once.
        $refused(['file_ids' => [$f[0], $f[1], $f[2]]], '“Affidavit reply.txt” (file '.$f[0].') has no identical copy that stays in the folder');
        $refused(['file_ids' => [$f[3]]], 'has no identical copy that stays in the folder');
        $refused(['file_ids' => [$f[1], $f[4]]], '“Writ.txt” (file '.$f[4].') has no identical copy that stays');
        $refused(['file_ids' => []], 'file_ids is a list of 1 to 50 file ids');
        $refused(['file_ids' => [9999]], 'No file with the id 9999 is in the folder of this case');
        $refused(['file_ids' => [$f[1]], 'reason' => 'tidy'], 'Unknown field: reason');
        // Nothing went while a call was refused, not even the file that could have gone.
        $this->assertSame(5, $case->files()->count());

        // A file a bundle uses stays, and so does the only file of the name a workflow step is linked to.
        $case->update(['bundles' => [['id' => 1, 'type' => 'own', 'vol' => 'Jilid 1', 'rows' => [['id' => 1, 'fileId' => $f[2], 'file' => 'AFFIDAVIT REPLY (copy).txt']]]],
            'flow' => ['tpl' => 'Sample workflow', 'steps' => [['id' => 1, 'name' => 'Failkan afidavit', 'file' => 'Writ.txt, AFFIDAVIT REPLY (copy).txt']]]]);
        $refused(['file_ids' => [$f[2]]], 'is a document of a bundle of this case');
        $case->update(['bundles' => []]);
        $refused(['file_ids' => [$f[2]]], 'is linked to the workflow step “Failkan afidavit”');
        // Of two files with the same name one can go: the step still finds the other.
        $case->update(['flow' => ['tpl' => 'Sample workflow', 'steps' => [['id' => 1, 'name' => 'Failkan afidavit', 'file' => 'Affidavit reply.txt']]]]);
        $this->assertFalse($tools->run('remove_case_files', ['case_id' => $case->id, 'file_ids' => [$f[1]]])['error']);

        // The Word version goes only on the lawyer's own word.
        $named = $tools->run('remove_case_files', ['case_id' => $case->id, 'file_ids' => [$f[3]], 'lawyer_named_these' => true]);
        $this->assertFalse($named['error'], $named['text']);
        $this->assertStringStartsWith('Removed “Affidavit reply.md” (1 KB), at the lawyer’s request. The folder now holds 3 files.', $named['text']);

        // A person who may not open the case cannot tidy it.
        \App\Models\FirmSetting::updateOrCreate(['key' => 'security'], ['value' => array_merge(\App\Support\Firm::group('security'), ['caseaccess' => 'members'])]);
        app()->forgetInstance('firm.settings');
        $outsider = User::factory()->create(['role' => 'lawyer']);
        $this->assertTrue((new FolderTools([$case->id => $case], $outsider))->run('compare_case_files', ['case_id' => $case->id])['error']);
    }

    public function test_an_answer_shows_what_it_removed_and_the_files_can_be_put_back(): void
    {
        $user = User::factory()->create();
        [$case, $f] = $this->newCase($user);
        $this->assistant([
            ['compare_case_files', ['case_id' => $case->id]],
            ['remove_case_files', ['case_id' => $case->id, 'file_ids' => [$f[1], $f[2]]]],
        ]);

        $events = $this->events($this->post('/chats/ask', ['text' => 'Remove the duplicates from this folder.', 'case_ids' => [$case->id]])->assertOk()->streamedContent());

        $this->assertContains('compare_case_files', $this->seen['tools']);
        $this->assertContains('remove_case_files', $this->seen['tools']);
        $this->assertSame([false, false], array_column($this->seen['results'], 'error'));

        // The screen hears of each file as it goes, then gets the case with the files that are left.
        $lines = array_values(array_filter($events, fn ($e) => $e['event'] === 'folder' && isset($e['data']['line'])));
        $this->assertSame('Removed “Affidavit reply.txt” (1 KB), identical to “Affidavit reply.txt”, which stays', $lines[0]['data']['line']);
        $sent = collect($events)->first(fn ($e) => $e['event'] === 'folder' && isset($e['data']['cases']));
        $this->assertEqualsCanonicalizing([$f[0], $f[3], $f[4]], array_column($sent['data']['cases'][0]['files'], 'id'));

        $changes = end($events)['data']['changes'];
        $this->assertSame([['case' => $case->id, 'kind' => 'files', 'name' => 'Sample claim', 'lines' => [
            'Removed “Affidavit reply.txt” (1 KB), identical to “Affidavit reply.txt”, which stays',
            'Removed “AFFIDAVIT REPLY (copy).txt” (1 KB), identical to “Affidavit reply.txt”, which stays',
        ], 'undone' => false]], $changes);

        $chat = Chat::firstOrFail();
        $undo = '/chats/'.$chat->id.'/turns/'.$chat->messages()->where('role', 'user')->firstOrFail()->id.'/undo';

        // Deleting the chat does not delete what can still be put back.
        $undone = $this->postJson($undo, ['case' => $case->id, 'kind' => 'files'])->assertOk();
        $this->assertTrue($undone->json('changes.0.undone'));
        $this->assertEqualsCanonicalizing($f, array_column($undone->json('cases.0.files'), 'id'));
        $this->assertSame(5, $case->files()->count());
        $this->assertSame([null, null], [ChatFile::findOrFail($f[1])->removed_from, ChatFile::findOrFail($f[1])->removed_at]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'Undid the assistant’s removal of files', 'detail' => 'Sample claim: 2 files']);
        $this->postJson($undo, ['case' => $case->id, 'kind' => 'files'])->assertStatus(422)->assertJsonPath('errors.changes.0', 'These changes were already undone.');

        // A chat about no case has no folder to tidy.
        $this->post('/chats/ask', ['text' => 'What is the limitation period for contract?'])->assertOk()->streamedContent();
        $this->assertNotContains('remove_case_files', $this->seen['tools']);

        $prompt = SystemPrompt::text();
        $this->assertStringContainsString('# The files of a case folder', $prompt);
        $this->assertStringContainsString('compare_case_files and remove_case_files', $prompt);
    }

    public function test_files_that_are_no_longer_kept_cannot_be_put_back(): void
    {
        $user = User::factory()->create();
        [$case, $f] = $this->newCase($user);
        $this->assistant([['remove_case_files', ['case_id' => $case->id, 'file_ids' => [$f[1]]]]]);
        $this->post('/chats/ask', ['text' => 'Remove the duplicates from this folder.', 'case_ids' => [$case->id]])->assertOk()->streamedContent();

        ChatFile::whereKey($f[1])->update(['removed_at' => now()->subDays(ChatFile::KEEP_DAYS + 1)]);
        ChatFile::purgeRemoved();

        $chat = Chat::firstOrFail();
        $this->postJson('/chats/'.$chat->id.'/turns/'.$chat->messages()->where('role', 'user')->firstOrFail()->id.'/undo', ['case' => $case->id, 'kind' => 'files'])->assertStatus(422)
            ->assertJsonPath('errors.changes.0', 'The files removed from “Sample claim” are no longer kept, so they cannot be put back. Upload them to the case folder again.');
        $this->assertSame(4, $case->files()->count());
    }
}
