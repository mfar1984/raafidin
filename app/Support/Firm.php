<?php

namespace App\Support;

use App\Models\FirmSetting;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * The firm's own settings, as saved on the Settings screen: General, Security and AI.
 * A setting that was never saved has the value given here.
 */
class Firm
{
    public const GROUPS = ['general', 'security', 'ai'];

    /** The model each choice on the AI tab stands for. */
    public const MODELS = ['opus' => 'claude-opus-5-6', 'sonnet' => 'claude-sonnet-5-6', 'haiku' => 'claude-haiku-5-5'];

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function defaults(): array
    {
        $model = (string) config('assistant.model');
        // In thousands of tokens. A figure set in the server's own file is kept even when the screen does not offer it.
        $archive = (string) (config('assistant.archive_after_tokens') / 1000);

        return [
            'general' => [
                'firm' => config('app.name'), 'bc' => '', 'sst' => '', 'tin' => '', 'type' => '',
                'addr' => '', 'postcode' => '', 'city' => '', 'state' => '',
                'email' => '', 'phone' => '', 'fax' => '', 'wa' => '', 'person' => '', 'web' => '',
                // What the letterhead and the foot of a letter carry.
                'tagline' => '', 'hours' => '', 'refformat' => '', 'signatory' => '', 'signtitle' => '', 'partners' => '',
                'tz' => 'kl', 'datefmt' => 'long', 'timefmt' => '12', 'week' => 'mon', 'lang' => 'en',
            ],
            'security' => [
                'timeout' => (string) config('firm.idle_minutes'), 'pwlen' => (string) config('firm.password_min'),
                'caseaccess' => 'all', 'admin' => 'admin',
                'maint' => false, 'maintmsg' => 'The assistant is being updated. Please try again shortly.',
                'backup' => 'day', 'keep' => 'ever',
            ],
            'ai' => [
                'model' => str_contains($model, 'sonnet') ? 'sonnet' : (str_contains($model, 'haiku') ? 'haiku' : 'opus'),
                'limit' => 'none', 'rate' => config('assistant.myr_rate') ? (string) config('assistant.myr_rate') : '',
                'kbfirst' => true, 'draft' => 'auto', 'anslang' => 'same', 'courtlang' => 'both',
                'rules' => "Address clients as tuan or puan.\nMark every draft as a draft until a lawyer has checked it.",
                'note' => 'General information on Malaysian law, not legal advice. Check each source before you rely on it.',
                'archive' => $archive,
                // The memories the assistant works from: the law library, the notes of each case, the firm's drafting guides, its case bank.
                'library' => true, 'casenotes' => true, 'guides' => true, 'casebank' => true,
                // Off: a case folder's files all go to the assistant. On: it gets their descriptions and opens the ones a question needs.
                'lean' => false,
                // How often the law library is checked against the publishers' websites: off, week or month.
                'lawcheck' => 'month',
            ],
        ];
    }

