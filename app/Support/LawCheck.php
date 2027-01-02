<?php

namespace App\Support;

use App\Models\ActivityLog;
use App\Models\FirmSetting;
use App\Models\Law;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Checks the law library against the publishers: for each law, whether the official website still has
 * the very file the library's text was taken from.
 *
 * It only looks. It reads the publisher's list or page and asks for the size and date of the file, never the
 * file itself, and it waits between requests as each site asks. It does not change the text of a law: a text
 * that has changed at the publisher is marked, so that people and the assistant know it may be out of date,
 * until a new law file is brought in.
 *
 * A check runs in short steps, so that it can be driven from the screen or from the scheduler, stopped and
 * carried on. Where it has got to is kept in the firm's settings.
 */
class LawCheck
{
    /** How the check names itself to the publishers. It says nothing about the firm. */
    public const AGENT = 'Mozilla/5.0 (compatible; law-library-check/1.0)';

    /** Seconds between two requests to one publisher. The Sabah site asks robots for ten. */
    public const PAUSE = ['lom.agc.gov.my' => 2, 'lawnet.sarawak.gov.my' => 2, 'sagc.sabah.gov.my' => 10];

    private const SARAWAK = 'lawnet.sarawak.gov.my';

    private const SABAH = 'sagc.sabah.gov.my';

    /** The list of Ordinances in force. "&sr=" and a number gives the page that starts after that many. */
    private const SARAWAK_LIST = 'https://lawnet.sarawak.gov.my/lawnet/Law/TLnetPublishedOrdList.jsp?LTyp=All';

    private const KEY = 'lawcheck';

    /** @var array<string, array<string, mixed>>|null */
    private static ?array $sources = null;

    /**
     * Where each law's text was taken from, by the law's short name: the publisher's site, the file or the
     * page that links it, and the size of the file as it was fetched.
     *
     * @return array<string, array{host: string, file?: string, page?: string, bytes?: int}>
     */
    public static function sources(): array
    {
        if (self::$sources === null) {
            $file = LawLibrary::dir().'/sources.json';
            $read = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
            self::$sources = is_array($read) ? $read : [];
        }

        return self::$sources;
    }

    /** Seconds to wait before a publisher is asked again. */
    private static function pause(string $host): float
    {
        $set = config('assistant.law_check_pause');

        return $set !== null ? (float) $set : (float) (self::PAUSE[$host] ?? 2);
    }

    /** Forgets the sources read from the file, for a test that writes its own. */
    public static function forget(): void
    {
        self::$sources = null;
    }

