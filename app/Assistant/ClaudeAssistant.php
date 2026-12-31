<?php

namespace App\Assistant;

use Anthropic\Beta\Messages\BetaRawContentBlockDeltaEvent;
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
    public function answer(string $system, array $messages, callable $onText, ?callable $onProgress = null): Reply
    {
        $key = config('assistant.key');

        if (! $key) {
            throw new AssistantError('The assistant is not connected yet. Add the Claude API key to the .env file on the server, then ask again.');
        }

        $text = '';

        try {
            // A chat with large files makes a large request.
            @ini_set('memory_limit', '1024M');

            $client = new Client(apiKey: $key, requestOptions: ['timeout' => 900.0, 'maxRetries' => 2]);

            $sent = array_map(fn (array $m) => ['role' => $m['role'], 'content' => self::content($m)], $messages);
            $titles = config('assistant.thinking_titles');
            $whole = MessageAccumulator::forBetaMessages();
            $heard = false;

            $read = function (bool $titles) use ($client, $system, $sent, $whole, $onText, $onProgress, &$text, &$heard): void {
                foreach ($this->stream($client, $system, $sent, $titles) as $event) {
                    $heard = true;
                    $whole->accumulate($event);

                    if (! $event instanceof BetaRawContentBlockDeltaEvent) {
                        continue;
                    }

                    if ($event->delta instanceof BetaTextDelta) {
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
                $read(false);
            }

            if (! $whole->isComplete()) {
                throw new AssistantError('The answer stopped before it was finished. Ask again.', $text);
            }

            $message = $whole->message();

            // The finished message is the record. It can differ from what was streamed
            // when a fallback model took over part-way through.
            $final = '';
            foreach ($message->content as $block) {
                if ($block->type === 'text') {
                    $final .= $block->text;
                }
            }

            return new Reply(
                text: $final,
                stopReason: $message->stopReason,
                model: $message->model,
                inputTokens: $message->usage->inputTokens + (int) $message->usage->cacheReadInputTokens + (int) $message->usage->cacheCreationInputTokens,
                outputTokens: $message->usage->outputTokens,
                cacheReadTokens: (int) $message->usage->cacheReadInputTokens,
                cacheWriteTokens: (int) $message->usage->cacheCreationInputTokens,
            );
        } catch (AssistantError $e) {
            throw $e;
        } catch (Throwable $e) {
            Log::error('Claude request failed', ['error' => $e::class, 'message' => $e->getMessage()]);

            throw new AssistantError($this->explain($e), $text, $e);
        }
    }

    /**
     * Sends the conversation and gives back the answer as a stream of events.
     *
     * The beta call is used for two things. If the model declines a question for policy reasons,
     * the API retries it on a fallback model instead of returning nothing. And with $titles, Claude
     * sends short lines saying what it is working on while it thinks, so the wait is not silent.
     *
     * @param  list<array<string, mixed>>  $sent
     * @return iterable<mixed>
     */
    private function stream(Client $client, string $system, array $sent, bool $titles): iterable
    {
        return $client->beta->messages->createStream(...self::request($system, $sent, $titles));
    }

    /**
     * What is sent to Claude, under the PHP SDK's names.
     *
     * @param  list<array<string, mixed>>  $sent
     * @return array<string, mixed>
     */
    public static function request(string $system, array $sent, bool $titles): array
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
            $data = $file->sentContents();

            if ($data === null) {
                $blocks[] = ['type' => 'text', 'text' => 'The attached file "'.$file->name.'" is no longer on the server and could not be read.'];
            } elseif ($file->kind === 'pdf') {
                $blocks[] = ['type' => 'document', 'title' => $file->name, 'source' => ['type' => 'base64', 'mediaType' => 'application/pdf', 'data' => base64_encode($data)]];
            } elseif ($file->kind === 'image') {
                $blocks[] = ['type' => 'text', 'text' => 'Attached picture: '.$file->name];
                $blocks[] = ['type' => 'image', 'source' => ['type' => 'base64', 'mediaType' => $file->sent_mime, 'data' => base64_encode($data)]];
            } else {
                $blocks[] = ['type' => 'text', 'text' => 'Attached file: '.$file->name."\n\n".$data."\n\nEnd of attached file: ".$file->name];
            }
        }

        $blocks[] = ['type' => 'text', 'text' => $message['content']];

        return $blocks;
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
