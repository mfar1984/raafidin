<?php

namespace Tests\Feature;

use App\Assistant\Assistant;
use App\Assistant\AuthorityTools;
use App\Assistant\FakeAssistant;
use App\Assistant\Reply;
use App\Assistant\SystemPrompt;
use App\Assistant\Tools;
use App\Models\ActivityLog;
use App\Models\Authority;
use App\Models\ChatMessage;
use App\Models\User;
use App\Support\Firm;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The firm's case bank: the court decisions it relies on, who may change them, what counts as checked, and how
 * the assistant searches the bank and adds to it. Every case named here is invented.
 */
class CaseBankTest extends TestCase
{
    use RefreshDatabase;

    /** What the stand-in assistant was given, and what its tool calls answered. */
    private array $seen = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function sample(array $over = []): array
    {
        return $over + [
            'name' => 'Sample Builder Sdn Bhd v Sample Owner', 'citation' => '[2020] 1 SLR 100', 'court' => 'Sample Federal Court', 'year' => 2020,
            'issue' => 'Penalty clause: proof of loss for liquidated damages', 'holding' => 'The innocent party need not prove actual loss where the sum is a genuine pre-estimate.',
            'passages' => '[45] "The burden lies on the party in breach."', 'notes' => 'The other side will say the sum is extravagant.', 'side' => 'plaintiff',
        ];
    }

