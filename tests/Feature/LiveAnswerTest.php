<?php

namespace Tests\Feature;

use Anthropic\Beta\Messages\BetaRawContentBlockDeltaEvent;
use Anthropic\Beta\Messages\BetaRawMessageStartEvent;
use Anthropic\Client;
use App\Assistant\Assistant;
use App\Assistant\ClaudeAssistant;
use App\Assistant\Reply;
use App\Assistant\Stopped;
use App\Models\Chat;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * An answer is written on the server whether or not the page that asked is still there. These tests cover what a
 * page sees of an answer it is not following live, and stopping an answer to make way for the next question.
 */
class LiveAnswerTest extends TestCase
{
    use RefreshDatabase;

    /** What the assistant was last sent. */
    private array $sent = [];

    /**
     * Stands in for Claude: says what it is working on, writes its pieces, then gives the reply.
     */
    private function assistant(Reply $reply, array $pieces = [], array $progress = []): void
    {
        $this->app->instance(Assistant::class, new class($reply, $pieces, $this->sent, $progress) implements Assistant
        {
            public function __construct(private Reply $reply, private array $pieces, private array &$sent, private array $progress) {}

            public function answer(string $system, array $messages, callable $onText, ?callable $onProgress = null, ?\App\Assistant\Tools $tools = null): Reply
            {
                $this->sent = array_map(fn (array $m) => array_diff_key($m, ['files' => 1]), $messages);
                array_map($onProgress, $this->progress);
                array_map($onText, $this->pieces);

                return $this->reply;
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

    public function test_a_question_is_shown_as_being_answered_until_its_answer_is_saved(): void
    {
        $this->assistant(new Reply('Six years.', 'end_turn', 'claude-opus-5-6', 900, 40), ['Six ', 'years.'], ['Reading the Limitation Act.']);
        $user = User::factory()->create();

        // The question is taken, and the page leaves before the answer is written.
        $response = $this->actingAs($user)->post('/chats/ask', ['text' => 'How long do I have to sue?']);
        $chat = Chat::firstOrFail();
        $question = $chat->messages()->firstOrFail();

        $turn = $this->getJson('/chats/'.$chat->id)->assertOk()->json('turns.0');
        $this->assertTrue($turn['working']);
        $this->assertNull($turn['error']);
        $this->assertSame('', $turn['answer']);
        $this->assertTrue($this->getJson('/chats')->json('0.working'));
        $this->getJson('/chats/'.$chat->id.'/turns/'.$question->id)->assertOk()->assertJson(['working' => true, 'error' => null]);

        // One answer at a time in a chat.
        $this->postJson('/chats/ask', ['text' => 'And for land?', 'chat_id' => $chat->id])
            ->assertStatus(422)->assertJsonValidationErrors(['text' => 'still writing its earlier answer']);
        $this->assertSame(1, $chat->messages()->count());

        // The answer is written to the end although nobody is reading it.
        $response->streamedContent();

        $turn = $this->getJson('/chats/'.$chat->id.'/turns/'.$question->id)->assertOk()->json();
        $this->assertFalse($turn['working']);
        $this->assertSame('Six years.', $turn['answer']);
        $this->assertNull($turn['error']);
        $this->assertFalse($turn['stopped']);
        $this->assertFalse($this->getJson('/chats')->json('0.working'));
        $this->assertDatabaseHas('chat_messages', ['id' => $question->id, 'working_at' => null, 'so_far' => null, 'doing' => null]);
    }

    public function test_a_page_opened_later_sees_how_far_the_answer_has_got(): void
    {
        $user = User::factory()->create();
        $chat = Chat::create(['user_id' => $user->id, 'title' => 'Limitation', 'asked_at' => now()]);
        $question = $chat->messages()->create(['role' => 'user', 'content' => 'How long do I have to sue?', 'working_at' => now(),
            'so_far' => 'Six years from the date', 'doing' => ['Reading the Limitation Act.', 'Checking the exceptions.']]);

        $this->actingAs($user)->getJson('/chats/'.$chat->id.'/turns/'.$question->id)->assertOk()->assertJson([
            'working' => true,
            'answer' => 'Six years from the date',
            'doing' => ['Reading the Limitation Act.', 'Checking the exceptions.'],
            'error' => null,
        ]);

        // Someone else cannot look, and an answer is not a question.
        $answer = $chat->messages()->create(['role' => 'assistant', 'content' => 'Six years.']);
        $this->getJson('/chats/'.$chat->id.'/turns/'.$answer->id)->assertNotFound();
        $this->actingAs(User::factory()->create())->getJson('/chats/'.$chat->id.'/turns/'.$question->id)->assertNotFound();
    }

    public function test_an_answer_whose_work_has_died_is_shown_as_not_answered(): void
    {
        $this->assistant(new Reply('Answer.', 'end_turn'));
        $user = User::factory()->create();
        $chat = Chat::create(['user_id' => $user->id, 'title' => 'Limitation', 'asked_at' => now()]);
        $chat->messages()->create(['role' => 'user', 'content' => 'First question', 'working_at' => now()->subMinutes(10), 'so_far' => 'Half an ans']);

        $turn = $this->actingAs($user)->getJson('/chats/'.$chat->id)->json('turns.0');
        $this->assertFalse($turn['working']);
        $this->assertSame('This question was not answered. Ask it again.', $turn['error']);
        $this->assertFalse($this->getJson('/chats')->json('0.working'));

        // The chat is not stuck: the next question is taken, and the dead one is left out of what Claude is sent.
        $this->postJson('/chats/ask', ['text' => 'Second question', 'chat_id' => $chat->id])->assertOk()->streamedContent();
        $this->assertSame([['role' => 'user', 'content' => 'Second question']], $this->sent);
    }

    public function test_an_answer_can_be_stopped_and_what_was_written_is_kept(): void
    {
        $this->assistant(new Reply('Six years from the date of the breach.', 'end_turn', 'claude-opus-5-6', 900, 40), ['Six years ', 'from the date of the breach.']);
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/chats/ask', ['text' => 'How long do I have to sue?']);
        $chat = Chat::firstOrFail();

        $this->postJson('/chats/'.$chat->id.'/stop')->assertOk()->assertJson(['stopping' => true]);
        $events = $this->events($response->streamedContent());

        // The request writing the answer saw the stop after its first piece.
        $this->assertSame(['start', 'text', 'done'], array_column($events, 'event'));
        $done = end($events)['data'];
        $this->assertTrue($done['stopped']);
        $this->assertFalse($done['working']);
        $this->assertSame('Six years ', $done['answer']);
        $this->assertNull($done['error']);
        $this->assertDatabaseHas('chat_messages', ['chat_id' => $chat->id, 'role' => 'assistant', 'content' => 'Six years ', 'stop_reason' => 'stopped']);
        $this->assertDatabaseHas('chat_messages', ['chat_id' => $chat->id, 'role' => 'user', 'working_at' => null, 'stop_asked' => false]);
        $this->assertDatabaseHas('activity_logs', ['type' => 'Chat', 'action' => 'Stopped an answer']);

        // With nothing being written there is nothing to stop.
        $this->postJson('/chats/'.$chat->id.'/stop')->assertOk()->assertJson(['stopping' => false]);
        $this->actingAs(User::factory()->create())->postJson('/chats/'.$chat->id.'/stop')->assertNotFound();

        // The next question builds on what was written before the stop.
        $this->assistant(new Reply('In Malay.', 'end_turn'));
        $this->actingAs($user)->postJson('/chats/ask', ['text' => 'Say it in Malay.', 'chat_id' => $chat->id])->assertOk()->streamedContent();
        $this->assertSame([
            ['role' => 'user', 'content' => 'How long do I have to sue?'],
            ['role' => 'assistant', 'content' => 'Six years '],
            ['role' => 'user', 'content' => 'Say it in Malay.'],
        ], $this->sent);
    }

    public function test_a_question_stopped_before_anything_was_written_still_reaches_the_next_one(): void
    {
        $this->assistant(new Reply('Never written.', 'end_turn'), ['Never written.'], ['Reading the question.']);
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/chats/ask', ['text' => 'Draft a letter of demand.']);
        $chat = Chat::firstOrFail();
        $this->postJson('/chats/'.$chat->id.'/stop')->assertOk();
        $done = collect($this->events($response->streamedContent()))->last()['data'];

        $this->assertTrue($done['stopped']);
        $this->assertSame('', $done['answer']);

        $this->assistant(new Reply('Here it is.', 'end_turn'));
        $this->postJson('/chats/ask', ['text' => 'Make it for RM 50,000.', 'chat_id' => $chat->id])->assertOk()->streamedContent();
        $this->assertSame([
            ['role' => 'user', 'content' => 'Draft a letter of demand.'],
            ['role' => 'user', 'content' => 'Make it for RM 50,000.'],
        ], $this->sent);
    }

    public function test_a_failure_in_the_app_itself_is_saved_as_the_answer_and_does_not_leave_the_chat_stuck(): void
    {
        $this->app->instance(Assistant::class, new class implements Assistant
        {
            public function answer(string $system, array $messages, callable $onText, ?callable $onProgress = null, ?\App\Assistant\Tools $tools = null): Reply
            {
                $onText('Half an ans');

                throw new \LogicException('A fault in the app.');
            }
        });
        $user = User::factory()->create();

        $done = collect($this->events($this->actingAs($user)->post('/chats/ask', ['text' => 'First question'])->streamedContent()))->last()['data'];

        $this->assertSame('Half an ans', $done['answer']);
        $this->assertStringContainsString('ran into a problem', $done['error']);
        $this->assertFalse($done['working']);
        $this->assertNull(Chat::firstOrFail()->answering());
    }

    public function test_a_stopped_answer_from_claude_still_counts_what_it_had_read(): void
    {
        config(['assistant.key' => 'test-key', 'assistant.thinking_titles' => false]);

        $events = [
            ['type' => 'message_start', 'message' => ['id' => 'msg_test', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-6', 'content' => [],
                'stop_reason' => null, 'stop_sequence' => null, 'usage' => ['input_tokens' => 1000, 'output_tokens' => 1, 'cache_read_input_tokens' => 200, 'cache_creation_input_tokens' => 0]]],
            ['type' => 'content_block_start', 'index' => 0, 'content_block' => ['type' => 'text', 'text' => '']],
            ['type' => 'content_block_delta', 'index' => 0, 'delta' => ['type' => 'text_delta', 'text' => 'Six years ']],
            ['type' => 'content_block_delta', 'index' => 0, 'delta' => ['type' => 'text_delta', 'text' => 'from the date of the breach.']],
        ];
        $claude = new class($events) extends ClaudeAssistant
        {
            public function __construct(private array $events) {}

            protected function stream(Client $client, string $system, array $sent, bool $titles, array $tools = [], bool $closing = false): iterable
            {
                foreach ($this->events as $event) {
                    yield match ($event['type']) {
                        'message_start' => BetaRawMessageStartEvent::fromArray($event),
                        'content_block_delta' => BetaRawContentBlockDeltaEvent::fromArray($event),
                        default => $event,
                    };
                }
            }
        };

        try {
            // The person stops the answer when its second piece arrives.
            $claude->answer('System.', [['role' => 'user', 'content' => 'How long?']], function (string $piece): void {
                if (str_starts_with($piece, 'from')) {
                    throw new Stopped;
                }
            });
            $this->fail('The answer was not stopped.');
        } catch (Stopped $e) {
            $this->assertSame('Six years from the date of the breach.', $e->partial);
            $this->assertSame('stopped', $e->reply->stopReason);
            $this->assertSame('claude-opus-5-6', $e->reply->model);
            $this->assertSame(1200, $e->reply->inputTokens);
            $this->assertSame(200, $e->reply->cacheReadTokens);
            $this->assertSame(1, $e->reply->outputTokens);
            $this->assertGreaterThan(0, $e->reply->costUsd);
        }
    }

    public function test_the_time_after_which_silence_means_dead_can_be_set(): void
    {
        $user = User::factory()->create();
        $chat = Chat::create(['user_id' => $user->id, 'title' => 'Limitation', 'asked_at' => now()]);
        $question = $chat->messages()->create(['role' => 'user', 'content' => 'First question', 'working_at' => now()->subSeconds(100)]);

        $this->assertTrue($this->actingAs($user)->getJson('/chats/'.$chat->id.'/turns/'.$question->id)->json('working'));

        config(['assistant.stale_seconds' => 60]);
        $this->assertFalse($this->getJson('/chats/'.$chat->id.'/turns/'.$question->id)->json('working'));
    }
}
