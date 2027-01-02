<?php

namespace App\Assistant;

use Anthropic\Beta\Messages\BetaRawContentBlockDeltaEvent;
use Anthropic\Beta\Messages\BetaRawMessageStartEvent;
use Anthropic\Beta\Messages\BetaTextDelta;
use Anthropic\Beta\Messages\BetaThinkingDelta;
use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\AuthenticationException;
use Anthropic\Core\Exceptions\BadRequestException;
use Anthropic\Core\Exceptions\ContentTooLargeException;
use Anthropic\Core\Exceptions\InternalServerException;
use Anthropic\Core\Exceptions\OverloadedException;
use Anthropic\Core\Exceptions\PaymentRequiredException;
use Anthropic\Core\Exceptions\PermissionDeniedException;
use Anthropic\Core\Exceptions\RateLimitException;
use Anthropic\Core\Exceptions\ServiceUnavailableException;
use Anthropic\Lib\Streaming\MessageAccumulator;
use App\Models\ChatFile;
use App\Support\Firm;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Asks Claude through the Anthropic API, from the server. The key never leaves the server.
 */
class ClaudeAssistant implements Assistant
{
    /** How many times in one answer Claude may come back with tool calls. After that it is told to finish in words. */
    private const TOOL_ROUNDS = 24;

