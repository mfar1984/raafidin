<?php

namespace App\Assistant;

/**
 * What an answer cost, worked out from the tokens it used and the list prices in config/assistant.php.
 * It is an estimate for the screen: the bill in the Claude Console is the record.
 */
class Cost
{
    /**
     * @return float|null US dollars, or null when there is no price for the model.
     */
    public static function of(Reply $reply): ?float
    {
        if ($reply->costUsd !== null) {
            return $reply->costUsd;
        }

        $price = self::price($reply->model);

        if (! $price || $reply->inputTokens === null || $reply->outputTokens === null) {
            return null;
        }

        // Some models cost more for a long prompt: the whole request is then charged at the higher prices.
        if (isset($price['over']) && $reply->inputTokens > $price['over']['tokens']) {
            $price = $price['over'];
        }

        $read = (int) $reply->cacheReadTokens;
        $write = (int) $reply->cacheWriteTokens;
        $plain = max(0, $reply->inputTokens - $read - $write);

        return round(($plain * $price['input'] + $read * $price['cache_read'] + $write * $price['cache_write'] + $reply->outputTokens * $price['output']) / 1_000_000, 6);
    }

    /**
     * The prices for a model, in US dollars for a million tokens.
     *
     * @return array{input: float, output: float, cache_read: float, cache_write: float}|null
     */
    public static function price(?string $model): ?array
    {
        if (! $model) {
            return null;
        }

        $prices = config('assistant.prices', []);

        if (isset($prices[$model])) {
            return $prices[$model];
        }

        // An id with something after the name, such as a date, is priced as the name it starts with.
        foreach ($prices as $name => $price) {
            if (str_starts_with($model, $name.'-')) {
                return $price;
            }
        }

        return null;
    }
}
