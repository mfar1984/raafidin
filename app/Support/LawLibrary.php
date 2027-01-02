<?php

namespace App\Support;

use App\Models\Law;
use App\Models\LawSection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The firm's law library: the text of statutes, kept on the server and cut into provisions,
 * so the assistant can look a provision up and quote it instead of answering from memory.
 *
 * The texts come with the application, one file for each law in database/laws, and are put
 * into the database by `php artisan laws:import` or the button on the Law library screen.
 */
class LawLibrary
{
    /** Where a law applies, in the order they are listed. */
    public const PLACES = ['Federal', 'Sarawak', 'Sabah'];

    /** Words too common to search for. */
    private const STOP = [
        'the', 'of', 'and', 'or', 'to', 'in', 'a', 'an', 'for', 'on', 'by', 'is', 'are', 'be', 'with', 'what', 'which', 'that', 'this', 'it', 'as', 'at', 'from',
        'does', 'do', 'can', 'how', 'when', 'who', 'whom', 'shall', 'may', 'any', 'under', 'yang', 'dan', 'atau', 'di', 'ke', 'dari', 'untuk', 'dengan', 'adalah',
        'apa', 'apakah', 'bagi', 'pada', 'itu', 'ini',
    ];

    public static function dir(): string
    {
        return config('assistant.laws_dir') ?: database_path('laws');
    }

    public static function any(): bool
    {
        return Law::query()->exists();
    }

    /**
     * Puts the law files into the database. A law whose file has not changed is left alone, unless $fresh.
     * A law whose file is no longer there leaves the library.
     *
     * @param  (callable(string): void)|null  $say  Hears one line for each law that was added, changed or could not be read.
     * @return array{added: int, updated: int, same: int, removed: int, failed: int}
     */
    public static function import(bool $fresh = false, ?callable $say = null): array
    {
        @ini_set('memory_limit', '512M');
        @set_time_limit(0);

        $files = glob(self::dir().'/*.json.gz') ?: [];
        sort($files);
        $count = ['added' => 0, 'updated' => 0, 'same' => 0, 'removed' => 0, 'failed' => 0];
        $seen = [];

        foreach ($files as $file) {
            $slug = basename($file, '.json.gz');
            $mark = (string) sha1_file($file);
            $seen[] = $slug;
            $law = Law::where('slug', $slug)->first();

            if ($law && $law->mark === $mark && ! $fresh) {
                $count['same']++;

                continue;
            }

            $data = function_exists('gzdecode') ? json_decode((string) @gzdecode((string) file_get_contents($file)), true) : null;

            if (! is_array($data) || empty($data['sections']) || ! is_array($data['sections']) || ($data['slug'] ?? '') !== $slug) {
                $count['failed']++;
                $say && $say('Could not read '.basename($file).(function_exists('gzdecode') ? '' : ' (PHP on this server has no zlib extension)'));

                continue;
            }

            DB::transaction(function () use ($data, $slug, $mark) {
                $law = Law::updateOrCreate(['slug' => $slug], [
                    'title' => Str::limit((string) $data['title'], 290, ''),
                    'number' => (string) ($data['number'] ?? ''),
                    'kind' => (string) ($data['kind'] ?? 'Act'),
                    'place' => in_array($data['place'] ?? 'Federal', self::PLACES, true) ? $data['place'] ?? 'Federal' : 'Federal',
                    'unit' => (string) ($data['unit'] ?? 'section'),
                    'as_at' => $data['as_at'] ?? null,
                    'as_at_text' => $data['as_at_text'] ?? null,
                    'edition' => Str::limit((string) ($data['edition'] ?? ''), 290, ''),
                    'source' => Str::limit((string) ($data['source'] ?? ''), 290, ''),
                    'source_file' => Str::limit((string) ($data['source_file'] ?? ''), 290, ''),
                    'fetched_on' => $data['fetched_on'] ?? null,
                    'pieces' => count($data['sections']),
                    'mark' => $mark,
                    // A new text has not been checked against the publisher yet.
                    'check_state' => null, 'check_note' => null, 'checked_at' => null, 'check_seen' => null, 'check_base' => null,
                ]);

                LawSection::where('law_id', $law->id)->delete();

                $rows = [];
                foreach (array_values($data['sections']) as $i => $s) {
                    $rows[] = [
                        'law_id' => $law->id,
                        'position' => $i,
                        'number' => mb_substr((string) ($s['n'] ?? ''), 0, 80),
                        'heading' => mb_substr((string) ($s['h'] ?? ''), 0, 500),
                        'part' => mb_substr((string) ($s['part'] ?? ''), 0, 500),
                        'page' => (int) ($s['page'] ?? 0),
                        'body' => (string) ($s['text'] ?? ''),
                    ];
                }
                foreach (array_chunk($rows, 100) as $chunk) {
                    LawSection::insert($chunk);
                }
            });

            $count[$law ? 'updated' : 'added']++;
            $say && $say(($law ? 'Updated ' : 'Added ').$data['title'].' ('.count($data['sections']).' provisions)');
        }

        if ($files) {
            foreach (Law::whereNotIn('slug', $seen)->get() as $gone) {
                LawSection::where('law_id', $gone->id)->delete();
                $gone->delete();
                $count['removed']++;
                $say && $say('Removed '.$gone->title);
            }
        }

        return $count;
    }

