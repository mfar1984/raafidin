<?php

namespace App\Http\Controllers;

use App\Assistant\Assistant;
use App\Assistant\BundleTools;
use App\Assistant\CaseTools;
use App\Assistant\AssistantError;
use App\Assistant\Cost;
use App\Assistant\FileTools;
use App\Assistant\FolderTools;
use App\Assistant\GuideTools;
use App\Assistant\LawTools;
use App\Assistant\NoteTools;
use App\Assistant\Stopped;
use App\Assistant\SystemPrompt;
use App\Assistant\TemplateTools;
use App\Assistant\AuthorityTools;
use App\Assistant\ToolBox;
use App\Assistant\WorkflowTools;
use App\Models\ActivityLog;
use App\Models\Chat;
use App\Models\ChatFile;
use App\Models\ChatMessage;
use App\Models\FirmSetting;
use App\Models\Guide;
use App\Models\LegalCase;
use App\Support\Bundles;
use App\Support\CaseNotes;
use App\Support\Firm;
use App\Support\LawLibrary;
use App\Support\LiveAnswer;
use App\Support\Spend;
use App\Support\Templates;
use App\Support\Workflow;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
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
                'messages as files' => fn ($m) => $m->join('chat_file_chat_message as link', 'link.chat_message_id', '=', 'chat_messages.id'),
            ])
            ->orderByDesc('asked_at')->orderByDesc('id')
            ->limit(500)
            ->get();

        // The chats with an answer being written right now, so that the screen can follow them.
        $working = ChatMessage::whereIn('chat_id', $chats->modelKeys())->where('role', 'user')
            ->where('working_at', '>', LiveAnswer::cutoff())->pluck('chat_id')->flip();

        return response()->json($chats->map(fn (Chat $chat) => [
            'id' => $chat->id,
            'title' => $chat->title,
            'at' => $chat->asked_at?->toIso8601String(),
            'questions' => $chat->questions,
            'archived' => $chat->archived > 0,
            'files' => $chat->files,
            'working' => $working->has($chat->id),
        ]));
    }

    /**
     * One chat: its current questions and answers, and its archived parts.
     */
    public function show(Request $request, Chat $chat): JsonResponse
    {
        $this->mine($request, $chat);

        $parts = $chat->messages()->with('files')->get()->toBase()->groupBy('part');
        $turns = fn ($messages) => array_map(fn ($turn) => $this->turn($turn['question'], $turn['answer']), Chat::turns($messages));

        return response()->json([
            'id' => $chat->id,
            'title' => $chat->title,
            'at' => $chat->asked_at?->toIso8601String(),
            'turns' => $turns($parts->get(0, collect())),
            // True when the next question will start a new part, with the earlier questions and files archived.
            'long' => $chat->isLong(Firm::archiveAfter()),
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
     * Deletes a chat for good, with the files only it used.
     */
    public function destroy(Request $request, Chat $chat): JsonResponse
    {
        $this->mine($request, $chat);
        $title = $chat->title;
        $chat->deleteWithFiles();
        ActivityLog::record('Chat', 'Deleted a chat', $title, $request->user());

        return response()->json(['deleted' => true]);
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
            'file_ids' => ['nullable', 'array', 'max:'.config('assistant.files.per_question')],
            'file_ids.*' => ['integer', 'distinct'],
            'case_ids' => ['nullable', 'array', 'max:20'],
            'case_ids.*' => ['integer', 'distinct'],
            // For a folder of which only some files were ticked: case id => the ids of those files.
            'case_files' => ['nullable', 'array', 'max:20'],
            'case_files.*' => ['array', 'max:1000'],
            'case_files.*.*' => ['integer'],
        ], [
            'file_ids.max' => 'A question takes up to :max files. Remove some, then ask again.',
        ]);

        $user = $request->user();
        $text = trim($data['text']);
        $limit = Firm::archiveAfter();

        // During maintenance only the people who look after the settings can ask.
        if (Firm::get('security.maint') && ! $user->canManage()) {
            throw ValidationException::withMessages(['text' => Firm::get('security.maintmsg')]);
        }
        if (Spend::overLimit()) {
            throw ValidationException::withMessages(['text' => 'The firm has reached this month’s spending limit of RM '.number_format((int) Firm::get('ai.limit')).' for the assistant. An admin can raise it in Settings, on the AI tab. It starts again on the first of next month.']);
        }

        $chat = null;

        if (! empty($data['chat_id'])) {
            $chat = Chat::findOrFail($data['chat_id']);
            $this->mine($request, $chat);

            // One answer at a time in a chat: the next question builds on the answer before it.
            if ($chat->answering()) {
                throw ValidationException::withMessages(['text' => 'This chat is still writing its earlier answer. Ask again when that answer has finished, or stop it first.']);
            }
        }

        // The files, in the order they were attached: the person's own uploads, or files from a case folder.
        $ids = $data['file_ids'] ?? [];
        $files = ChatFile::whereIn('id', $ids)->where(fn ($q) => $q->where('user_id', $user->id)->orWhereNotNull('legal_case_id'))
            ->get()->filter(fn (ChatFile $f) => $f->user_id === $user->id || $f->legalCase?->openTo($user))
            ->sortBy(fn (ChatFile $f) => array_search($f->id, $ids))->values();

        if ($files->count() !== count($ids)) {
            throw ValidationException::withMessages(['text' => 'One of the files is no longer on the server. Remove it, attach it again, then ask.']);
        }

        // What this part of the chat already holds. A chat about to archive its earlier part starts empty.
        $fresh = ! $chat || $chat->isLong($limit);
        $held = $fresh ? collect() : $chat->partFiles();

        // Case folders bring every file in them that this part of the chat does not hold yet. Where the firm has
        // the assistant open case files as needed, a file that already has a description stays closed instead.
        // Where the person ticked only some files of a folder, those files come and the others do not.
        $lean = (bool) Firm::get('ai.lean');
        $folderOf = [];
        $cases = [];
        $chosen = [];
        foreach ($data['case_ids'] ?? [] as $caseId) {
            $case = LegalCase::find($caseId);

            if (! $case || ! $case->openTo($user)) {
                throw ValidationException::withMessages(['text' => 'One of the case folders no longer exists. Remove it, then ask again.']);
            }

            $cases[$case->id] = $case;
            $only = isset($data['case_files'][$caseId]) ? array_map('intval', $data['case_files'][$caseId]) : null;

            foreach ($case->files()->reorder('id')->get() as $file) {
                $wanted = $only === null ? ! ($lean && trim((string) $file->digest) !== '') : in_array($file->id, $only, true);

                if ($wanted && ! $files->contains('id', $file->id) && ! $held->contains('id', $file->id)) {
                    $files->push($file);
                    $folderOf[$file->id] = $case->name;
                    if ($only !== null) {
                        $chosen[$case->id][] = $file->name;
                    }
                }
            }
        }

        // The chat is also about the cases whose folders came into it with an earlier question.
        foreach ($fresh ? [] : $chat->caseIds() as $caseId) {
            $case = isset($cases[$caseId]) ? null : LegalCase::find($caseId);

            if ($case && $case->openTo($user)) {
                $cases[$case->id] = $case;
            }
        }

        $rules = config('assistant.files');

        if ($files->count() > $rules['folder_files']) {
            throw ValidationException::withMessages(['text' => 'These case folders hold '.$files->count().' files, and one question takes up to '.$rules['folder_files'].'. Import fewer folders, or attach only the files this question needs.']);
        }

        // Every file in this part of the chat goes to Claude again with each question, so their total is capped.
        if ($files->isNotEmpty() && $held->sum('sent_size') + $files->sum('sent_size') > $rules['chat_mb'] * 1024 * 1024) {
            throw ValidationException::withMessages(['text' => 'The files in this chat would add up to more than '.$rules['chat_mb'].' MB, which is the most that can be read together. Remove a file, or start a new chat for it.']);
        }

        if ($files->isNotEmpty() && $held->sum('pages') + $files->sum('pages') > $rules['pdf_pages']) {
            throw ValidationException::withMessages(['text' => 'The PDFs in this chat would add up to more than '.$rules['pdf_pages'].' pages, which is the most Claude reads at once. Attach only the PDFs this question needs, or start a new chat.']);
        }

        $chat ??= Chat::create(['user_id' => $user->id, 'title' => Str::limit($text, 70, '…')]);

        $archived = $chat->archiveIfLong($limit);
        $history = $chat->history();

        // The details of each case go to Claude with its folder: once, and again only when they have changed,
        // for example after a step of its workflow was added or marked done.
        $told = implode("\n\n", array_column($history, 'context'));
        $briefs = array_map(fn (LegalCase $case) => $case->brief(), array_values($cases));
        // Each folder's documents that are not open in the chat are listed with their file ids, so that the assistant
        // knows it has not read them and can open one: a document added to the folder after the chat began, one the
        // lawyer did not tick, or, with files opened as needed, one that has a description.
        foreach (array_values($cases) as $case) {
            $briefs[] = self::folderNote($case, $files, $held, $lean);
        }
        // Where only some files of a folder were ticked, the assistant is told which, so that it does not take
        // the others as read. With files opened as needed the list above says as much, so nothing is added.
        foreach ($lean ? [] : $chosen as $caseId => $names) {
            $briefs[] = 'Of the case folder "'.$cases[$caseId]->name.'", the lawyer brought only these documents into the chat with this question: '.implode('; ', $names)
                .'. The other documents of the folder are not open in the chat unless an earlier question brought them. Do not answer as if you had read them; where the answer needs one, open it with open_case_file.';
        }
        $context = implode("\n\n", array_filter($briefs, fn (?string $brief) => $brief !== null && ! str_contains($told, $brief))) ?: null;

        $history[] = ['role' => 'user', 'content' => $text, 'files' => $files->all()] + ($context === null ? [] : ['context' => $context]);

        // From here on the answer is being written: the question says so until the answer is saved.
        $question = $chat->messages()->create(['role' => 'user', 'content' => $text, 'context' => $context, 'case_ids' => array_keys($cases) ?: null, 'working_at' => now()]);
        $question->files()->attach($files->values()->mapWithKeys(fn (ChatFile $f, int $i) => [$f->id => ['position' => $i, 'folder' => $folderOf[$f->id] ?? null]])->all());
        $question->load('files');
        $chat->update(['asked_at' => now()]);
        ActivityLog::record('Chat', 'Asked a question', $chat->title, $user);
        if ($files->isNotEmpty()) {
            ActivityLog::record('Files', 'Attached '.$files->count().' '.Str::plural('file', $files->count()).' to a question', $chat->title, $user);
        }
        if ($archived) {
            ActivityLog::record('Chat', 'Archived the earlier part of a chat', $chat->title, $user);
        }

        // What the assistant may do while it answers: change the workflow, the bundles and the notes of these cases, open their
        // files, look up the law library, read the firm's drafting guides, search and add to its case bank,
        // and change the firm's workflow templates.
        // Registering a case comes first. The sets for a case's workflow, bundles and notes offer their tools only
        // while the chat holds a case, which it also does from the moment the assistant registers one.
        $sets = ['cases' => $registrar = new CaseTools($user, $chat, $question)];
        $sets['workflow'] = new WorkflowTools($cases, $user);
        $sets['bundles'] = new BundleTools($cases, $user);
        // Tidying a case folder. What the assistant took out longer ago than it is kept goes for good now.
        ChatFile::purgeRemoved();
        $sets['folder'] = new FolderTools($cases, $user);
        if (Firm::get('ai.casenotes')) {
            $sets['notes'] = new NoteTools($cases, $user);
        }
        // Opening a document of a case folder that is not open in the chat. Offered while the chat holds a case.
        $sets['files'] = new FileTools($cases, $chat, $question, $lean);
        if (Firm::get('ai.library') && LawLibrary::any()) {
            $sets['library'] = new LawTools;
        }
        if (Firm::get('ai.guides') && Guide::query()->exists()) {
            $sets['guides'] = new GuideTools;
        }
        if (Firm::get('ai.casebank')) {
            $sets['bank'] = new AuthorityTools($user);
        }
        // The firm's workflow templates, for the people who may change its settings.
        if ($user->canManage()) {
            $sets['templates'] = new TemplateTools($user);
        }
        $tools = new ToolBox($sets);
        $registrar->onRegistered(fn (LegalCase $case) => $tools->admit($case));

        return response()->stream(function () use ($assistant, $chat, $question, $history, $archived, $user, $tools) {
            // The answer goes on being written, and is saved, after the browser has left the page or been closed.
            ignore_user_abort(true);
            set_time_limit(0);

            $send = function (string $event, array $data): void {
                echo 'event: '.$event."\n".'data: '.json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n\n";
                if (ob_get_level() > 0) {
                    @ob_flush();
                }
                flush();
            };

            // How far the answer has got is kept with the question as it is written, for a page opened later.
            $live = new LiveAnswer($question);
            $kept = fn (): array => ['workflow_changes' => $tools->changes() ?: null, 'library' => $tools->reads() ?: null, 'bank' => $tools->bank()];

            // If the server gives up on this request part-way, for example when it runs out of memory, the question
            // is not left looking as if it were still being answered.
            $settled = false;
            register_shutdown_function(function () use (&$settled, $chat, $live, $kept): void {
                if ($settled) {
                    return;
                }
                try {
                    $chat->messages()->create(['role' => 'assistant', 'content' => $live->text(), 'error' => 'The server stopped before this answer was finished. Ask it again.'] + $kept());
                    $live->end();
                } catch (\Throwable) {
                    // Nothing more can be done here; the question is shown as not answered once it has been silent for a while.
                }
            });

            $send('start', [
                'chat' => ['id' => $chat->id, 'title' => $chat->title, 'at' => $chat->asked_at->toIso8601String()],
                'question' => $question->id,
                'archived' => (bool) $archived,
            ]);

            // What Claude says it is working on goes to the screen as it comes. Between those lines a small
            // "still working" event goes out now and then, so the server and the browser keep the connection open.
            $beat = microtime(true);
            $progress = function (?string $line) use ($send, $live, &$beat): void {
                if ($line !== null) {
                    $line = mb_substr($line, 0, 300);
                    $send('thinking', ['title' => $line]);
                    $live->note($line);
                }
                $live->beat();
                if ($line === null) {
                    if (microtime(true) - $beat < 10) {
                        return;
                    }
                    $send('wait', ['at' => time()]);
                }
                $beat = microtime(true);
            };

            // What the assistant does with its tools goes to the screen as it happens: each change to a workflow or to
            // the notes, then the case as it now stands; each search and reading in the law library; each file opened.
            $tools->listen(function (string $channel, array $event) use ($send, $live): void {
                $send($channel, $event);
                if (! empty($event['line'])) {
                    $live->note(($channel === 'workflow' ? 'Workflow: ' : ($channel === 'notes' ? 'Case notes: ' : ($channel === 'templates' ? 'Templates: ' : ($channel === 'bundles' ? 'Bundles: ' : ($channel === 'cases' ? 'Cases: ' : ($channel === 'folder' ? 'Case folder: ' : '')))))).$event['line']);
                }
            });

            try {
                $reply = $assistant->answer(SystemPrompt::text(), $history, function (string $piece) use ($send, $live): void {
                    $send('text', ['text' => $piece]);
                    $live->wrote($piece);
                }, $progress, $tools->any() ? $tools : null);

                $answer = $chat->messages()->create([
                    'role' => 'assistant',
                    'content' => $reply->text,
                    'stop_reason' => $reply->stopReason,
                    'model' => $reply->model,
                    'input_tokens' => $reply->inputTokens,
                    'output_tokens' => $reply->outputTokens,
                    'cache_read_tokens' => $reply->cacheReadTokens,
                    'cache_write_tokens' => $reply->cacheWriteTokens,
                    'cost_usd' => Cost::of($reply),
                    'context_tokens' => $reply->contextTokens,
                    'error' => $reply->failure(),
                ] + $kept());
                Spend::record($user, $reply);
            } catch (Stopped $e) {
                // The person stopped the answer. What was written until then is the answer, and what is known of
                // its cost is counted. The cases the tools changed are sent once more as they now stand.
                $tools->settled();
                $used = $e->reply;
                $answer = $chat->messages()->create([
                    'role' => 'assistant',
                    'content' => $e->partial,
                    'stop_reason' => 'stopped',
                    'model' => $used?->model,
                    'input_tokens' => $used?->inputTokens,
                    'output_tokens' => $used?->outputTokens,
                    'cache_read_tokens' => $used?->cacheReadTokens,
                    'cache_write_tokens' => $used?->cacheWriteTokens,
                    'cost_usd' => $used ? Cost::of($used) : null,
                    'context_tokens' => $used?->contextTokens,
                ] + $kept());
                if ($used) {
                    Spend::record($user, $used);
                }
            } catch (AssistantError $e) {
                // What was changed before the answer failed stays changed, so it is kept with the answer all the same.
                $answer = $chat->messages()->create(['role' => 'assistant', 'content' => $e->partial, 'error' => $e->getMessage()] + $kept());
            } catch (\Throwable $e) {
                report($e);
                $answer = $chat->messages()->create(['role' => 'assistant', 'content' => $live->text(), 'error' => 'The server ran into a problem while writing this answer, so it is not finished. Ask it again. The details are in the server log.'] + $kept());
            }

            $live->end();
            $settled = true;

            // A file the assistant opened is now one of the question's files.
            $question->load('files');

            $send('done', $this->turn($question, $answer) + ['long' => $chat->isLong(Firm::archiveAfter())]);
        }, 200, [
            'Content-Type' => 'text/event-stream; charset=utf-8',
            'Cache-Control' => 'no-cache, no-store',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    /**
     * The documents of a case folder that are not open in the chat, as the assistant is told of them. Where the
     * firm has it open case files as needed, also the ones that came in full and still need a description.
     *
     * @param  \Illuminate\Support\Collection<int, ChatFile>  $sent  The files going with this question.
     * @param  \Illuminate\Support\Collection<int, ChatFile>  $held  The files this part of the chat already holds.
     */
    private static function folderNote(LegalCase $case, $sent, $held, bool $lean): ?string
    {
        $closed = [];
        $bare = [];

        foreach ($case->files()->reorder('id')->get() as $file) {
            $open = $sent->contains('id', $file->id) || $held->contains('id', $file->id);
            $digest = trim((string) $file->digest);

            if (! $open) {
                $closed[] = '[file '.$file->id.'] '.$file->name.' ('.$file->kind.($file->pages ? ', '.$file->pages.' '.($file->pages === 1 ? 'page' : 'pages') : '').')'
                    .($digest !== '' ? ': '.$digest : ($lean ? ': No description yet.' : ''));
            } elseif ($lean && $digest === '') {
                $bare[] = '[file '.$file->id.'] '.$file->name;
            }
        }

        if (! $closed && ! $bare) {
            return null;
        }

        return 'Case folder "'.$case->name.'" (case id '.$case->id.').'
            .($closed ? "\n".($lean
                ? 'Documents of this folder that are not open in this chat, each with its description. Open one with open_case_file when the answer needs it:'
                : 'Documents of this folder that are not open in this chat. You have not read them. Open one with open_case_file when the question is about it or the answer needs it:')."\n".implode("\n", $closed) : '')
            .($bare ? "\nDocuments of this folder that are open and have no description yet, for describe_case_files: ".implode('; ', $bare) : '');
    }

    /**
     * One question and its answer as they stand now. While the answer is being written this gives how far it has
     * got, so that a page that was not there when the question was asked can follow it to the end.
     */
    public function turnState(Request $request, Chat $chat, ChatMessage $question): JsonResponse
    {
        $this->mine($request, $chat);
        abort_unless($question->chat_id === $chat->id && $question->role === 'user', 404);

        $next = $chat->messages()->where('id', '>', $question->id)->first();
        $question->load('files');

        return response()->json($this->turn($question, $next?->role === 'assistant' ? $next : null) + ['long' => $chat->isLong(Firm::archiveAfter())]);
    }

    /**
     * Stops the answer that is being written in a chat. The request writing it sees this within a second or two,
     * saves what it has written as the answer, and ends.
     */
    public function stop(Request $request, Chat $chat): JsonResponse
    {
        $this->mine($request, $chat);
        $question = $chat->answering();

        if ($question) {
            DB::table('chat_messages')->where('id', $question->id)->update(['stop_asked' => true]);
            ActivityLog::record('Chat', 'Stopped an answer', $chat->title, $request->user());
        }

        return response()->json(['stopping' => (bool) $question]);
    }

    /**
     * Undoes what an answer changed in cases, in their workflow or their notes: each goes back to how it was
     * before the answer. What someone has changed since is left alone, so that their change is not lost.
     */
    public function undoWorkflow(Request $request, Chat $chat, ChatMessage $question): JsonResponse
    {
        $this->mine($request, $chat);
        abort_unless($question->chat_id === $chat->id && $question->role === 'user', 404);

        $answer = $chat->messages()->where('id', '>', $question->id)->first();
        abort_unless($answer && $answer->role === 'assistant' && $answer->workflow_changes, 404);

        // With a case named, only that case's changes are undone; with a kind, only its workflow or only its notes.
        $asked = $request->validate(['case' => ['nullable', 'integer'], 'kind' => ['nullable', 'in:workflow,notes,templates,bundles,case,files,filed']]);
        $only = $asked['case'] ?? null;
        $kind = $asked['kind'] ?? null;
        $user = $request->user();
        $changes = $answer->workflow_changes;
        $restored = [];
        $removed = [];
        $kept = [];

        $templates = null;

        foreach ($changes as $n => $change) {
            $what = $change['kind'] ?? 'workflow';
            $notes = $what === 'notes';

            // (Read from the list itself: undoing a registration also settles the other changes to that case.)
            if (! empty($changes[$n]['undone']) || ($only !== null && $change['case'] !== (int) $only) || ($kind !== null && $what !== $kind)) {
                continue;
            }

            // A case the assistant registered is taken out of the register again, with everything the answer did to it.
            // The documents go back to being documents of the chat. Where someone has since added a document to the
            // folder, the case stays: deleting it would delete that document too.
            if ($what === 'case') {
                $case = LegalCase::find($change['case']);

                if ($case && (! $case->openTo($user) || $case->files()->whereNotIn('id', $change['files'] ?? [])->exists())) {
                    $kept[] = $change['name'];
                    $keptCase = true;

                    continue;
                }

                $case?->deleteWithFolder();
                foreach ($changes as $m => $other) {
                    if ($other['case'] === $change['case'] && ($other['kind'] ?? 'workflow') !== 'templates') {
                        $changes[$m]['undone'] = true;
                    }
                }
                $removed[] = $change['case'];
                ActivityLog::record('Case', 'Undid the assistant’s case registration', $change['name'], $user);

                continue;
            }

            // The firm's templates: they go back to how they were, unless someone has changed them since.
            if ($what === 'templates') {
                if (! $user->canManage() || Templates::mark(Templates::all() ?? []) !== $change['after']) {
                    $kept[] = $change['name'];
                    $keptTemplates = true;

                    continue;
                }

                FirmSetting::updateOrCreate(['key' => 'templates'], ['value' => $change['before']]);
                $changes[$n]['undone'] = true;
                $templates = $change['before'];
                ActivityLog::record('Settings', 'Undid the assistant’s template changes', '', $user);

                continue;
            }

            $case = LegalCase::find($change['case']);

            // Files the assistant took out of the folder go back into it, as long as they are still kept.
            if ($what === 'files') {
                $back = $case && $case->openTo($user)
                    ? ChatFile::whereKey($change['files'] ?? [])->where('removed_from', $case->id)->whereNull('legal_case_id')->get()
                    : collect();

                if ($back->isEmpty()) {
                    $kept[] = $change['name'];
                    $keptFiles = true;

                    continue;
                }

                $back->each->update(['legal_case_id' => $case->id, 'removed_from' => null, 'removed_at' => null]);
                $case->touch();
                $changes[$n]['undone'] = true;
                $restored[] = $case->id;
                ActivityLog::record('Files', 'Undid the assistant’s removal of files', $case->name.': '.$back->count().' '.Str::plural('file', $back->count()), $user);

                continue;
            }

            // Documents the assistant put in the folder leave it again and carry their earlier names. They stay
            // documents of the chat. One that a bundle has taken up since stays where it is.
            if ($what === 'filed') {
                $used = array_merge(...array_map(fn ($b) => array_column($b['rows'] ?? [], 'fileId'), $case?->bundles ?: [[]]));
                $out = $case && $case->openTo($user)
                    ? ChatFile::whereKey($change['files'] ?? [])->where('legal_case_id', $case->id)->get()->reject(fn (ChatFile $f) => in_array($f->id, $used, true))
                    : collect();

                if ($out->isEmpty()) {
                    $kept[] = $change['name'];
                    $keptFiled = true;

                    continue;
                }

                foreach ($out as $file) {
                    $file->update(['legal_case_id' => null, 'name' => $change['names'][$file->id] ?? $file->name]);
                }
                $case->touch();
                $changes[$n]['undone'] = true;
                $restored[] = $case->id;
                ActivityLog::record('Files', 'Undid the assistant’s filing of documents', $case->name.': '.$out->count().' '.Str::plural('file', $out->count()), $user);

                continue;
            }

            $bundles = $what === 'bundles';
            $mark = $case ? ($notes ? CaseNotes::mark($case->notes) : ($bundles ? Bundles::mark($case->bundles) : Workflow::mark($case->flow))) : null;

            if (! $case || ! $case->openTo($user) || $mark !== $change['after']) {
                $kept[] = $change['name'];
                $keptNotes = $notes;
                $keptBundles = $bundles;

                continue;
            }

            if ($notes) {
                $case->notes = $change['before'];
            } elseif ($bundles) {
                $case->bundles = $change['before'];
            } else {
                $case->flow = $change['before'];
            }
            $case->updated_at = now();
            $case->save();
            $changes[$n]['undone'] = true;
            $restored[] = $case->id;
            ActivityLog::record('Case', $notes ? 'Undid the assistant’s case notes' : ($bundles ? 'Undid the assistant’s bundle changes' : 'Undid the assistant’s workflow changes'), $case->name, $user);
        }

        if (! $restored && ! $removed && $templates === null) {
            throw ValidationException::withMessages(['changes' => ! $kept ? 'These changes were already undone.' : (! empty($keptCase)
                ? 'Documents have been added to the folder of “'.implode('”, “', $kept).'” since this answer, so the registration cannot be undone here. Delete the case on the Case screen instead.'
                : (! empty($keptFiled)
                ? 'The documents put in the folder of “'.implode('”, “', $kept).'” are no longer in it, or a bundle now uses them, so they cannot be taken out here. Change the folder on the Case screen instead.'
                : (! empty($keptFiles)
                ? 'The files removed from “'.implode('”, “', $kept).'” are no longer kept, so they cannot be put back. Upload them to the case folder again.'
                : (! empty($keptTemplates)
                ? 'The templates have been changed since this answer, so the answer’s changes cannot be undone in one go. Change the templates in Settings instead.'
                : (! empty($keptBundles)
                ? 'The bundles of “'.implode('”, “', $kept).'” have been changed since this answer, so the answer’s changes cannot be undone in one go. Change the bundles on the Case screen instead.'
                : (empty($keptNotes)
                ? 'The workflow of “'.implode('”, “', $kept).'” has been changed since this answer, so the answer’s changes cannot be undone in one go. Change the steps on the Case screen instead.'
                : 'The notes of “'.implode('”, “', $kept).'” have been changed since this answer, so the answer’s notes cannot be undone in one go. Change the notes on the Case screen instead.'))))))]);
        }

        $answer->update(['workflow_changes' => $changes]);

        return response()->json([
            'changes' => $answer->workflowChanges(),
            'cases' => LegalCase::with('files', 'people')->whereKey($restored)->get()->map->summary()->all(),
            // The templates as they now stand, when the answer's changes to them were undone.
            'templates' => $templates,
            // The cases that left the register because their registration was undone.
            'removed' => $removed,
            'kept' => $kept,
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
     * @return array{id: int, text: string, files: list<array>, answer: string, error: ?string, cut: bool}
     */
    private function turn(ChatMessage $question, ?ChatMessage $answer): array
    {
        // With no answer yet, the question says whether one is being written right now.
        $working = ! $answer && $question->working_at && $question->working_at->gt(LiveAnswer::cutoff());

        return [
            'id' => $question->id,
            'text' => $question->content,
            // A file that came with its case folder carries the folder's name.
            'files' => $question->files->map(fn (ChatFile $f) => $f->summary() + ['folder' => $f->pivot->folder])->all(),
            'answer' => $answer?->content ?? ($working ? (string) $question->so_far : ''),
            'error' => $answer ? $answer->error : ($working ? null : 'This question was not answered. Ask it again.'),
            // True while the answer is being written. Then "answer" is what has been written so far,
            // and "doing" the last lines of what the assistant said it was working on.
            'working' => $working,
            'doing' => $working ? ($question->doing ?? []) : [],
            'asked' => $question->created_at?->toIso8601String(),
            // The person stopped this answer before it was finished.
            'stopped' => $answer?->stop_reason === 'stopped',
            'cut' => in_array($answer?->stop_reason, ['max_tokens', 'model_context_window_exceeded'], true),
            // What the answer changed in cases, in their workflow or their notes, if anything.
            'changes' => $answer?->workflowChanges(),
            // The provisions the answer read in the law library.
            'library' => $answer?->library,
            // The cases the answer read in the firm's case bank, and the ones it added there.
            'bank' => $answer?->bank,
            'usage' => $answer?->input_tokens === null ? null : [
                'input' => (int) $answer->input_tokens,
                'cached' => (int) $answer->cache_read_tokens,
                'output' => (int) $answer->output_tokens,
                'usd' => $answer->cost_usd === null ? null : (float) $answer->cost_usd,
                'myr' => $answer->cost_usd === null || ! Firm::rate() ? null : round((float) $answer->cost_usd * Firm::rate(), 4),
            ],
        ];
    }
}
