<?php

namespace App\Http\Controllers;

use App\Assistant\Assistant;
use App\Assistant\AssistantError;
use App\Assistant\SystemPrompt;
use App\Models\ActivityLog;
use App\Models\Chat;
use App\Models\ChatMessage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ChatController extends Controller
{
    /**
     * The person's chats, newest first. With ?q= only those whose title or questions contain the words.
     */
    public function index(Request $request): JsonResponse
    {
        $term = trim((string) $request->query('q'));

        $chats = Chat::where('user_id', $request->user()->id)
            ->when($term !== '', function ($query) use ($term) {
                $like = '%'.addcslashes($term, '%_\\').'%';
                $query->where(fn ($q) => $q->where('title', 'like', $like)
                    ->orWhereHas('messages', fn ($m) => $m->where('role', 'user')->where('content', 'like', $like)));
            })
            ->withCount([
                'messages as questions' => fn ($m) => $m->where('role', 'user'),
                'messages as archived' => fn ($m) => $m->where('role', 'user')->where('part', '>', 0),
            ])
            ->orderByDesc('asked_at')->orderByDesc('id')
            ->limit(500)
            ->get();

        return response()->json($chats->map(fn (Chat $chat) => [
            'id' => $chat->id,
            'title' => $chat->title,
            'at' => $chat->asked_at?->toIso8601String(),
            'questions' => $chat->questions,
            'archived' => $chat->archived > 0,
        ]));
    }

    /**
     * One chat: its current questions and answers, and its archived parts.
     */
    public function show(Request $request, Chat $chat): JsonResponse
    {
        $this->mine($request, $chat);

        $parts = $chat->messages()->get()->toBase()->groupBy('part');
        $turns = fn ($messages) => array_map(fn ($turn) => $this->turn($turn['question'], $turn['answer']), Chat::turns($messages));

        return response()->json([
            'id' => $chat->id,
            'title' => $chat->title,
            'at' => $chat->asked_at?->toIso8601String(),
            'turns' => $turns($parts->get(0, collect())),
            'archive' => $parts->except(0)->sortKeys()->map(fn ($messages) => [
                'at' => $messages->first()->archived_at?->toIso8601String(),
                'turns' => $turns($messages),
            ])->values(),
        ]);
    }

    /**
     * Renames a chat.
     */
    public function update(Request $request, Chat $chat): JsonResponse
    {
        $this->mine($request, $chat);

        $data = $request->validate(['title' => ['required', 'string', 'max:200']]);
        $chat->update(['title' => trim($data['title'])]);

        return response()->json(['id' => $chat->id, 'title' => $chat->title]);
    }

    /**
     * Takes a question and sends the answer back piece by piece as it is written.
     * With no chat_id a new chat is started.
     */
    public function ask(Request $request, Assistant $assistant): StreamedResponse
    {
        $data = $request->validate([
            'text' => ['required', 'string', 'max:'.config('assistant.question_max_chars')],
            'chat_id' => ['nullable', 'integer'],
        ]);

        $user = $request->user();
        $text = trim($data['text']);

        if (! empty($data['chat_id'])) {
            $chat = Chat::findOrFail($data['chat_id']);
            $this->mine($request, $chat);
        } else {
            $chat = Chat::create(['user_id' => $user->id, 'title' => Str::limit($text, 70, '…')]);
        }

        $archived = $chat->archiveIfLong(config('assistant.archive_after_tokens'));
        $history = $chat->history();
        $history[] = ['role' => 'user', 'content' => $text];

        $question = $chat->messages()->create(['role' => 'user', 'content' => $text]);
        $chat->update(['asked_at' => now()]);
        ActivityLog::record('Chat', 'Asked a question', $chat->title, $user);
        if ($archived) {
            ActivityLog::record('Chat', 'Archived the earlier part of a chat', $chat->title, $user);
        }

        return response()->stream(function () use ($assistant, $chat, $question, $history, $archived) {
            // The answer is saved even if the browser is closed while it is being written.
            ignore_user_abort(true);
            set_time_limit(0);

            $send = function (string $event, array $data): void {
                echo 'event: '.$event."\n".'data: '.json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n\n";
                if (ob_get_level() > 0) {
                    @ob_flush();
                }
                flush();
            };

            $send('start', [
                'chat' => ['id' => $chat->id, 'title' => $chat->title, 'at' => $chat->asked_at->toIso8601String()],
                'question' => $question->id,
                'archived' => (bool) $archived,
            ]);

            try {
                $reply = $assistant->answer(SystemPrompt::text(), $history, fn (string $piece) => $send('text', ['text' => $piece]));

                $answer = $chat->messages()->create([
                    'role' => 'assistant',
                    'content' => $reply->text,
                    'stop_reason' => $reply->stopReason,
                    'model' => $reply->model,
                    'input_tokens' => $reply->inputTokens,
                    'output_tokens' => $reply->outputTokens,
                    'error' => $reply->failure(),
                ]);
            } catch (AssistantError $e) {
                $answer = $chat->messages()->create(['role' => 'assistant', 'content' => $e->partial, 'error' => $e->getMessage()]);
            }

            $send('done', $this->turn($question, $answer));
        }, 200, [
            'Content-Type' => 'text/event-stream; charset=utf-8',
            'Cache-Control' => 'no-cache, no-store',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    /**
     * A chat belongs to the person who started it; to anyone else it does not exist.
     */
    private function mine(Request $request, Chat $chat): void
    {
        abort_unless($chat->user_id === $request->user()->id, 404);
    }

    /**
     * @return array{id: int, text: string, answer: string, error: ?string, cut: bool}
     */
    private function turn(ChatMessage $question, ?ChatMessage $answer): array
    {
        return [
            'id' => $question->id,
            'text' => $question->content,
            'answer' => $answer?->content ?? '',
            'error' => $answer ? $answer->error : 'This question was not answered. Ask it again.',
            'cut' => in_array($answer?->stop_reason, ['max_tokens', 'model_context_window_exceeded'], true),
        ];
    }
}