    /**
     * The law someone names: by the name the library gives it, by its title, or by its number.
     * A State law can be named with its State, as in "Land Code, Sarawak".
     */
    public static function find(string $name): ?Law
    {
        $name = trim(preg_replace('/\s+/', ' ', $name));

        if ($name === '') {
            return null;
        }

        $place = null;
        foreach (['Sarawak', 'Sabah'] as $state) {
            if (stripos($name, $state) !== false) {
                $place = $state;
            }
        }

        $bare = trim(preg_replace('/\s+/', ' ', preg_replace('/\b(Sarawak|Sabah|Federal|Malaysia)\b|[(),]/i', ' ', $name)));
        $in = fn (?string $place) => Law::query()->when($place, fn ($q) => $q->where('place', $place))
            ->orderByRaw("case when place = 'Federal' then 0 else 1 end")->orderByRaw('length(title)')->orderBy('id');
        $like = fn (string $text) => '%'.str_replace(['%', '_'], ' ', $text).'%';

        return Law::where('slug', $name)->first()
            ?? Law::where('slug', Str::slug($name))->first()
            ?? $in(null)->whereRaw('lower(title) = ?', [mb_strtolower($name)])->first()
            ?? ($bare === '' ? null : $in($place)->whereRaw('lower(title) = ?', [mb_strtolower($bare)])->first())
            ?? $in($place)->whereRaw('lower(number) = ?', [mb_strtolower($bare === '' ? $name : $bare)])->first()
            ?? $in(null)->where('title', 'like', $like($name))->first()
            ?? ($bare === '' ? null : $in($place)->where('title', 'like', $like($bare))->first());
    }

    /**
     * The provisions of a law that a name stands for: "74", "s 74(1)(a)", "Article 5", "O. 18 r. 19",
     * "Order 18" (every rule of it), "First Schedule" (every part of it).
     *
     * @return Collection<int, LawSection>
     */
    public static function provisions(Law $law, string $name): Collection
    {
        $name = trim(preg_replace('/\s+/', ' ', $name));

        if (preg_match('/^O(?:rder|\.)?\s*(\d+[A-Za-z]*)\s*,?\s*r(?:ule|\.)?\s*(\d+[A-Za-z]*)/i', $name, $m)) {
            $name = 'O. '.strtoupper($m[1]).' r. '.strtoupper($m[2]);
        } elseif (preg_match('/^O(?:rder|\.)?\s*(\d+[A-Za-z]*)$/i', $name, $m)) {
            return $law->sections()->where('number', 'like', 'O. '.strtoupper($m[1]).' r. %')->get();
        } else {
            $name = preg_replace('/^(?:ss?|sec|section|seksyen|art|article|perkara|rule|r)\.?\s*(?=\d)/i', '', $name);
            // "74(1)(a)" is part of provision 74.
            $name = preg_replace('/^(\d+[A-Za-z]{0,3})(?:\s*\([^)]*\))+$/', '$1', $name);
        }

        $low = mb_strtolower($name);
        $exact = $law->sections()->whereRaw('lower(number) = ?', [$low])->get();

        return $exact->isNotEmpty() ? $exact : $law->sections()->where(fn ($q) => $q
            ->whereRaw('lower(number) like ?', [str_replace(['%', '_'], ' ', $low).' (part %'])
            ->orWhereRaw('lower(number) like ?', [str_replace(['%', '_'], ' ', $low).' [%']))->get();
    }