    public function answer(string $system, array $messages, callable $onText, ?callable $onProgress = null, ?Tools $tools = null): Reply
    {
        $key = config('assistant.key');

        if (! $key) {
            throw new AssistantError('The assistant is not connected yet. Add the Claude API key to the .env file on the server, then ask again.');
        }

        $text = '';
        // What the requests that have finished used, and the start of the one under way. Both are needed
        // when the person stops the answer: a stopped answer has still cost what it read.
        $used = ['input' => 0, 'output' => 0, 'read' => 0, 'write' => 0, 'usd' => 0.0];
        $began = null;
        $model = null;
        $held = null;

        try {
            // A chat with large files makes a large request.
            @ini_set('memory_limit', '1024M');

            $client = $this->client($key);

            $sent = array_map(fn (array $m) => ['role' => $m['role'], 'content' => self::content($m)], $messages);
            $titles = (bool) config('assistant.thinking_titles');
            $offered = $tools?->definitions() ?? [];

            // An answer is one request, unless Claude uses a tool: then the tool is run here, its result goes
            // back, and Claude carries on in a further request. What it writes in each of them is one answer.
            $parts = [];
            $rounds = 0;

            while (true) {
                $whole = MessageAccumulator::forBetaMessages();
                $heard = false;
                $said = false;
                $closing = $rounds >= self::TOOL_ROUNDS;

                $read = function (bool $titles) use ($client, $system, &$sent, $offered, $closing, $whole, $onText, $onProgress, &$text, &$heard, &$said, &$began): void {
                    foreach ($this->stream($client, $system, $sent, $titles, $offered, $closing) as $event) {
                        $heard = true;
                        $whole->accumulate($event);

                        if ($event instanceof BetaRawMessageStartEvent) {
                            $began = $event->message;
                        }

                        if (! $event instanceof BetaRawContentBlockDeltaEvent) {
                            continue;
                        }

                        if ($event->delta instanceof BetaTextDelta) {
                            // What Claude writes after using a tool starts a new paragraph.
                            if (! $said && $text !== '' && $event->delta->text !== '') {
                                $text .= "\n\n";
                                $onText("\n\n");
                            }
                            $said = $said || $event->delta->text !== '';
                            $text .= $event->delta->text;
                            $onText($event->delta->text);
                        } elseif ($onProgress) {
                            // While Claude thinks it sends short lines saying what it is working on, and empty ones in between.
                            $line = $event->delta instanceof BetaThinkingDelta ? trim($event->delta->thinking) : '';
                            $onProgress($line === '' ? null : $line);
                        }
                    }
                };

                try {
                    $read($titles);
                } catch (BadRequestException $e) {
                    // The lines about what Claude is working on are a beta feature. If the API will not take
                    // the request with them, the question is asked again without them.
                    if (! $titles || $heard || ! preg_match('/thinking|display|titles|beta/i', $e->getMessage())) {
                        throw $e;
                    }

                    Log::warning('Claude refused the request with thinking titles; asked again without them', ['message' => $e->getMessage()]);
                    $titles = false;
                    $read(false);
                }

                if (! $whole->isComplete()) {
                    throw new AssistantError('The answer stopped before it was finished. Ask again.', $text);
                }

                $message = $whole->message();

                // The finished message is the record. It can differ from what was streamed
                // when a fallback model took over part-way through.
                $final = '';
                $calls = [];
                foreach ($message->content as $block) {
                    if ($block->type === 'text') {
                        $final .= $block->text;
                    } elseif ($block->type === 'tool_use') {
                        $calls[] = $block;
                    }
                }
                if (trim($final) !== '') {
                    $parts[] = $final;
                }

                $input = $message->usage->inputTokens + (int) $message->usage->cacheReadInputTokens + (int) $message->usage->cacheCreationInputTokens;
                $cost = Cost::of(new Reply('', null, $message->model, $input, $message->usage->outputTokens, (int) $message->usage->cacheReadInputTokens, (int) $message->usage->cacheCreationInputTokens));
                $used['input'] += $input;
                $used['output'] += $message->usage->outputTokens;
                $used['read'] += (int) $message->usage->cacheReadInputTokens;
                $used['write'] += (int) $message->usage->cacheCreationInputTokens;
                $used['usd'] = $cost === null || $used['usd'] === null ? null : $used['usd'] + $cost;
                $model = $message->model;
                $held = $input + $message->usage->outputTokens;
                $began = null;

                if ($message->stopReason !== 'tool_use' || ! $tools || ! $calls || $closing) {
                    break;
                }

                // Claude's turn goes back exactly as it came, followed by what each tool call did.
                $rounds++;
                $results = [];
                $opened = [];
                foreach ($calls as $call) {
                    $done = $rounds >= self::TOOL_ROUNDS
                        ? ['text' => 'Not done. No more tools can be used in this answer. Tell the lawyer what was done and what is left, and offer to carry on in the next question.', 'error' => true]
                        : $tools->run($call->name, $call->input);
                    $results[] = ['type' => 'tool_result', 'toolUseID' => $call->id, 'content' => $done['text'], 'isError' => $done['error']];
                    // A document a tool opened follows the results, as if it had been attached.
                    array_push($opened, ...($done['blocks'] ?? []));
                    if ($onProgress) {
                        $onProgress(null);
                    }
                }
                $tools->settled();
                // A tool can bring more tools with it: once a case is registered, the tools for its workflow are offered.
                $offered = $tools->definitions();

                $sent[] = ['role' => 'assistant', 'content' => $message->content];
                $sent[] = ['role' => 'user', 'content' => array_merge($results, $opened)];
            }

            return new Reply(
                text: implode("\n\n", $parts),
                stopReason: $message->stopReason,
                model: $message->model,
                inputTokens: $used['input'],
                outputTokens: $used['output'],
                cacheReadTokens: $used['read'],
                cacheWriteTokens: $used['write'],
                costUsd: $used['usd'] === null ? null : round($used['usd'], 6),
                contextTokens: $input + $message->usage->outputTokens,
            );
        } catch (Stopped $e) {
            // The request under way when the answer was stopped had read its input; how much it had written is not
            // reported until a request ends, so what is counted for a stopped answer is a little under what it cost.
            if ($began) {
                $input = $began->usage->inputTokens + (int) $began->usage->cacheReadInputTokens + (int) $began->usage->cacheCreationInputTokens;
                $cost = Cost::of(new Reply('', null, $began->model, $input, (int) $began->usage->outputTokens, (int) $began->usage->cacheReadInputTokens, (int) $began->usage->cacheCreationInputTokens));
                $used['input'] += $input;
                $used['output'] += (int) $began->usage->outputTokens;
                $used['read'] += (int) $began->usage->cacheReadInputTokens;
                $used['write'] += (int) $began->usage->cacheCreationInputTokens;
                $used['usd'] = $cost === null || $used['usd'] === null ? null : $used['usd'] + $cost;
                $model = $began->model;
            }

            throw new Stopped($text, $used['input'] === 0 ? null : new Reply(
                text: $text,
                stopReason: 'stopped',
                model: $model,
                inputTokens: $used['input'],
                outputTokens: $used['output'],
                cacheReadTokens: $used['read'],
                cacheWriteTokens: $used['write'],
                costUsd: $used['usd'] === null ? null : round($used['usd'], 6),
                contextTokens: $began ? $input + (int) $began->usage->outputTokens : $held,
            ));
        } catch (AssistantError $e) {
            throw $e;
        } catch (Throwable $e) {
            Log::error('Claude request failed', ['error' => $e::class, 'message' => $e->getMessage()]);

            throw new AssistantError($this->explain($e), $text, $e);
        }
    }

    protected function client(string $key): Client
    {
        return new Client(apiKey: $key, requestOptions: ['timeout' => 900.0, 'maxRetries' => 2]);
    }

    /**
     * Sends the conversation and gives back the answer as a stream of events.
     *
     * The beta call is used for two things. If the model declines a question for policy reasons,
     * the API retries it on a fallback model instead of returning nothing. And with $titles, Claude
     * sends short lines saying what it is working on while it thinks, so the wait is not silent.
     *
     * @param  list<array<string, mixed>>  $sent
     * @param  list<array<string, mixed>>  $tools
     * @return iterable<mixed>
     */
    protected function stream(Client $client, string $system, array $sent, bool $titles, array $tools = [], bool $closing = false): iterable
    {
        return $client->beta->messages->createStream(...self::request($system, $sent, $titles, $tools, $closing));
    }

