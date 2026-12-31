<?php

namespace App\Support;

use App\Assistant\Cost;
use App\Assistant\Reply;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * What the firm has spent on Claude. Each answer adds one line, which stays when its chat is deleted.
 */
class Spend
{
    public static function record(?User $user, Reply $reply): void
    {
        DB::table('ai_usage')->insert([
            'user_id' => $user?->id,
            'model' => $reply->model,
            'input_tokens' => (int) $reply->inputTokens,
            'output_tokens' => (int) $reply->outputTokens,
            'cost_usd' => Cost::of($reply),
            'created_at' => now(),
        ]);
    }

    /**
     * This calendar month, for the whole firm.
     *
     * @return array{usd: float, myr: ?float, answers: int, limit: ?int, people: list<array{name: string, usd: float, answers: int}>}
     */
    public static function month(): array
    {
        $rows = DB::table('ai_usage')->leftJoin('users', 'users.id', '=', 'ai_usage.user_id')
            ->where('ai_usage.created_at', '>=', now()->startOfMonth())
            ->groupBy('ai_usage.user_id', 'users.name')
            ->selectRaw('users.name as name, coalesce(sum(ai_usage.cost_usd), 0) as usd, count(*) as answers')
            ->orderByDesc('usd')->get();
        $usd = round((float) $rows->sum('usd'), 4);
        $rate = Firm::rate();
        $limit = Firm::get('ai.limit');

        return [
            'usd' => $usd,
            'myr' => $rate ? round($usd * $rate, 2) : null,
            'answers' => (int) $rows->sum('answers'),
            'limit' => $limit === 'none' ? null : (int) $limit,
            'people' => $rows->map(fn ($row) => ['name' => $row->name ?? 'Someone no longer here', 'usd' => round((float) $row->usd, 4), 'answers' => (int) $row->answers])->all(),
        ];
    }

    /**
     * Has the firm reached the monthly limit it set? The limit is in ringgit, so it needs the exchange rate.
     */
    public static function overLimit(): bool
    {
        $limit = Firm::get('ai.limit');
        $rate = Firm::rate();
        if ($limit === 'none' || ! $rate) {
            return false;
        }

        $usd = (float) DB::table('ai_usage')->where('created_at', '>=', now()->startOfMonth())->sum('cost_usd');

        return $usd * $rate >= (int) $limit;
    }
}