    /** An assistant that makes the given tool calls, then answers. */
    private function assistant(array $calls, string $text = 'Done.'): void
    {
        $this->app->instance(Assistant::class, new class($calls, $text, $this->seen) implements Assistant
        {
            public function __construct(private array $calls, private string $text, private array &$seen) {}

            public function answer(string $system, array $messages, callable $onText, ?callable $onProgress = null, ?Tools $tools = null): Reply
            {
                $this->seen = ['system' => $system, 'tools' => $tools, 'results' => []];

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

    public function test_people_add_cases_and_a_case_is_checked_only_when_someone_says_so(): void
    {
        $lawyer = User::factory()->create(['role' => 'staff', 'name' => 'Sample Lawyer']);
        $partner = User::factory()->create(['role' => 'admin', 'name' => 'Sample Partner']);

        $this->getJson('/authorities')->assertUnauthorized();
        $this->actingAs($lawyer)->getJson('/authorities')->assertOk()->assertJsonCount(0);

        $id = $this->postJson('/authorities', $this->sample())->assertCreated()
            ->assertJsonPath('addedBy', 'Sample Lawyer')->assertJsonPath('checkedBy', null)->assertJsonPath('byAssistant', false)->assertJsonPath('side', 'plaintiff')->json('id');
        $this->assertSame('Added a case to the case bank', ActivityLog::latest('id')->first()->action);

        // The same citation is the same case, however it is spaced or capitalised.
        $this->postJson('/authorities', $this->sample(['name' => 'Another name', 'citation' => '[2020]  1 slr 100']))->assertStatus(422)->assertJsonValidationErrors('name');
        $this->postJson('/authorities', ['name' => '', 'issue' => '', 'holding' => '', 'side' => 'judge'])->assertStatus(422)->assertJsonValidationErrors(['name', 'issue', 'holding', 'side']);
        $this->postJson('/authorities', $this->sample(['citation' => '', 'year' => 1500]))->assertStatus(422)->assertJsonValidationErrors('year');

        // Ticking the box puts the person's name on the case; saving again keeps the first name; unticking clears it.
        $this->putJson('/authorities/'.$id, $this->sample(['checked' => true]))->assertOk()->assertJsonPath('checkedBy', 'Sample Lawyer');
        $this->actingAs($partner)->putJson('/authorities/'.$id, $this->sample(['notes' => 'Changed.', 'checked' => true]))->assertOk()->assertJsonPath('checkedBy', 'Sample Lawyer')->assertJsonPath('notes', 'Changed.');
        $this->putJson('/authorities/'.$id, $this->sample(['checked' => false]))->assertOk()->assertJsonPath('checkedBy', null);
        $this->putJson('/authorities/'.$id, $this->sample(['checked' => true]))->assertOk()->assertJsonPath('checkedBy', 'Sample Partner');

        // A checked case goes only by the hand of someone who looks after the settings; an unchecked one, by anyone.
        $this->actingAs($lawyer)->deleteJson('/authorities/'.$id)->assertForbidden();
        $other = $this->postJson('/authorities', $this->sample(['name' => 'Sample Tenant v Sample Landlord', 'citation' => '', 'year' => 2015]))->assertCreated()->json('id');
        $this->deleteJson('/authorities/'.$other)->assertOk();
        $this->actingAs($partner)->deleteJson('/authorities/'.$id)->assertOk();
        $this->assertSame(0, Authority::count());
    }

    public function test_the_bank_is_searched_by_point_and_side_and_checked_cases_come_first(): void
    {
        $base = ['mark' => '', 'added_by' => 'Sample Lawyer', 'court' => 'Sample High Court', 'holding' => 'Decided.'];
        Authority::create(['name' => 'Alpha v Beta', 'issue' => 'Limitation: when time starts to run', 'side' => 'defendant', 'mark' => 'a'] + $base);
        Authority::create(['name' => 'Gamma v Delta', 'issue' => 'Limitation: acknowledgment of a debt', 'side' => 'plaintiff', 'mark' => 'b', 'checked_by' => 'Sample Partner', 'checked_at' => now()] + $base);
        Authority::create(['name' => 'Epsilon v Zeta', 'issue' => 'Penalty clause', 'side' => 'both', 'mark' => 'c', 'holding' => 'A note on limitation in passing.'] + $base);

        $this->assertSame(['Gamma v Delta', 'Alpha v Beta', 'Epsilon v Zeta'], Authority::search('limitation')->pluck('name')->all());
        $this->assertSame(['Gamma v Delta', 'Epsilon v Zeta'], Authority::search('limitation', 'plaintiff')->pluck('name')->all());
        $this->assertSame(['Alpha v Beta'], Authority::search('alpha')->filter(fn (Authority $a) => $a->getAttribute('score') >= 10)->pluck('name')->all());
        $this->assertSame('cslr1', Authority::markOf('Any', '[SLR] 1'));
        $this->assertSame('nalphavbeta2020', Authority::markOf('Alpha v Beta', '', 2020));
    }

    public function test_the_assistant_searches_the_bank_and_what_it_adds_is_not_checked(): void
    {
        $user = User::factory()->create(['name' => 'Sample Lawyer']);
        $this->actingAs($user)->postJson('/authorities', $this->sample(['checked' => true]))->assertCreated();

        $tools = new AuthorityTools($user);
        $lines = [];
        $tools->listen(function (array $e) use (&$lines) { $lines[] = $e['line']; });

        $found = $tools->run('search_case_bank', ['query' => 'penalty clause liquidated damages']);
        $this->assertFalse($found['error']);
        $this->assertStringContainsString('Sample Builder Sdn Bhd v Sample Owner [2020] 1 SLR 100, Sample Federal Court', $found['text']);
        $this->assertStringContainsString('checked against the law report by Sample Lawyer', $found['text']);
        $this->assertStringContainsString('Helps: the plaintiff or claimant.', $found['text']);
        $this->assertStringContainsString('[45] "The burden lies on the party in breach."', $found['text']);
        $this->assertStringContainsString('No case in the bank matches', $tools->run('search_case_bank', ['query' => 'adoption of a child'])['text']);
        $this->assertStringContainsString('No case in the bank matches', $tools->run('search_case_bank', ['query' => 'penalty', 'side' => 'defendant'])['text']);
        $this->assertTrue($tools->run('search_case_bank', ['query' => ' '])['error']);

        $saved = $tools->run('save_case_to_bank', ['name' => 'Sample Vendor v Sample Purchaser', 'court' => 'Sample Court of Appeal', 'year' => 2018,
            'issue' => 'Late delivery: when damages start', 'holding' => 'Damages run from the date in the agreement.', 'side' => 'plaintiff']);
        $this->assertFalse($saved['error']);
        $this->assertStringContainsString('marked not checked', $saved['text']);
        $case = Authority::where('name', 'Sample Vendor v Sample Purchaser')->firstOrFail();
        $this->assertSame([true, null, 'Sample Lawyer', ''], [$case->by_assistant, $case->checked_by, $case->added_by, $case->citation]);
        $this->assertSame('The assistant added a case to the case bank', ActivityLog::latest('id')->first()->action);

        // The same case is not kept twice, and a case without its essentials is refused.
        $again = $tools->run('save_case_to_bank', ['name' => 'sample vendor v sample purchaser', 'issue' => 'x', 'holding' => 'x', 'side' => 'both']);
        $this->assertStringContainsString('already holds this case', $again['text']);
        $this->assertTrue($tools->run('save_case_to_bank', ['name' => 'Nameless', 'issue' => '', 'holding' => '', 'side' => 'both'])['error']);
        $this->assertTrue($tools->run('save_case_to_bank', ['name' => 'Sideless v Other', 'issue' => 'x', 'holding' => 'x', 'side' => 'judge'])['error']);
        $this->assertSame(2, Authority::count());

        $this->assertSame(['Searching the case bank for “penalty clause liquidated damages”', 'Searching the case bank for “adoption of a child”', 'Searching the case bank for “penalty”',
            'Saved to the case bank, not checked: Sample Vendor v Sample Purchaser'], $lines);
        $used = $tools->used();
        $this->assertSame([true, false], [$used['read'][0]['checked'], $used['added'][0]['checked']]);

        // One answer adds only so many cases.
        foreach (range(1, 8) as $n) {
            $last = $tools->run('save_case_to_bank', ['name' => 'Sample Party '.$n.' v Sample Other', 'issue' => 'x', 'holding' => 'x', 'side' => 'both']);
        }
        $this->assertTrue($last['error']);
        $this->assertSame(7, Authority::count());
    }

    public function test_an_answer_keeps_what_it_read_in_the_bank_and_what_it_added(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->postJson('/authorities', $this->sample(['checked' => true]))->assertCreated();

        $system = SystemPrompt::text();
        $this->assertStringContainsString("# The firm's case bank", $system);
        $this->assertStringContainsString('It holds 1 case, 1 of them checked', $system);
        $this->assertStringContainsString('- Penalty clause: proof of loss for liquidated damages', $system);

        $this->assistant([
            ['search_case_bank', ['query' => 'penalty clause']],
            ['save_case_to_bank', ['name' => 'Sample Lender v Sample Borrower', 'issue' => 'Interest on a judgment debt', 'holding' => 'Interest runs from judgment.', 'side' => 'both']],
        ]);
        $events = $this->events($this->postJson('/chats/ask', ['text' => 'Which cases support our claim for liquidated damages?'])->assertOk()->streamedContent());

        $this->assertSame(['search_case_bank', 'save_case_to_bank'], array_values(array_intersect(array_column($this->seen['tools']->definitions(), 'name'), ['search_case_bank', 'save_case_to_bank'])));
        $this->assertCount(2, collect($events)->where('event', 'bank'));
        $done = collect($events)->firstWhere('event', 'done')['data'];
        $this->assertSame('Sample Builder Sdn Bhd v Sample Owner', $done['bank']['read'][0]['name']);
        $this->assertSame(['Sample Lender v Sample Borrower', false], [$done['bank']['added'][0]['name'], $done['bank']['added'][0]['checked']]);
        $this->assertSame($done['bank'], ChatMessage::where('role', 'assistant')->latest('id')->first()->bank);

        // The chat gives the same when it is opened again.
        $chat = ChatMessage::latest('id')->first()->chat_id;
        $this->assertStringContainsString('Sample Lender v Sample Borrower', $this->getJson('/chats/'.$chat)->assertOk()->getContent());

        // Switched off, the assistant has neither the tools nor the instructions.
        Firm::save('ai', ['casebank' => false]);
        $this->assertStringNotContainsString("# The firm's case bank", SystemPrompt::text());
        $this->postJson('/chats/ask', ['text' => 'And now?'])->assertOk()->streamedContent();
        $this->assertNotContains('search_case_bank', array_column($this->seen['tools']?->definitions() ?? [], 'name'));
    }

    public function test_the_sample_assistant_shows_the_bank_at_work_and_marks_its_entry_as_a_sample(): void
    {
        $user = User::factory()->create();
        $this->app->instance(Assistant::class, new FakeAssistant);

        $events = $this->events($this->actingAs($user)->postJson('/chats/ask', ['text' => 'Which authorities support a claim for late delivery?'])->assertOk()->streamedContent());

        $done = collect($events)->firstWhere('event', 'done')['data'];
        $this->assertStringContainsString('not a real case', $done['bank']['added'][0]['name']);
        $this->assertFalse($done['bank']['added'][0]['checked']);
        $this->assertStringContainsString('Case bank', $done['answer']);
    }
}