    /**
     * Searches the text and headings of the library, best match first.
     *
     * @return list<array{section: LawSection, law: Law, snippet: string}>
     */
    public static function search(string $query, ?Law $law = null, int $limit = 8, ?string $place = null): array
    {
        $clean = trim(preg_replace('/\s+/', ' ', preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($query))));
        $terms = array_slice(array_values(array_unique(array_filter(explode(' ', $clean),
            fn (string $w) => ! in_array($w, self::STOP, true) && (mb_strlen($w) > 1 || ctype_digit($w))))), 0, 7);

        if (! $terms) {
            return [];
        }

        // A plural finds its singular too: "contracts" also finds "contract".
        $terms = array_values(array_unique(array_map(fn (string $w) => mb_strlen($w) > 4 && str_ends_with($w, 's') && ! str_ends_with($w, 'ss') ? mb_substr($w, 0, -1) : $w, $terms)));

        // A provision that has every word comes before one that has some; a word in the heading counts for more,
        // and a word that is in the name of the law itself ("limitation", "evidence") lifts that law's provisions.
        // A word that few provisions use ("limitation") says more than one that many use ("period"), so it counts for more.
        $scope = fn () => LawSection::query()
            ->when($law, fn ($q) => $q->where('law_id', $law->id))
            ->when(! $law && $place, fn ($q) => $q->whereIn('law_id', Law::where('place', $place)->select('id')));
        $counts = (array) $scope()->toBase()
            ->selectRaw('count(*) as n'.implode('', array_map(fn (int $i) => ', sum(case when body like ? or heading like ? then 1 else 0 end) as t'.$i, array_keys($terms))),
                array_merge(...array_map(fn (string $t) => ['%'.$t.'%', '%'.$t.'%'], $terms)))
            ->first();
        $rare = array_map(fn (int $i) => log(((int) $counts['n'] + 1) / ((int) $counts['t'.$i] + 1)), array_keys($terms));
        $most = max(max($rare), 0.0001);

        $score = [];
        $bind = [];
        foreach ($terms as $i => $term) {
            $weight = max(0.3, $rare[$i] / $most);
            $score[] = '(case when heading like ? then '.round(130 * $weight).' when body like ? then '.round(100 * $weight).' else 0 end)';
            array_push($bind, '%'.$term.'%', '%'.$term.'%');

            $titled = $law ? [] : Law::where('title', 'like', '%'.$term.'%')->pluck('id')->all();
            if ($titled && count($titled) <= 40) {
                $score[] = '(case when law_id in ('.implode(',', array_map('intval', $titled)).') then '.round(45 * $weight).' else 0 end)';
            }
        }
        // Asked without a place, the Federal law comes before a State law that matches as well.
        if (! $law && ! $place) {
            $score[] = "(case when law_id in (select id from laws where place = 'Federal') then 30 else 0 end)";
        }
        $phrase = implode(' ', $terms);
        if (count($terms) > 1) {
            $score[] = '(case when heading like ? then 14 when body like ? then 9 else 0 end)';
            array_push($bind, '%'.$phrase.'%', '%'.$phrase.'%');
        }

