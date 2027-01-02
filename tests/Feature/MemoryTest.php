<?php

namespace Tests\Feature;

use Anthropic\Beta\Messages\BetaRawContentBlockDeltaEvent;
use Anthropic\Client;
use App\Assistant\Assistant;
use App\Assistant\ClaudeAssistant;
use App\Assistant\FakeAssistant;
use App\Assistant\FileTools;
use App\Assistant\GuideTools;
use App\Assistant\LawTools;
use App\Assistant\NoteTools;
use App\Assistant\Reply;
use App\Assistant\SystemPrompt;
use App\Assistant\Tools;
use App\Models\Chat;
use App\Models\ChatFile;
use App\Models\ChatMessage;
use App\Models\FirmSetting;
use App\Models\Guide;
use App\Models\Law;
use App\Models\LegalCase;
use App\Models\User;
use App\Support\CaseNoteRefused;
use App\Support\CaseNotes;
use App\Support\Firm;
use App\Support\LawLibrary;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The memories the assistant works from: the law library, the notes of each case, the firm's drafting guides,
 * and opening case files only when a question needs them.
 */
class MemoryTest extends TestCase
{
    use RefreshDatabase;

    /** What the stand-in assistant was given, and what its tool calls answered. */
    private array $seen = [];

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->dir = storage_path('framework/testing/laws-'.uniqid());
        File::ensureDirectoryExists($this->dir);
        config(['assistant.laws_dir' => $this->dir]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    /** Writes an invented law into the folder the library is filled from. */
    private function lawFile(string $slug, array $meta, array $sections): void
    {
        file_put_contents($this->dir.'/'.$slug.'.json.gz', gzencode(json_encode($meta + [
            'slug' => $slug, 'kind' => 'Act', 'unit' => 'section', 'language' => 'en', 'edition' => 'Sample edition',
            'source' => 'Sample source', 'source_file' => 'sample.pdf', 'fetched_on' => '2027-01-01',
            'sections' => array_map(fn (array $s) => ['n' => $s[0], 'h' => $s[1], 'part' => $s[3] ?? 'Part I: Preliminary', 'page' => 1, 'text' => $s[2]], $sections),
        ])));
    }

    private function sampleLibrary(): void
    {
        $this->lawFile('sample-sales-act-2020', ['title' => 'Sample Sales Act 2020', 'number' => 'Act 9001', 'as_at' => '2024-03-01'], [
            ['1', 'Short title', '1. This Act may be cited as the Sample Sales Act 2020.'],
            ['2', 'Interpretation', '2. In this Act, "buyer" means a person who buys or agrees to buy goods.'],
            ['7', 'Time for delivery', "7. (1) The seller shall deliver the goods within thirty days of the contract.\n(2) A buyer may refuse goods delivered late.", 'Part II: Delivery'],
            ['7A', 'Late delivery charge', '7A. A seller who delivers late shall pay the buyer a late delivery charge.', 'Part II: Delivery'],
        ]);
        $this->lawFile('sabah-sample-land-ordinance', ['title' => 'Sample Land Ordinance', 'number' => 'Cap. 900', 'kind' => 'Ordinance', 'place' => 'Sabah', 'as_at' => '2012-04-01', 'as_at_text' => 'April 2012'], [
            ['1', 'Short title', '1. This Ordinance may be cited as the Sample Land Ordinance.'],
            ['5', 'Native title', '5. Native title to land is recorded by the Collector.'],
        ]);
        LawLibrary::import();
    }

    private function newCase(User $user, string $name = 'Sale of the house'): LegalCase
    {
        $id = $this->actingAs($user)->postJson('/cases', ['name' => $name, 'client' => 'Sample Client Sdn Bhd'])->assertCreated()->json('id');

        foreach (['Notice of demand.txt' => 'Pay RM 12,000 within 14 days.', 'Writ.txt' => 'The writ, filed 3 December 2026.'] as $file => $content) {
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
                $this->seen = ['system' => $system, 'messages' => $messages, 'tools' => $tools, 'results' => []];

                foreach ($tools ? $this->calls : [] as [$name, $input]) {
                    $this->seen['results'][] = $tools->run($name, $input);
                }
                $tools?->settled();
                $onText($this->text);

                return new Reply($this->text, 'end_turn', 'claude-opus-5-6', 100, 20);
            }
        });
    }

    private function events(string $body): array
    {
        $events = [];

        foreach (array_filter(explode("\n\n", $body)) as $block) {
            preg_match('/^event: (.+)\ndata: (.+)$/s', $block, $m);
            $events[] = ['event' => $m[1], 'data' => json_decode($m[2], true)];
        }

        return $events;
    }

    private function ai(array $values): void
    {
        Firm::save('ai', $values);
    }

    /* ---------- The law library ---------- */

    public function test_the_library_is_filled_from_the_law_files_and_kept_in_step_with_them(): void
    {
        $this->sampleLibrary();

        $this->assertSame(2, Law::count());
        $act = Law::where('slug', 'sample-sales-act-2020')->firstOrFail();
        $this->assertSame(['Federal', 4, 'Sample Sales Act 2020 (Act 9001)', 'text as at 1 March 2024'], [$act->place, $act->pieces, $act->label(), $act->asAt()]);
        $ord = Law::where('slug', 'sabah-sample-land-ordinance')->firstOrFail();
        // A source that gives a month and no day is quoted as it stands.
        $this->assertSame(['Sabah', 'Sample Land Ordinance (Sabah Cap. 900)', 'text as at April 2012'], [$ord->place, $ord->label(), $ord->asAt()]);

        // Nothing changed: nothing is read again. A changed file replaces its law, a file that is gone takes its law along.
        $this->assertSame(['added' => 0, 'updated' => 0, 'same' => 2, 'removed' => 0], array_intersect_key(LawLibrary::import(), array_flip(['added', 'updated', 'same', 'removed'])));
        $this->lawFile('sample-sales-act-2020', ['title' => 'Sample Sales Act 2020', 'number' => 'Act 9001', 'as_at' => '2026-06-01'], [['1', 'Short title', '1. This Act may be cited as the Sample Sales Act 2020.']]);
        unlink($this->dir.'/sabah-sample-land-ordinance.json.gz');
        $count = LawLibrary::import();
        $this->assertSame([1, 1], [$count['updated'], $count['removed']]);
        $this->assertSame([1, 1], [Law::count(), Law::firstOrFail()->sections()->count()]);
    }

    public function test_a_law_is_found_by_its_names_and_a_provision_by_the_ways_lawyers_write_it(): void
    {
        $this->sampleLibrary();

        foreach (['sample-sales-act-2020', 'Sample Sales Act 2020', 'sample sales act', 'Act 9001'] as $name) {
            $this->assertSame('sample-sales-act-2020', LawLibrary::find($name)?->slug, $name);
        }
        $this->assertSame('sabah-sample-land-ordinance', LawLibrary::find('Sample Land Ordinance')?->slug);
        $this->assertNull(LawLibrary::find('Imaginary Act 1999'));

        $act = LawLibrary::find('Act 9001');
        foreach (['7' => '7', 's 7' => '7', 'section 7(1)' => '7', 's. 7A' => '7A', 'seksyen 7a' => '7A'] as $asked => $number) {
            $this->assertSame([$number], LawLibrary::provisions($act, $asked)->pluck('number')->all(), $asked);
        }
        $this->assertCount(0, LawLibrary::provisions($act, 's 99'));
    }

    public function test_the_text_is_searched_and_the_best_provision_comes_first(): void
    {
        $this->sampleLibrary();

        $hits = LawLibrary::search('late delivery charge');
        $this->assertSame('7A', $hits[0]['section']->number);
        $this->assertStringContainsString('late delivery charge', $hits[0]['snippet']);

        // Within one place only.
        $this->assertSame(['sabah-sample-land-ordinance'], array_values(array_unique(array_map(fn ($h) => $h['law']->slug, LawLibrary::search('short title cited', null, 8, 'Sabah')))));
        $this->assertSame([], LawLibrary::search('zebra crossing'));

        $catalogue = LawLibrary::catalogue();
        $this->assertStringContainsString('Federal laws: Sample Sales Act 2020 (Act 9001, as at 1 Mar 2024)', $catalogue);
        $this->assertStringContainsString('Sample Land Ordinance (Cap. 900, as at April 2012)', $catalogue);
    }

    public function test_the_assistant_searches_and_reads_the_library_and_the_answer_keeps_what_it_read(): void
    {
        $this->sampleLibrary();
        $this->actingAs(User::factory()->create());
        $this->assistant([
            ['search_law', ['query' => 'time for delivery of goods']],
            ['read_law', ['law' => 'Sample Sales Act 2020', 'provisions' => ['s 7(1)', 's 99']]],
            ['read_law', ['law' => 'Imaginary Act', 'provisions' => ['1']]],
        ], 'The seller has thirty days.');

        $events = $this->events($this->postJson('/chats/ask', ['text' => 'How long does a seller have to deliver?'])->assertOk()->streamedContent());

        [$found, $read, $missing] = $this->seen['results'];
        $this->assertStringContainsString('law "sample-sales-act-2020", provision "7"', $found['text']);
        $this->assertFalse($read['error']);
        $this->assertStringContainsString('The seller shall deliver the goods within thirty days', $read['text']);
        $this->assertStringContainsString('text as at 1 March 2024', $read['text']);
        $this->assertStringContainsString('s 99', $read['text']);
        $this->assertTrue($missing['error']);

        // The screen hears of each search and reading, and the answer keeps the provisions that were read.
        $lines = array_column(array_column(array_filter($events, fn ($e) => $e['event'] === 'library'), 'data'), 'line');
        $this->assertCount(2, $lines);
        $this->assertStringContainsString('Reading the Sample Sales Act 2020', $lines[1]);
        $done = collect($events)->firstWhere('event', 'done')['data'];
        $this->assertSame([['law' => 'sample-sales-act-2020', 'number' => '7', 'cite' => 's 7']], array_map(fn ($r) => array_intersect_key($r, array_flip(['law', 'number', 'cite'])), $done['library']));
        $this->assertSame($done['library'], ChatMessage::where('role', 'assistant')->firstOrFail()->library);

        // The instructions describe the library, and stop describing it when the firm turns it off.
        $this->assertStringContainsString("# The firm's law library", $this->seen['system']);
        $this->assertStringContainsString('Sample Sales Act 2020 (Act 9001, as at 1 Mar 2024)', $this->seen['system']);
        $this->ai(['library' => false]);
        $this->postJson('/chats/ask', ['text' => 'And a buyer?'])->assertOk()->streamedContent();
        $this->assertStringNotContainsString("# The firm's law library", $this->seen['system']);
        $this->assertNotContains('search_law', array_column($this->seen['tools']?->definitions() ?? [], 'name'));
    }

    public function test_people_look_through_the_library_and_a_manager_updates_it(): void
    {
        $this->lawFile('sample-sales-act-2020', ['title' => 'Sample Sales Act 2020', 'number' => 'Act 9001', 'as_at' => '2024-03-01'], [['1', 'Short title', '1. This Act may be cited as the Sample Sales Act 2020.'], ['2', 'Interpretation', '2. In this Act, "buyer" means a person who buys goods.']]);
        $staff = User::factory()->create(['role' => 'staff']);

        $this->actingAs($staff)->getJson('/laws')->assertOk()->assertJson(['laws' => [], 'files' => 1]);
        $this->postJson('/laws/import')->assertForbidden();

        $this->actingAs(User::factory()->create(['role' => 'admin']))->postJson('/laws/import')->assertOk()->assertJsonPath('count.added', 1)->assertJsonPath('laws.0.slug', 'sample-sales-act-2020');

        $this->actingAs($staff);
        $this->getJson('/laws/sample-sales-act-2020')->assertOk()->assertJsonPath('label', 'Sample Sales Act 2020 (Act 9001)')->assertJsonPath('provisions.1.cite', 's 2');
        $this->getJson('/laws/sample-sales-act-2020/provision?n=2')->assertOk()->assertJsonPath('before', '1')->assertJsonPath('after', null)
            ->assertJsonPath('text', '2. In this Act, "buyer" means a person who buys goods.');
        $this->getJson('/laws/sample-sales-act-2020/provision?n=44')->assertNotFound();
        $this->getJson('/laws/search?q=buyer')->assertOk()->assertJsonPath('0.number', '2');
    }

    /* ---------- Case notes ---------- */

    public function test_notes_are_kept_by_topic_and_refuse_what_does_not_fit(): void
    {
        $made = CaseNotes::put(null, null, 'facts', '  The deposit was   paid on 2 May 2026. ', 'person', 'Sample Lawyer');
        $this->assertSame([1, 'The deposit was paid on 2 May 2026.'], [$made['id'], $made['notes'][0]['text']]);

        $changed = CaseNotes::put($made['notes'], 1, 'dates', null, 'assistant', 'The assistant');
        $this->assertSame(['dates', 'assistant', 'The deposit was paid on 2 May 2026.'], [$changed['notes'][0]['topic'], $changed['notes'][0]['by'], $changed['notes'][0]['text']]);
        $this->assertNotSame(CaseNotes::mark($made['notes']), CaseNotes::mark($changed['notes']));
        $this->assertSame([], CaseNotes::drop($changed['notes'], 1)['notes']);

        foreach ([[null, 'weather', 'Sunny.'], [null, 'facts', ' '], [null, 'facts', str_repeat('a', CaseNotes::TEXT_MAX + 1)], [9, null, 'No such note.'], [null, 'facts', 'the deposit was paid on 2 may 2026.']] as [$id, $topic, $text]) {
            try {
                CaseNotes::put($made['notes'], $id, $topic, $text, 'person', 'Sample Lawyer');
                $this->fail('Should have been refused: '.$text);
            } catch (CaseNoteRefused) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_people_write_change_and_delete_the_notes_of_a_case(): void
    {
        $user = User::factory()->create(['name' => 'Sample Lawyer']);
        $case = $this->newCase($user);

        $this->postJson('/cases/'.$case->id.'/notes', ['topic' => 'position', 'text' => 'The client wants to settle below RM 10,000.'])->assertOk()
            ->assertJsonPath('notes.0.who', 'Sample Lawyer')->assertJsonPath('notes.0.by', 'person');
        $this->postJson('/cases/'.$case->id.'/notes', ['topic' => 'position', 'text' => ''])->assertStatus(422);
        $this->postJson('/cases/'.$case->id.'/notes', ['topic' => 'weather', 'text' => 'Sunny.'])->assertStatus(422);
        $this->putJson('/cases/'.$case->id.'/notes/1', ['text' => 'The client will settle at RM 9,000.'])->assertOk()->assertJsonPath('notes.0.text', 'The client will settle at RM 9,000.');

        // The case screen gets the notes, and so does the assistant, with the case details.
        $this->assertSame('The client will settle at RM 9,000.', $this->getJson('/cases')->json('cases.0.notes.0.text'));
        $this->assertStringContainsString('[note 1] Position and strategy (written by Sample Lawyer, '.now()->toDateString().'): The client will settle at RM 9,000.', $case->fresh()->brief());

        // Saving the rest of the case from the screen leaves the notes alone.
        $this->putJson('/cases/'.$case->id, ['name' => 'Sale of the house', 'client' => 'Another Client'])->assertOk();
        $this->assertCount(1, $case->fresh()->notes);

        $this->deleteJson('/cases/'.$case->id.'/notes/1')->assertOk()->assertJsonPath('notes', []);
        $this->deleteJson('/cases/'.$case->id.'/notes/1')->assertStatus(422);

        // Someone who may not open the case cannot touch its notes.
        FirmSetting::updateOrCreate(['key' => 'security'], ['value' => ['caseaccess' => 'members'] + Firm::group('security')]);
        app()->forgetInstance('firm.settings');
        $this->actingAs(User::factory()->create(['role' => 'staff']))->postJson('/cases/'.$case->id.'/notes', ['topic' => 'facts', 'text' => 'Not mine.'])->assertNotFound();
    }

    public function test_the_assistant_notes_a_case_and_the_notes_can_be_undone(): void
    {
        $user = User::factory()->create();
        $case = $this->newCase($user);
        $this->assistant([
            ['save_case_note', ['case_id' => $case->id, 'topic' => 'dates', 'text' => 'Writ filed on 3 December 2026.']],
            ['save_case_note', ['case_id' => $case->id, 'topic' => 'facts', 'text' => 'The demand is for RM 12,000.']],
            ['save_case_note', ['case_id' => 999, 'topic' => 'facts', 'text' => 'Another case.']],
        ]);

        $events = $this->events($this->postJson('/chats/ask', ['text' => 'Understand the case.', 'case_ids' => [$case->id]])->assertOk()->streamedContent());

        $this->assertSame([false, false, true], array_column($this->seen['results'], 'error'));
        $this->assertSame(['Writ filed on 3 December 2026.', 'The demand is for RM 12,000.'], array_column($case->fresh()->notes, 'text'));
        $this->assertSame('assistant', $case->fresh()->notes[0]['by']);
        $sent = collect($events)->first(fn ($e) => $e['event'] === 'notes' && isset($e['data']['cases']))['data']['cases'];
        $this->assertCount(2, $sent[0]['notes']);

        $done = collect($events)->firstWhere('event', 'done')['data'];
        $this->assertSame(['notes', $case->id, false], [$done['changes'][0]['kind'], $done['changes'][0]['case'], $done['changes'][0]['undone']]);
        $this->assertCount(2, $done['changes'][0]['lines']);
        $this->assertArrayNotHasKey('before', $done['changes'][0]);

        // Undone in one go, as long as nobody has changed the notes since.
        $chat = Chat::firstOrFail();
        $question = ChatMessage::where('role', 'user')->firstOrFail();
        $this->postJson('/chats/'.$chat->id.'/turns/'.$question->id.'/undo', ['case' => $case->id, 'kind' => 'notes'])->assertOk()->assertJsonPath('changes.0.undone', true);
        $this->assertSame([], $case->fresh()->notes ?? []);
        $this->postJson('/chats/'.$chat->id.'/turns/'.$question->id.'/undo', ['case' => $case->id, 'kind' => 'notes'])->assertStatus(422);
    }

    public function test_notes_are_not_undone_over_a_later_change_and_a_later_chat_starts_from_them(): void
    {
        $user = User::factory()->create();
        $case = $this->newCase($user);
        $this->assistant([['save_case_note', ['case_id' => $case->id, 'topic' => 'facts', 'text' => 'The demand is for RM 12,000.']]]);
        $this->postJson('/chats/ask', ['text' => 'Understand the case.', 'case_ids' => [$case->id]])->assertOk()->streamedContent();

        $this->postJson('/cases/'.$case->id.'/notes', ['topic' => 'open', 'text' => 'Find the sale agreement.'])->assertOk();
        $this->postJson('/chats/'.Chat::firstOrFail()->id.'/turns/'.ChatMessage::where('role', 'user')->firstOrFail()->id.'/undo', ['case' => $case->id])
            ->assertStatus(422)->assertJsonPath('errors.changes.0', 'The notes of “Sale of the house” have been changed since this answer, so the answer’s notes cannot be undone in one go. Change the notes on the Case screen instead.');
        $this->assertCount(2, $case->fresh()->notes);

        // A new chat about the case is told the notes.
        $this->assistant([]);
        $this->postJson('/chats/ask', ['text' => 'What is still open?', 'case_ids' => [$case->id]])->assertOk()->streamedContent();
        $told = $this->seen['messages'][0]['context'];
        $this->assertStringContainsString('[note 1] Facts (noted by the assistant, '.now()->toDateString().'): The demand is for RM 12,000.', $told);
        $this->assertStringContainsString('[note 2] Open points', $told);

        // With the setting off the assistant reads the notes and cannot write them.
        $this->ai(['casenotes' => false]);
        $this->postJson('/chats/ask', ['text' => 'And now?', 'case_ids' => [$case->id]])->assertOk()->streamedContent();
        $this->assertNotContains('save_case_note', array_column($this->seen['tools']->definitions(), 'name'));
        $this->assertStringContainsString('You cannot change them', $this->seen['system']);
    }

    /* ---------- The firm's drafting guides ---------- */

    public function test_the_guides_that_come_with_the_application_are_there_and_the_assistant_reads_them(): void
    {
        $this->assertGreaterThanOrEqual(10, Guide::count());
        $nod = Guide::where('key', 'nod')->firstOrFail();
        $this->assertSame([null, 'Notice of demand (letter of demand)'], [$nod->checked_by, $nod->title]);
        $this->assertStringStartsWith('The client wants something from the other side before suing', $nod->use_when);
        $this->assertStringStartsWith('## Before drafting', $nod->body);
        foreach (Guide::all() as $guide) {
            $this->assertLessThan(120, mb_strlen($guide->title), $guide->key);
            $this->assertLessThan(400, mb_strlen($guide->use_when), $guide->key);
            $this->assertGreaterThan(500, mb_strlen($guide->body), $guide->key);
        }

        $system = SystemPrompt::text();
        $this->assertStringContainsString("# The firm's drafting guides", $system);
        $this->assertStringContainsString('- nod: '.$nod->title, $system);

        $tools = new GuideTools;
        $lines = [];
        $tools->listen(function (array $e) use (&$lines) { $lines[] = $e['line']; });
        $read = $tools->run('read_drafting_guide', ['guide' => 'nod']);
        $this->assertFalse($read['error']);
        $this->assertStringContainsString($nod->body, $read['text']);
        $this->assertStringContainsString('nobody at the firm has checked it yet', $read['text']);
        $this->assertSame(['Reading the firm’s guide: '.$nod->title], $lines);
        $this->assertTrue($tools->run('read_drafting_guide', ['guide' => 'love letter'])['error']);

        $this->ai(['guides' => false]);
        $this->assertStringNotContainsString("# The firm's drafting guides", SystemPrompt::text());
    }

    public function test_everyone_reads_the_guides_and_the_managers_correct_them(): void
    {
        $staff = User::factory()->create(['role' => 'staff']);
        $admin = User::factory()->create(['role' => 'admin', 'name' => 'Sample Partner']);
        $nod = Guide::where('key', 'nod')->firstOrFail();

        $this->actingAs($staff)->getJson('/guides')->assertOk()->assertJsonPath('0.checkedBy', null);
        $this->putJson('/guides/'.$nod->id, ['title' => 'Mine', 'body' => 'Mine.'])->assertForbidden();
        $this->postJson('/guides', ['title' => 'Mine', 'body' => 'Mine.'])->assertForbidden();
        $this->deleteJson('/guides/'.$nod->id)->assertForbidden();

        // Saving a guide is what marks it as checked by the firm.
        $this->actingAs($admin)->putJson('/guides/'.$nod->id, ['title' => 'Notice of demand', 'when' => 'Before suing for a debt.', 'body' => 'Always give 14 days.'])
            ->assertOk()->assertJsonPath('checkedBy', 'Sample Partner')->assertJsonPath('key', 'nod');
        $read = (new GuideTools)->run('read_drafting_guide', ['guide' => 'nod'])['text'];
        $this->assertStringContainsString('checked by Sample Partner', $read);
        $this->assertStringContainsString('Always give 14 days.', $read);

        $this->postJson('/guides', ['title' => 'Letter of undertaking', 'body' => 'State who undertakes what, and by when.'])->assertCreated()->assertJsonPath('key', 'letter-of-undertaking');
        $this->postJson('/guides', ['title' => 'Letter of undertaking', 'body' => 'A second one.'])->assertCreated()->assertJsonPath('key', 'letter-of-undertaking-2');
        $this->postJson('/guides', ['title' => '', 'body' => ''])->assertStatus(422);
        $this->deleteJson('/guides/'.$nod->id)->assertOk();
        $this->assertNull(Guide::where('key', 'nod')->first());
    }

    /* ---------- Opening case files only when needed ---------- */

    public function test_with_files_opened_as_needed_a_described_file_stays_closed_until_the_assistant_opens_it(): void
    {
        $this->ai(['lean' => true]);
        $user = User::factory()->create();
        $case = $this->newCase($user);
        [$demand, $writ] = $case->files()->reorder('id')->get()->all();

        // The first chat gets every file, since none has a description, and is asked to describe them.
        $this->assistant([['describe_case_files', ['files' => [
            ['file_id' => $demand->id, 'description' => 'Notice of demand for RM 12,000, payable within 14 days.'],
            ['file_id' => $writ->id, 'description' => 'Writ filed on 3 December 2026.'],
            ['file_id' => 999, 'description' => 'Not in this case.'],
        ]]]]);
        $this->postJson('/chats/ask', ['text' => 'Understand the case.', 'case_ids' => [$case->id]])->assertOk()->streamedContent();
        $this->assertCount(2, $this->seen['messages'][0]['files']);
        $this->assertStringContainsString('open and have no description yet, for describe_case_files: [file '.$demand->id.'] Notice of demand.txt; [file '.$writ->id.'] Writ.txt', $this->seen['messages'][0]['context']);
        $this->assertStringContainsString('1 could not be saved', $this->seen['results'][0]['text']);
        $this->assertSame('Writ filed on 3 December 2026.', $writ->fresh()->digest);
        $this->assertStringContainsString('# Opening case files as needed', $this->seen['system']);

        // A later chat gets the descriptions and no file, then opens the one it needs.
        $this->assistant([['open_case_file', ['file_id' => $writ->id]], ['open_case_file', ['file_id' => $writ->id]], ['open_case_file', ['file_id' => 999]]]);
        $events = $this->events($this->postJson('/chats/ask', ['text' => 'When was the writ filed?', 'case_ids' => [$case->id]])->assertOk()->streamedContent());
        $this->assertSame([], $this->seen['messages'][0]['files']);
        $this->assertStringContainsString('[file '.$writ->id.'] Writ.txt (text): Writ filed on 3 December 2026.', $this->seen['messages'][0]['context']);

        [$opened, $again, $missing] = $this->seen['results'];
        $this->assertFalse($opened['error']);
        $this->assertStringContainsString('The writ, filed 3 December 2026.', $opened['blocks'][0]['text']);
        $this->assertStringContainsString('already open', $again['text']);
        $this->assertArrayNotHasKey('blocks', $again);
        $this->assertTrue($missing['error']);
        $this->assertSame(['Opening “Writ.txt”'], array_column(array_column(array_filter($events, fn ($e) => $e['event'] === 'files'), 'data'), 'line'));

        // The opened file is now one of the question's files, and the chat still knows its case.
        $question = ChatMessage::where('role', 'user')->latest('id')->firstOrFail();
        $this->assertSame(['Writ.txt'], $question->files()->pluck('name')->all());
        $this->assertSame(['Writ.txt'], array_column(collect($events)->firstWhere('event', 'done')['data']['files'], 'name'));
        $this->assertSame([$case->id], $question->chat->caseIds());

        // The next question in that chat has the opened file in its history and the other still closed.
        $this->assistant([]);
        $this->postJson('/chats/ask', ['text' => 'And the demand?', 'chat_id' => $question->chat_id])->assertOk()->streamedContent();
        $this->assertSame(['Writ.txt'], array_map(fn (ChatFile $f) => $f->name, $this->seen['messages'][0]['files']));
        $this->assertSame([], end($this->seen['messages'])['files']);
        $this->assertContains('open_case_file', array_column($this->seen['tools']->definitions(), 'name'));
    }

    public function test_without_that_setting_every_file_of_the_folder_goes_to_the_assistant(): void
    {
        $user = User::factory()->create();
        $case = $this->newCase($user);
        $case->files()->update(['digest' => 'Described earlier.']);
        $this->assistant([]);

        $this->postJson('/chats/ask', ['text' => 'Understand the case.', 'case_ids' => [$case->id]])->assertOk()->streamedContent();

        $this->assertCount(2, $this->seen['messages'][0]['files']);
        $this->assertStringNotContainsString('not open in this chat', $this->seen['messages'][0]['context']);
        $this->assertNotContains('describe_case_files', array_column($this->seen['tools']->definitions(), 'name'));
        $this->assertStringNotContainsString('# Opening case files as needed', $this->seen['system']);
    }

    public function test_a_document_added_to_the_folder_after_the_chat_began_is_listed_and_can_be_opened(): void
    {
        $user = User::factory()->create();
        $case = $this->newCase($user);
        $this->assistant([]);
        $this->postJson('/chats/ask', ['text' => 'Understand the case.', 'case_ids' => [$case->id]])->assertOk()->streamedContent();
        $chat = Chat::where('user_id', $user->id)->firstOrFail();

        // The lawyer puts a new document in the folder, then asks about it in the same chat without bringing it in.
        $this->post('/cases/'.$case->id.'/files', ['file' => UploadedFile::fake()->createWithContent('Defence.txt', 'The defendant denies owing RM 12,000.')], ['Accept' => 'application/json'])->assertCreated();
        $defence = ChatFile::where('name', 'Defence.txt')->firstOrFail();

        $this->assistant([['open_case_file', ['file_id' => $defence->id]], ['describe_case_files', ['files' => [['file_id' => $defence->id, 'description' => 'A defence.']]]]]);
        $events = $this->events($this->postJson('/chats/ask', ['text' => 'Check the defence I added to the folder.', 'chat_id' => $chat->id])->assertOk()->streamedContent());

        $asked = end($this->seen['messages']);
        $this->assertSame([], $asked['files']);
        $this->assertStringContainsString("not open in this chat. You have not read them. Open one with open_case_file when the question is about it or the answer needs it:\n[file ".$defence->id.'] Defence.txt (text)', $asked['context']);
        $this->assertStringNotContainsString('No description yet', $asked['context']);
        $this->assertStringNotContainsString('describe_case_files', $asked['context']);

        [$opened, $described] = $this->seen['results'];
        $this->assertFalse($opened['error']);
        $this->assertStringContainsString('The defendant denies owing RM 12,000.', $opened['blocks'][0]['text']);
        $this->assertTrue($described['error']);
        $this->assertNull($defence->fresh()->digest);
        $this->assertSame(['Opening “Defence.txt”'], array_column(array_column(array_filter($events, fn ($e) => $e['event'] === 'files'), 'data'), 'line'));

        // From then on the document is one of the chat's files, and is no longer listed as closed.
        $this->assistant([]);
        $this->postJson('/chats/ask', ['text' => 'And what must we file next?', 'chat_id' => $chat->id])->assertOk()->streamedContent();
        $this->assertContains('Defence.txt', array_map(fn (ChatFile $f) => $f->name, $this->seen['messages'][2]['files']));
        $this->assertArrayNotHasKey('context', end($this->seen['messages']));

        $this->assertStringContainsString('# Checking a document', $this->seen['system']);
        $this->assertStringContainsString('Never describe, compare or judge a document from its file name alone', $this->seen['system']);
    }

    /* ---------- Claude itself ---------- */

    public function test_a_document_a_tool_opened_follows_the_tool_results_to_claude(): void
    {
        $this->ai(['lean' => true]);
        $user = User::factory()->create();
        $case = $this->newCase($user);
        $writ = $case->files()->where('name', 'Writ.txt')->firstOrFail();
        $chat = Chat::create(['user_id' => $user->id, 'title' => 'Sample']);
        $question = $chat->messages()->create(['role' => 'user', 'content' => 'When was the writ filed?']);
        $tools = new FileTools([$case->id => $case], $chat, $question);

        config(['assistant.key' => 'test-key', 'assistant.thinking_titles' => false]);
        $requests = [];
        $rounds = [
            $this->streamed([['id' => 'toolu_1', 'name' => 'open_case_file', 'input' => ['file_id' => $writ->id]]], 'tool_use'),
            $this->streamed([['text' => 'On 3 December 2026.']], 'end_turn'),
        ];
        $claude = new class($rounds, $requests) extends ClaudeAssistant
        {
            public function __construct(private array $rounds, private array &$requests) {}

            protected function stream(Client $client, string $system, array $sent, bool $titles, array $tools = [], bool $closing = false): iterable
            {
                $this->requests[] = ['sent' => $sent];

                foreach (array_shift($this->rounds) ?? [] as $event) {
                    yield $event['type'] === 'content_block_delta' ? BetaRawContentBlockDeltaEvent::fromArray($event) : $event;
                }
            }
        };

        $reply = $claude->answer('System.', [['role' => 'user', 'content' => 'When was the writ filed?']], fn () => null, null, $tools);

        $this->assertSame('On 3 December 2026.', $reply->text);
        $results = end($requests[1]['sent'])['content'];
        $this->assertSame(['tool_result', 'text'], array_column($results, 'type'));
        $this->assertStringContainsString('Opened "Writ.txt"', $results[0]['content']);
        $this->assertStringContainsString("Attached file: Writ.txt\n\nThe writ, filed 3 December 2026.", $results[1]['text']);
    }

    private function streamed(array $blocks, string $stop): array
    {
        $events = [['type' => 'message_start', 'message' => ['id' => 'msg_test', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-6', 'content' => [],
            'stop_reason' => null, 'stop_sequence' => null, 'usage' => ['input_tokens' => 100, 'output_tokens' => 1, 'cache_read_input_tokens' => 0, 'cache_creation_input_tokens' => 0]]]];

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

        $events[] = ['type' => 'message_delta', 'delta' => ['stop_reason' => $stop, 'stop_sequence' => null], 'usage' => ['output_tokens' => 10]];
        $events[] = ['type' => 'message_stop'];

        return $events;
    }

    /* ---------- The sample assistant ---------- */

    public function test_the_sample_assistant_shows_the_memories_at_work(): void
    {
        $this->sampleLibrary();
        $user = User::factory()->create();
        $case = $this->newCase($user);
        $this->app->instance(Assistant::class, new FakeAssistant);

        $events = $this->events($this->postJson('/chats/ask', ['text' => 'Note this, then draft a demand under the section on late delivery charge.', 'case_ids' => [$case->id]])->assertOk()->streamedContent());

        $done = collect($events)->firstWhere('event', 'done')['data'];
        $this->assertSame('notes', $done['changes'][0]['kind']);
        $this->assertSame('sample-sales-act-2020', $done['library'][0]['law']);
        $this->assertCount(1, $case->fresh()->notes);
        $this->assertStringContainsString('Drafting guide:', $done['answer']);
    }
}