    /**
     * @return array<string, mixed>
     */
    public static function state(): array
    {
        return (FirmSetting::find(self::KEY)?->value ?? []) + ['status' => 'idle', 'queue' => [], 'total' => 0, 'next' => [], 'found' => [], 'listed' => null, 'listAt' => 0, 'started' => null, 'by' => null, 'last' => null];
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private static function save(array $state): void
    {
        FirmSetting::updateOrCreate(['key' => self::KEY], ['value' => $state]);
    }

    public static function running(): bool
    {
        return self::state()['status'] === 'running';
    }

    /**
     * Is an automatic check due, by what the firm chose on the AI tab?
     */
    public static function due(): bool
    {
        $every = ['week' => 7, 'month' => 30][Firm::get('ai.lawcheck')] ?? null;
        $last = self::state()['last']['at'] ?? null;

        return $every !== null && Law::query()->exists() && ($last === null || Carbon::parse($last)->lte(now()->subDays($every)));
    }

    /**
     * Starts a check of every law in the library. One that is already under way carries on instead.
     *
     * @return array<string, mixed> How far it has got, as progress() gives it.
     */
    public static function start(?User $by = null): array
    {
        $state = self::state();

        if ($state['status'] !== 'running') {
            $slugs = Law::orderBy('id')->pluck('slug')->all();
            self::save(['status' => 'running', 'queue' => $slugs, 'total' => count($slugs), 'next' => [], 'found' => [], 'listed' => null, 'listAt' => 0,
                'started' => now()->toIso8601String(), 'by' => $by?->name, 'last' => $state['last']]);
        }

        return self::progress();
    }

    /**
     * Stops the check where it is. What it found so far stays.
     *
     * @return array<string, mixed>
     */
    public static function stop(): array
    {
        $state = self::state();

        if ($state['status'] === 'running') {
            self::save(['status' => 'idle', 'queue' => [], 'found' => [], 'listed' => null] + $state);
        }

        return self::progress();
    }

    /**
     * Works on the check for about this long, then says how far it has got. Only one step works at a time:
     * a second one, from another screen or from the scheduler, finds the first at work and only reports.
     *
     * @return array<string, mixed>
     */
    public static function step(float $seconds = 4.0): array
    {
        $lock = Cache::lock('law-library-check', 240);

        if (! $lock->get()) {
            return self::progress();
        }

        try {
            $until = microtime(true) + $seconds;

            while (true) {
                $state = self::state();

                if ($state['status'] !== 'running') {
                    break;
                }
                if (! $state['queue']) {
                    self::finish($state);

                    break;
                }

                // The first law in the queue whose publisher may be asked again now.
                $now = microtime(true);
                $pick = null;
                $soonest = null;
                $seen = [];
                foreach ($state['queue'] as $i => $slug) {
                    $host = self::sources()[$slug]['host'] ?? '';
                    if (isset($seen[$host])) {
                        continue;
                    }
                    $seen[$host] = true;
                    $ready = (float) ($state['next'][$host] ?? 0);
                    if ($ready <= $now) {
                        $pick = $i;

                        break;
                    }
                    $soonest = $soonest === null ? $ready : min($soonest, $ready);
                }

                if ($pick === null) {
                    if ($soonest > $until) {
                        break;
                    }
                    usleep((int) max(50000, ($soonest - $now) * 1000000));

                    continue;
                }

                self::save(self::work($state, $pick));

                if (microtime(true) >= $until) {
                    break;
                }
            }
        } finally {
            $lock->release();
        }

        return self::progress();
    }

    /**
     * One request for one law, and what follows from the answer.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    private static function work(array $state, int $pick): array
    {
        $slug = $state['queue'][$pick];
        $law = Law::where('slug', $slug)->first();
        $source = self::sources()[$slug] ?? null;
        $host = $source['host'] ?? '';
        $done = function () use (&$state, $pick): array {
            array_splice($state['queue'], $pick, 1);

            return $state;
        };
        $asked = function () use (&$state, $host): void {
            $state['next'][$host] = microtime(true) + self::pause($host);
        };

        if (! $law) {
            return $done();
        }
        if (! $source) {
            self::mark($law, 'unknown', 'No address at the publisher is recorded for this text, so it is not checked automatically.');

            return $done();
        }

        $base = (array) ($law->check_base ?? []);

        // Sarawak LawNet lists its Ordinances twenty to a page, with the file of each. The pages are read once for the
        // whole check. A list that cannot be read, or that names few of the files the library came from, is not relied
        // on: each file is then only asked about.
        if ($host === self::SARAWAK && $state['listed'] !== false && $state['listAt'] !== null) {
            $page = self::get(self::SARAWAK_LIST.'&sr='.(int) $state['listAt']);
            $asked();
            $have = is_array($state['listed']) ? $state['listed'] : [];
            $names = $page === null ? [] : array_map(fn (string $href) => self::name($href),
                preg_match_all('/href="([^"]*lawnet_file\/Ordinance\/[^"]+\.pdf)"/i', $page, $m) ? $m[1] : []);
            $new = array_values(array_diff(array_unique($names), $have));
            $state['listed'] = array_merge($have, $new);
            $state['listAt'] = $new && $state['listAt'] < 1000 ? $state['listAt'] + 20 : null;

            if ($page === null) {
                $state['listed'] = false;
            } elseif ($state['listAt'] === null) {
                $ours = array_map(fn (array $src) => self::name((string) ($src['file'] ?? '')), array_filter(self::sources(), fn (array $src) => ($src['host'] ?? '') === self::SARAWAK));
                if (count(array_intersect($ours, $state['listed'])) * 2 < count($ours)) {
                    $state['listed'] = false;
                }
            }

            return $state;
        }
        if ($host === self::SARAWAK && is_array($state['listed']) && empty($base['unlisted']) && ! in_array(self::name((string) $source['file']), $state['listed'], true)) {
            self::mark($law, 'changed', 'Sarawak LawNet no longer lists the file this text was taken from. It may have published a new text.', ['unlisted' => true]);

            return $done();
        }

        // The Sabah site gives each law a page that links its file: the page is read first, then the file is asked about.
        $file = $base['file'] ?? $source['file'] ?? null;
        if ($host === self::SABAH) {
            if (! isset($state['found'][$slug])) {
                $page = self::get((string) $source['page']);
                $asked();
                $link = $page !== null && preg_match('/href="([^"]*\/sites\/default\/files\/[^"]+\.pdf)"/i', $page, $m) ? html_entity_decode($m[1]) : null;
                if ($link !== null && str_starts_with($link, '/')) {
                    $link = 'https://'.self::SABAH.$link;
                }
                $link = $link === null ? null : preg_replace('/^http:/i', 'https:', $link);

                // Only a file on the publisher's own website is asked about.
                if ($link === null || parse_url($link, PHP_URL_HOST) !== self::SABAH) {
                    self::mark($law, 'unknown', $page === null ? 'The publisher’s website did not answer.' : 'The publisher’s page for this law links no file now.');

                    return $done();
                }
                $state['found'][$slug] = $link;

                return $state;
            }

            $link = $state['found'][$slug];
            unset($state['found'][$slug]);

            if ($file && self::name($file) !== self::name($link)) {
                self::mark($law, 'changed', 'The publisher’s page for this law now links another file, “'.rawurldecode(basename((string) parse_url($link, PHP_URL_PATH))).'”. It may have published a new text.', ['file' => $link]);

                return $done();
            }
            // The first check learns which file the page links, and later checks compare with it.
            $base['file'] = $base['file'] ?? $link;
            $file = $link;
        }

        self::ask((string) $file, $law, $base, $source['bytes'] ?? null);
        $asked();

        return $done();
    }

    /**
     * Asks the publisher for the size and date of a file, without fetching it, and compares them with the file
     * the library's text was taken from.
     *
     * @param  array<string, mixed>  $base  The file the text is taken to match, where the law carries one of its own.
     */
    private static function ask(string $url, Law $law, array $base, ?int $bytes): void
    {
        try {
            $answer = Http::withUserAgent(self::AGENT)->timeout(30)->head($url);
        } catch (Throwable) {
            self::mark($law, 'unknown', 'The publisher’s website did not answer.');

            return;
        }

        if (in_array($answer->status(), [404, 410], true)) {
            if (! empty($base['gone'])) {
                self::mark($law, 'unknown', 'The file this text was taken from is no longer on the publisher’s website, so this text cannot be checked.', null, $base);
            } else {
                self::mark($law, 'changed', 'The file this text was taken from is no longer at its address on the publisher’s website. It may have published a new text.', ['file' => $url, 'gone' => true]);
            }

            return;
        }
        if (! $answer->successful()) {
            self::mark($law, 'unknown', 'The publisher’s website answered with an error (HTTP '.$answer->status().').');

            return;
        }

        $size = (int) $answer->header('Content-Length') ?: null;
        $modified = trim((string) $answer->header('Last-Modified')) ?: null;
        $seen = ['file' => $url, 'bytes' => $size, 'modified' => $modified];
        $was = $base['bytes'] ?? $bytes;

        if ($was && $size && $size !== (int) $was) {
            self::mark($law, 'changed', 'The file on the publisher’s website is not the one this text was taken from: it is '.number_format($size).' bytes now and was '.number_format((int) $was).'.'
                .($modified ? ' The publisher dates it '.$modified.'.' : ''), $seen);
        } elseif (! empty($base['modified']) && $modified && $modified !== $base['modified']) {
            self::mark($law, 'changed', 'The publisher’s website now gives another date for the file this text was taken from, '.$modified.', so the file may have been replaced.', $seen);
        } elseif (! $size && ! $modified) {
            self::mark($law, 'unknown', 'The publisher’s website gives neither the size nor the date of the file, so nothing can be compared.');
        } else {
            // The date the publisher gives the file is learnt at the first check, and later checks compare with it.
            self::mark($law, 'same', '', $seen, array_filter(['file' => $base['file'] ?? null, 'bytes' => $base['bytes'] ?? null, 'modified' => $base['modified'] ?? $modified,
                'unlisted' => $base['unlisted'] ?? null], fn ($v) => $v !== null) ?: null);
        }
    }

    private static function get(string $url): ?string
    {
        try {
            $answer = Http::withUserAgent(self::AGENT)->timeout(60)->get($url);

            return $answer->successful() ? $answer->body() : null;
        } catch (Throwable) {
            return null;
        }
    }

    /** The name of the file an address ends in, however the address writes its spaces. */
    private static function name(string $url): string
    {
        return mb_strtolower(trim(rawurldecode(html_entity_decode(basename((string) parse_url(str_replace(' ', '%20', $url), PHP_URL_PATH))))));
    }

    /**
     * Writes down what a check found for a law. A text found changed stays marked until a new law file replaces it
     * or someone clears the mark, even if a later check could not reach the publisher.
     *
     * @param  array<string, mixed>|null  $seen  The publisher's file as it was seen, where it was.
     * @param  array<string, mixed>|null  $base  The file the text is taken to match, where this check learnt more of it.
     */
    private static function mark(Law $law, string $verdict, string $note, ?array $seen = null, ?array $base = null): void
    {
        $law->checked_at = now();

        if (! ($verdict === 'unknown' && $law->check_state === 'changed')) {
            $law->check_state = $verdict;
            $law->check_note = mb_substr($note, 0, 390) ?: null;
            $law->check_seen = $seen;
            if ($base !== null) {
                $law->check_base = $base;
            }
        }

        $law->save();
    }

    /**
     * Clears the mark on a law found changed: someone has compared the library's text with the publisher's and keeps it.
     * The publisher's file as the check saw it becomes the one later checks compare with.
     */
    public static function clear(Law $law): void
    {
        if ($law->check_state !== 'changed') {
            return;
        }

        $law->check_base = array_filter(array_merge((array) ($law->check_base ?? []), (array) ($law->check_seen ?? [])), fn ($v) => $v !== null);
        $law->check_state = 'same';
        $law->check_note = null;
        $law->check_seen = null;
        $law->save();
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private static function finish(array $state): void
    {
        $count = Law::query()->selectRaw('check_state, count(*) as n')->groupBy('check_state')->pluck('n', 'check_state');
        $last = ['at' => now()->toIso8601String(), 'by' => $state['by'], 'total' => (int) $state['total'],
            'same' => (int) ($count['same'] ?? 0), 'changed' => (int) ($count['changed'] ?? 0), 'unknown' => (int) ($count['unknown'] ?? 0)];

        self::save(['status' => 'idle', 'queue' => [], 'found' => [], 'listed' => null, 'last' => $last] + $state);

        ActivityLog::create(['user_id' => null, 'who' => $state['by'] ?? 'Automatic', 'type' => 'Settings', 'action' => 'Checked the law library against the publishers',
            'detail' => $last['total'].' laws: '.$last['changed'].' changed at the publisher, '.$last['unknown'].' could not be checked', 'ip_address' => null]);
    }

    /**
     * How far the check has got, and what the last one found, for the screen.
     *
     * @return array<string, mixed>
     */
    public static function progress(): array
    {
        $state = self::state();
        $running = $state['status'] === 'running';

        // What is left takes as long as the slowest publisher: each is asked in turn, with its own pause.
        $eta = 0;
        if ($running) {
            $left = [];
            foreach ($state['queue'] as $slug) {
                $host = self::sources()[$slug]['host'] ?? '';
                $left[$host] = ($left[$host] ?? 0) + ($host === self::SABAH && ! isset($state['found'][$slug]) ? 2 : 1);
            }
            foreach ($left as $host => $requests) {
                $eta = max($eta, $host === '' ? 0 : $requests * (self::pause($host) + 1));
            }
        }

        return [
            'status' => $state['status'],
            'total' => (int) $state['total'],
            'done' => $running ? (int) $state['total'] - count($state['queue']) : 0,
            'eta' => (int) $eta,
            'started' => $state['started'],
            'by' => $state['by'],
            'last' => $state['last'],
            'every' => Firm::get('ai.lawcheck'),
            // New law files that came with the application and are not in the library yet.
            'waiting' => max(0, count(glob(LawLibrary::dir().'/*.json.gz') ?: []) - Law::count()),
            'changed' => Law::where('check_state', 'changed')->orderBy('title')->get()->map(fn (Law $law) => [
                'slug' => $law->slug, 'label' => $law->label(), 'note' => $law->check_note, 'at' => $law->checked_at?->toIso8601String(),
                'page' => self::sources()[$law->slug]['page'] ?? null,
            ])->all(),
            'unknown' => Law::where('check_state', 'unknown')->count(),
        ];
    }
}
