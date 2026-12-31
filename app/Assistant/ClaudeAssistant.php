<?php

namespace App\Assistant;

use Anthropic\Beta\Messages\BetaRawContentBlockDeltaEvent;
use Anthropic\Beta\Messages\BetaTextDelta;
use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\AuthenticationException;
use Anthropic\Core\Exceptions\InternalServerException;
use Anthropic\Core\Exceptions\OverloadedException;
use Anthropic\Core\Exceptions\PaymentRequiredException;
use Anthropic\Core\Exceptions\PermissionDeniedException;
use Anthropic\Core\Exceptions\RateLimitException;
use Anthropic\Core\Exceptions\ServiceUnavailableException;
use Anthropic\Lib\Streaming\MessageAccumulator;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Asks Claude through the Anthropic API, from the server. The key never leaves the server.
 */
class ClaudeAssistant implements Assistant
{
    public function answer(string $system, array $messages, callable $onText): Reply
    {
        $key = config('assistant.key');

        if (! $key) {
            throw new AssistantError('The assistant is not connected yet. Add the Claude API key to the .env file on the server, then ask again.');
        }

        $text = '';

        try {
            $client = new Client(apiKey: $key, requestOptions: ['timeout' => 900.0, 'maxRetries' => 2]);

            // The beta call is used for one thing: if the model declines a question for policy
            // reasons, the API retries it on a fallback model instead of returning nothing.
            $stream = $client->beta->messages->createStream(
                maxTokens: config('assistant.max_tokens'),
                messages: $messages,
                model: config('assistant.model'),
                system: $system,
                outputConfig: ['effort' => config('assistant.effort')],
                // Lets the API reuse the earlier part of the conversation at a lower price.
                cacheControl: ['type' => 'ephemeral'],
                fallbacks: 'default',
                betas: ['server-side-fallback-2026-07-01'],
            );

            $whole = MessageAccumulator::forBetaMessages();

            foreach ($stream as $event) {
                $whole->accumulate($event);

                if ($event instanceof BetaRawContentBlockDeltaEvent && $event->delta instanceof BetaTextDelta) {
                    $text .= $event->delta->text;
                    $onText($event->delta->text);
                }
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
            );
        } catch (AssistantError $e) {
            throw $e;
        } catch (Throwable $e) {
            Log::error('Claude request failed', ['error' => $e::class, 'message' => $e->getMessage()]);

            throw new AssistantError($this->explain($e), $text, $e);
        }
    }

    private function explain(Throwable $e): string
    {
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