    /**
     * What is sent to Claude, under the PHP SDK's names.
     *
     * @param  list<array<string, mixed>>  $sent
     * @param  list<array<string, mixed>>  $tools  What Claude may do on the server while it answers.
     * @param  bool  $closing  True when Claude has used its tools as often as one answer allows, and must now finish in words.
     * @return array<string, mixed>
     */
    public static function request(string $system, array $sent, bool $titles, array $tools = [], bool $closing = false): array
    {
        $model = Firm::model();
        $request = [
            'maxTokens' => config('assistant.max_tokens'),
            'messages' => $sent,
            'model' => $model,
            'system' => $system,
            'outputConfig' => ['effort' => config('assistant.effort')],
            'thinking' => $titles ? ['type' => 'adaptive', 'display' => 'titles'] : ['type' => 'adaptive'],
            // Lets the API reuse the earlier part of the conversation at a lower price.
            'cacheControl' => ['type' => 'ephemeral'],
        ];
        $betas = $titles ? ['thinking-display-titles-2026-12-01'] : [];

        // If a safety check declines the request, the API asks another model. Haiku has no such fallback.
        if (! str_contains($model, 'haiku')) {
            $request['fallbacks'] = 'default';
            $betas[] = 'server-side-fallback-2026-07-01';
        }
        if ($betas) {
            $request['betas'] = $betas;
        }
        if ($tools) {
            $request['tools'] = $tools;
            if ($closing) {
                $request['toolChoice'] = ['type' => 'none'];
            }
        }

        return $request;
    }

    /**
     * A question as Claude gets it: the details of its case if a case folder came with it, its files, each under its name, then the question.
     * The array keys are the PHP SDK's (camelCase); it sends them on in the API's own form.
     *
     * @param  array{role: string, content: string, files?: list<ChatFile>, context?: string}  $message
     * @return string|list<array<string, mixed>>
     */
    public static function content(array $message): string|array
    {
        if (empty($message['files']) && empty($message['context'])) {
            return $message['content'];
        }

        $blocks = [];

        if (! empty($message['context'])) {
            $blocks[] = ['type' => 'text', 'text' => $message['context']];
        }

        foreach ($message['files'] ?? [] as $file) {
            array_push($blocks, ...self::fileBlocks($file));
        }

        $blocks[] = ['type' => 'text', 'text' => $message['content']];

        return $blocks;
    }

    /**
     * One file as Claude gets it, under its name.
     *
     * @return list<array<string, mixed>>
     */
    public static function fileBlocks(ChatFile $file): array
    {
        $data = $file->sentContents();

        if ($data === null) {
            return [['type' => 'text', 'text' => 'The attached file "'.$file->name.'" is no longer on the server and could not be read.']];
        }
        if ($file->kind === 'pdf') {
            return [['type' => 'document', 'title' => $file->name, 'source' => ['type' => 'base64', 'mediaType' => 'application/pdf', 'data' => base64_encode($data)]]];
        }
        if ($file->kind === 'image') {
            return [
                ['type' => 'text', 'text' => 'Attached picture: '.$file->name],
                ['type' => 'image', 'source' => ['type' => 'base64', 'mediaType' => $file->sent_mime, 'data' => base64_encode($data)]],
            ];
        }

        return [['type' => 'text', 'text' => 'Attached file: '.$file->name."\n\n".$data."\n\nEnd of attached file: ".$file->name]];
    }

    private function explain(Throwable $e): string
    {
        $said = strtolower($e->getMessage());

        if ($e instanceof ContentTooLargeException || str_contains($said, 'request_too_large')) {
            return 'The files in this chat are too large to send together. Start a new chat and attach fewer or smaller files.';
        }

        if ($e instanceof BadRequestException) {
            if (str_contains($said, 'prompt is too long') || str_contains($said, 'context window')) {
                return 'This chat and its files are longer than Claude can read at once. Start a new chat and attach fewer pages.';
            }
            if (str_contains($said, 'pdf') || str_contains($said, 'document')) {
                return 'Claude could not read one of the PDF files. It may be damaged, protected, or have more than '.config('assistant.files.pdf_pages').' pages across the chat. Start a new chat and attach a smaller or re-saved PDF.';
            }
            if (str_contains($said, 'image')) {
                return 'Claude could not read one of the pictures. Save it again as JPG or PNG, then attach it in a new chat.';
            }
        }

        if ($e instanceof APIStatusException && str_contains(strtolower($e->getMessage()), 'credit balance')) {
            return 'The Claude account has no credit left. Add credit in the Claude Console, then ask again.';
        }

        return match (true) {
            $e instanceof AuthenticationException, $e instanceof PermissionDeniedException => 'The Claude API key was not accepted. Check the key in the .env file on the server.',
            $e instanceof PaymentRequiredException => 'The Claude account has no credit left. Add credit in the Claude Console, then ask again.',
            $e instanceof RateLimitException => 'Claude is receiving too many requests from this account. Wait a minute, then ask again.',
            $e instanceof OverloadedException, $e instanceof InternalServerException, $e instanceof ServiceUnavailableException => 'Claude is busy right now. Ask again in a moment.',
            $e instanceof APIConnectionException => 'The server could not reach Claude. Check the server’s internet connection, then ask again.',
            default => 'Claude returned an error, so this question was not answered. Ask again. The details are in the server log.',
        };
    }
}
