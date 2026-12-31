<?php

namespace Tests\Feature;

use App\Assistant\Assistant;
use App\Assistant\AssistantError;
use App\Assistant\ClaudeAssistant;
use App\Assistant\FakeAssistant;
use App\Assistant\Reply;
use App\Assistant\SystemPrompt;
use App\Models\Chat;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChatTest extends TestCase
{
    use RefreshDatabase;

    /** What the assistant was last sent. */
    private array $sent = [];

    private function user(): User
    {
        return User::factory()->create();
    }

    /**
     * Stands in for Claude: records what it was sent and answers as told.
     */
    private function assistant(Reply|AssistantError $result, array $pieces = []): void
    {
        $this->app->instance(Assistant::class, new class($result, $pieces, $this->sent) implements Assistant
        {
            public function __construct(private Reply|AssistantError $result, private array $pieces, private array &$sent) {}

            public function answer(string $system, array $messages, callable $onText): Reply
            {
                // Files are covered in ChatFilesTest; here only the words matter.
                $this->sent = ['system' => $system, 'messages' => array_map(fn (array $m) => array_diff_key($m, ['files' => 1]), $messages)];
                array_map($onText, $this->pieces);

                return $this->result instanceof Reply ? $this->result : throw $this->result;
            }
        });
    }

    /**
     * @return list<array{event: string, data: array}>
     */
    private function events(string $body): array
    {
        $events = [];

        foreach (array_filter(explode("\n\n", $body)) as $block) {
            preg_match('/^event: (.+)\ndata: (.+)$/s', $block, $m);
            $events[] = ['event' => $m[1], 'data' => json_decode($m[2], true)];
        }

        return $events;
    }

    public function test_a_visitor_cannot_use_the_chat(): void
    {
        $this->get('/chats')->assertRedirect('/login');
        $this->post('/chats/ask', ['text' => 'Hello'])->assertRedirect('/login');
    }

    public function test_a_question_starts_a_chat_and_streams_the_answer(): void
    {
        $this->assistant(new Reply('Six years [1].', 'end_turn', 'claude-opus-5-6', 900, 40), ['Six ', 'years [1].']);
        $user = $this->user();

        $response = $this->actingAs($user)->post('/chats/ask', ['text' => 'How long do I have to sue for breach of contract?']);

        $response->assertOk()->assertHeader('Content-Type', 'text/event-stream; charset=utf-8');
        $events = $this->events($response->streamedContent());

        $this->assertSame(['start', 'text', 'text', 'done'], array_column($events, 'event'));
        $this->assertSame('How long do I have to sue for breach of contract?', $events[0]['data']['chat']['title']);
        $this->assertSame('Six ', $events[1]['data']['text']);
        $this->assertSame('Six years [1].', $events[3]['data']['answer']);
        $this->assertNull($events[3]['data']['error']);

        $chat = Chat::firstOrFail();
        $this->assertSame($user->id, $chat->user_id);
        $this->assertDatabaseHas('chat_messages', ['chat_id' => $chat->id, 'role' => 'user', 'content' => 'How long do I have to sue for breach of contract?']);
        $this->assertDatabaseHas('chat_messages', ['chat_id' => $chat->id, 'role' => 'assistant', 'content' => 'Six years [1].', 'model' => 'claude-opus-5-6', 'input_tokens' => 900]);
        $this->assertDatabaseHas('activity_logs', ['type' => 'Chat', 'action' => 'Asked a question']);

        $this->assertSame([['role' => 'user', 'content' => 'How long do I have to sue for breach of contract?']], $this->sent['messages']);
        $this->assertStringContainsString('law of Malaysia only', $this->sent['system']);
    }

    public function test_a_long_first_question_gives_a_short_title(): void
    {
        $this->assistant(new Reply('Yes.', 'end_turn'));

        $this->actingAs($this->user())->post('/chats/ask', ['text' => str_repeat('word ', 40)])->streamedContent();

        $this->assertLessThanOrEqual(71, mb_strlen(Chat::firstOrFail()->title));
    }

    public function test_a_follow_up_sends_the_earlier_turns_unchanged(): void
    {
        $user = $this->user();
        $this->assistant(new Reply('First answer.', 'end_turn'));
        $this->actingAs($user)->post('/chats/ask', ['text' => 'First question'])->streamedContent();
        $chat = Chat::firstOrFail();

        $this->assistant(new Reply('Second answer.', 'end_turn'));
        $this->actingAs($user)->post('/chats/ask', ['text' => 'Second question', 'chat_id' => $chat->id])->streamedContent();

        $this->assertSame([
            ['role' => 'user', 'content' => 'First question'],
            ['role' => 'assistant', 'content' => 'First answer.'],
            ['role' => 'user', 'content' => 'Second question'],
        ], $this->sent['messages']);
        $this->assertSame(1, Chat::count());
    }

    public function test_a_failed_answer_is_shown_but_not_sent_again(): void
    {
        $user = $this->user();
        $this->assistant(new AssistantError('Claude is busy right now. Ask again in a moment.', 'Half an ans'), ['Half an ans']);

        $events = $this->events($this->actingAs($user)->post('/chats/ask', ['text' => 'First question'])->streamedContent());
        $done = end($events)['data'];

        $this->assertSame('Claude is busy right now. Ask again in a moment.', $done['error']);
        $this->assertSame('Half an ans', $done['answer']);

        $chat = Chat::firstOrFail();
        $this->assistant(new Reply('Answer.', 'end_turn'));
        $this->actingAs($user)->post('/chats/ask', ['text' => 'Second question', 'chat_id' => $chat->id])->streamedContent();

        $this->assertSame([['role' => 'user', 'content' => 'Second question']], $this->sent['messages']);
    }

    public function test_a_refusal_and_a_cut_off_answer_are_reported(): void
    {
        $user = $this->user();

        $this->assistant(new Reply('', 'refusal'));
        $events = $this->events($this->actingAs($user)->post('/chats/ask', ['text' => 'One'])->streamedContent());
        $this->assertSame('Claude declined to answer this question.', end($events)['data']['error']);

        $this->assistant(new Reply('A long answer that stops', 'max_tokens'));
        $events = $this->events($this->actingAs($user)->post('/chats/ask', ['text' => 'Two'])->streamedContent());
        $this->assertNull(end($events)['data']['error']);
        $this->assertTrue(end($events)['data']['cut']);
    }

    public function test_a_long_chat_archives_its_earlier_part(): void
    {
        config(['assistant.archive_after_tokens' => 1000]);
        $user = $this->user();

        $this->assistant(new Reply('First answer.', 'end_turn', 'm', 990, 20));
        $this->actingAs($user)->post('/chats/ask', ['text' => 'First question'])->streamedContent();
        $chat = Chat::firstOrFail();

        $this->assistant(new Reply('Second answer.', 'end_turn', 'm', 30, 20));
        $events = $this->events($this->actingAs($user)->post('/chats/ask', ['text' => 'Second question', 'chat_id' => $chat->id])->streamedContent());

        $this->assertTrue($events[0]['data']['archived']);
        $this->assertSame([['role' => 'user', 'content' => 'Second question']], $this->sent['messages']);
        $this->assertDatabaseHas('chat_messages', ['content' => 'First question', 'part' => 1]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'Archived the earlier part of a chat']);

        $shown = $this->actingAs($user)->getJson('/chats/'.$chat->id)->assertOk()->json();
        $this->assertSame('Second question', $shown['turns'][0]['text']);
        $this->assertSame('First answer.', $shown['archive'][0]['turns'][0]['answer']);

        $this->actingAs($user)->getJson('/chats')->assertJsonPath('0.questions', 2)->assertJsonPath('0.archived', true);
    }

    public function test_the_list_is_newest_first_and_can_be_searched(): void
    {
        $user = $this->user();
        $this->assistant(new Reply('Answer.', 'end_turn'));

        $this->actingAs($user)->post('/chats/ask', ['text' => 'Notice period for resignation'])->streamedContent();
        $this->travel(1)->minutes();
        $this->actingAs($user)->post('/chats/ask', ['text' => 'Limitation for contract claims'])->streamedContent();

        $this->actingAs($user)->getJson('/chats')
            ->assertJsonCount(2)
            ->assertJsonPath('0.title', 'Limitation for contract claims');

        $this->actingAs($user)->getJson('/chats?q=resignation')
            ->assertJsonCount(1)
            ->assertJsonPath('0.title', 'Notice period for resignation');
    }

    public function test_a_chat_can_be_renamed(): void
    {
        $user = $this->user();
        $chat = Chat::create(['user_id' => $user->id, 'title' => 'Old title']);

        $this->actingAs($user)->patchJson('/chats/'.$chat->id, ['title' => '  New title  '])->assertOk()->assertJsonPath('title', 'New title');
        $this->actingAs($user)->patchJson('/chats/'.$chat->id, ['title' => ''])->assertStatus(422);

        $this->assertSame('New title', $chat->fresh()->title);
    }

    public function test_someone_elses_chat_does_not_exist_for_you(): void
    {
        $chat = Chat::create(['user_id' => $this->user()->id, 'title' => 'Private']);
        $other = $this->user();
        $this->assistant(new Reply('Answer.', 'end_turn'));

        $this->actingAs($other)->getJson('/chats')->assertJsonCount(0);
        $this->actingAs($other)->getJson('/chats/'.$chat->id)->assertNotFound();
        $this->actingAs($other)->patchJson('/chats/'.$chat->id, ['title' => 'Mine'])->assertNotFound();
        $this->actingAs($other)->postJson('/chats/ask', ['text' => 'Hello', 'chat_id' => $chat->id])->assertNotFound();
        $this->assertDatabaseCount('chat_messages', 0);
    }

    public function test_an_empty_or_huge_question_is_refused(): void
    {
        $user = $this->user();

        $this->actingAs($user)->postJson('/chats/ask', ['text' => ''])->assertStatus(422);
        $this->actingAs($user)->postJson('/chats/ask', ['text' => str_repeat('a', 20001)])->assertStatus(422);
        $this->assertDatabaseCount('chats', 0);
    }

    public function test_without_a_key_the_person_is_told_the_assistant_is_not_connected(): void
    {
        config(['assistant.driver' => 'claude', 'assistant.key' => null]);

        $events = $this->events($this->actingAs($this->user())->post('/chats/ask', ['text' => 'Hello'])->streamedContent());

        $this->assertStringContainsString('not connected yet', end($events)['data']['error']);
    }

    public function test_the_sample_assistant_is_never_used_on_the_live_server(): void
    {
        config(['assistant.driver' => 'fake']);
        $this->assertInstanceOf(FakeAssistant::class, app(Assistant::class));

        $this->app['env'] = 'production';
        $this->assertInstanceOf(ClaudeAssistant::class, app(Assistant::class));
    }

    public function test_the_instructions_name_the_firm_and_the_date(): void
    {
        $this->travelTo('2027-02-03 10:00:00');

        $prompt = SystemPrompt::text();

        $this->assertStringContainsString(config('app.name'), $prompt);
        $this->assertStringContainsString('3 February 2027', $prompt);
        $this->assertStringContainsString('<source n="1"', $prompt);
    }
}