        $rows = $scope()
            ->select('id', 'law_id', 'position', 'number', 'heading', 'part', 'page')
            ->selectRaw('('.implode(' + ', $score).') as score', $bind)
            ->where(function ($q) use ($terms) {
                foreach ($terms as $term) {
                    $q->orWhere('heading', 'like', '%'.$term.'%')->orWhere('body', 'like', '%'.$term.'%');
                }
            })
            ->orderByDesc('score')->orderBy('law_id')->orderBy('position')
            ->limit(60)->get();

        // The provision the question names ("section 74", "O. 18 r. 19") comes first when the law is known.
        $named = $law ? self::reference($query) : null;
        $first = $named ? self::provisions($law, $named) : collect();
        $rows = $first->concat($rows->reject(fn (LawSection $s) => $first->contains('id', $s->id)));

        $bodies = LawSection::whereKey($rows->pluck('id'))->pluck('body', 'id');
        $laws = Law::whereKey($rows->pluck('law_id')->unique())->get()->keyBy('id');

        $ranked = $rows->map(function (LawSection $s) use ($bodies, $terms, $first) {
            $body = mb_strtolower((string) ($bodies[$s->id] ?? ''));
            $often = 0;
            foreach ($terms as $term) {
                $often += min(substr_count($body, $term), 8);
            }

            return [
                'section' => $s,
                'rank' => ((int) $s->score) * 10 + $often
                    + ($first->contains('id', $s->id) ? 100000 : 0)
                    - (str_starts_with($s->number, 'List of') ? 600 : 0)
                    - (strlen($body) < 80 ? 300 : 0),
            ];
        })->sortByDesc('rank')->take($limit)->values();

        return $ranked->map(fn (array $r) => [
            'section' => $r['section'],
            'law' => $laws[$r['section']->law_id],
            'snippet' => self::snippet((string) ($bodies[$r['section']->id] ?? ''), $terms, $phrase),
        ])->all();
    }

    /**
     * The laws in the library as the assistant is told of them: by place, each with its number and the date of its text.
     */
    public static function catalogue(): string
    {
        $laws = Law::orderBy('title')->orderBy('id')->get()->groupBy('place');
        $lines = [];

        foreach (self::PLACES as $place) {
            if (empty($laws[$place])) {
                continue;
            }

            $lines[] = ($place === 'Federal' ? 'Federal laws' : 'Laws of '.$place).': '.$laws[$place]->map(function (Law $law) {
                $inside = implode(', ', array_filter([$law->number, $law->as_at ? 'as at '.$law->day('j M Y') : null]));

                return $law->title.($inside === '' ? '' : ' ('.$inside.')');
            })->implode('; ').'.';
        }

        return implode("\n\n", $lines);
    }

    /**
     * The provision a question names, if it names one.
     */
    private static function reference(string $query): ?string
    {
        if (preg_match('/\bO(?:rder|\.)?\s*(\d+[A-Za-z]*)\s*,?\s*r(?:ule|\.)?\s*(\d+[A-Za-z]*)\b/i', $query, $m)) {
            return 'O. '.strtoupper($m[1]).' r. '.strtoupper($m[2]);
        }

        return preg_match('/\b(?:ss?|sec|section|seksyen|art|article|perkara)\.?\s*(\d+[A-Za-z]{0,3})\b/i', $query, $m) ? strtoupper($m[1]) : null;
    }

    /**
     * A few lines of a provision around the first place the words appear.
     *
     * @param  list<string>  $terms
     */
    private static function snippet(string $body, array $terms, string $phrase): string
    {
        $low = mb_strtolower($body);
        $at = mb_strpos($low, $phrase);

        foreach ($terms as $term) {
            if ($at !== false) {
                break;
            }
            $at = mb_strpos($low, $term);
        }

        $from = max(0, (int) $at - 100);
        $text = trim(preg_replace('/\s+/u', ' ', mb_substr($body, $from, 300)));

        return ($from > 0 ? '… ' : '').$text.($from + 300 < mb_strlen($body) ? ' …' : '');
    }
}