    /**
     * What each field of a group may hold.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function rules(string $group): array
    {
        $text = fn (int $max) => ['present', 'nullable', 'string', 'max:'.$max];
        $one = fn (string ...$of) => ['required', Rule::in($of)];

        return match ($group) {
            'general' => [
                'firm' => ['required', 'string', 'max:120'],
                'bc' => $text(60), 'sst' => $text(60), 'tin' => $text(60), 'type' => ['present', 'nullable', Rule::in(['', 'sole', 'partnership', 'llp'])],
                'addr' => $text(300), 'postcode' => $text(10), 'city' => $text(80), 'state' => $text(40),
                'email' => ['present', 'nullable', 'email', 'max:200'], 'phone' => $text(40), 'fax' => $text(40), 'wa' => $text(40),
                'person' => $text(120), 'web' => $text(200),
                'tagline' => ['sometimes', 'nullable', 'string', 'max:120'], 'hours' => ['sometimes', 'nullable', 'string', 'max:120'],
                'refformat' => ['sometimes', 'nullable', 'string', 'max:80'], 'signatory' => ['sometimes', 'nullable', 'string', 'max:120'],
                'signtitle' => ['sometimes', 'nullable', 'string', 'max:120'], 'partners' => ['sometimes', 'nullable', 'string', 'max:1200'],
                'tz' => $one('kl', 'kch'), 'datefmt' => $one('long', 'dmy', 'iso'), 'timefmt' => $one('12', '24'), 'week' => $one('mon', 'sun'), 'lang' => $one('en', 'ms'),
            ],
            'security' => [
                'timeout' => ['required', 'integer', 'min:5', 'max:480'], 'pwlen' => $one('10', '12', '14'),
                'caseaccess' => $one('all', 'members'), 'admin' => $one('admin', 'partners'),
                'maint' => ['required', 'boolean'], 'maintmsg' => ['required', 'string', 'max:200'],
                'backup' => $one('day', 'week', 'off'), 'keep' => $one('ever', '7', '3', '1'),
            ],
            'ai' => [
                'model' => $one('opus', 'sonnet', 'haiku'), 'limit' => $one('none', '200', '500', '1000'),
                'rate' => ['present', 'nullable', 'numeric', 'min:1', 'max:20', 'required_unless:limit,none'],
                'kbfirst' => ['required', 'boolean'], 'draft' => $one('auto', 'ask', 'always'),
                'anslang' => $one('same', 'en', 'ms'), 'courtlang' => $one('both', 'ms', 'en'),
                'rules' => $text(4000), 'note' => $text(300), 'archive' => ['required', 'numeric', 'min:1', 'max:900'],
                'library' => ['sometimes', 'boolean'], 'casenotes' => ['sometimes', 'boolean'], 'guides' => ['sometimes', 'boolean'], 'casebank' => ['sometimes', 'boolean'], 'lean' => ['sometimes', 'boolean'],
                'lawcheck' => ['sometimes', Rule::in(['off', 'week', 'month'])],
            ],
        };
    }

    /**
     * One group of settings, saved values over the defaults.
     *
     * @return array<string, mixed>
     */
    public static function group(string $group): array
    {
        return self::everything()[$group];
    }

    /**
     * One setting, named as "group.field".
     */
    public static function get(string $name): mixed
    {
        [$group, $field] = explode('.', $name, 2);

        return self::everything()[$group][$field] ?? null;
    }

    public static function name(): string
    {
        return (string) self::get('general.firm');
    }

    /**
     * The id of the Claude model to ask. The model in .env is kept when it is of the kind chosen on the AI tab,
     * so a server pinned to a particular version stays on it.
     */
    public static function model(): string
    {
        $kind = self::get('ai.model');
        $set = (string) config('assistant.model');

        return str_contains($set, (string) $kind) ? $set : (self::MODELS[$kind] ?? $set);
    }

    /**
     * Tokens a chat may hold before its earlier part is archived.
     */
    public static function archiveAfter(): int
    {
        return (int) round((float) self::get('ai.archive') * 1000);
    }

    /**
     * Ringgit for one US dollar, or null when the firm has not given a rate.
     */
    public static function rate(): ?float
    {
        $rate = (float) self::get('ai.rate');

        return $rate > 0 ? $rate : null;
    }

    public static function timezone(): string
    {
        return self::get('general.tz') === 'kch' ? 'Asia/Kuching' : 'Asia/Kuala_Lumpur';
    }

    /**
     * Read once for each request.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function everything(): array
    {
        if (app()->bound('firm.settings')) {
            return app('firm.settings');
        }

        $all = self::defaults();
        try {
            foreach (FirmSetting::whereIn('key', self::GROUPS)->get() as $saved) {
                // Only fields this version knows are taken, so an old save cannot bring in a value that no longer fits.
                $all[$saved->key] = array_merge($all[$saved->key], array_intersect_key((array) $saved->value, $all[$saved->key]));
            }
        } catch (Throwable) {
            // Before the tables exist, for example while the app is being installed, the defaults apply.
            return $all;
        }
        app()->instance('firm.settings', $all);

        return $all;
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public static function save(string $group, array $values): void
    {
        // A field that was not sent keeps the value it had.
        FirmSetting::updateOrCreate(['key' => $group], ['value' => array_intersect_key(array_merge(self::group($group), $values), self::defaults()[$group])]);
        app()->forgetInstance('firm.settings');
    }
}
