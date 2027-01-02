<?php

namespace App\Support;

use App\Models\ChatFile;
use App\Models\LegalCase;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * A case's bundles of documents, changed on the server: a bundle added, changed or deleted.
 *
 * The Case screen builds and reads the same structure (public/js/app.js, "Bundles of documents"), so every
 * field here is spelled and filled as that screen does it. Each method takes the bundles as they are, and gives
 * back the changed bundles with one line saying what was done. Nothing is saved here.
 */
class Bundles
{
    public const KINDS = ['idb' => 'Ikatan Dokumen Bersama', 'pliding' => 'Ikatan Pliding', 'own' => 'Ikatan Dokumen', 'autoriti' => 'Ikatan Autoriti'];

    /** The most bundles one case may hold, and the most documents in one bundle. Far above what a real case needs. */
    public const MAX = 50;

    public const MAX_ROWS = 500;

    private const DETAILS = ['bundle_id', 'kind', 'volume', 'court', 'case_number', 'first_party', 'second_party', 'first_page', 'documents'];

    private const ROW = ['file', 'description', 'date', 'part', 'pages'];

    /**
     * A fingerprint of a case's bundles, to tell whether they have been changed since.
     *
     * @param  array<mixed>|null  $bundles
     */
    public static function mark(?array $bundles): string
    {
        return sha1((string) json_encode($bundles ?? []));
    }

    /**
     * @param  array<string, mixed>  $bundle
     */
    public static function title(array $bundle): string
    {
        $vol = trim((string) ($bundle['vol'] ?? ''));

        return (self::KINDS[$bundle['type'] ?? ''] ?? 'Ikatan').($vol !== '' ? ' ('.$vol.')' : '');
    }

    /**
     * The bundles of a case with every row, for the assistant.
     *
     * @param  array<mixed>|null  $bundles
     */
    public static function listing(?array $bundles): string
    {
        if (! $bundles) {
            return 'This case has no bundles yet.';
        }

        $out = [];
        foreach ($bundles as $b) {
            $page = max(1, (int) ($b['start'] ?? 1));
            $rows = [];
            foreach ($b['rows'] ?? [] as $n => $r) {
                $pages = max(1, (int) ($r['pages'] ?? 1));
                $rows[] = ($n + 1).'. '.$r['file'].' | '.(($r['desc'] ?? '') !== '' ? $r['desc'] : '(no description)').' | date: '.(($r['date'] ?? '') !== '' ? $r['date'] : 'not set')
                    .(($b['type'] ?? '') === 'idb' ? ' | part: '.(($r['part'] ?? '') !== '' ? $r['part'] : 'not set') : '')
                    .' | pages '.$page.($pages > 1 ? ' to '.($page + $pages - 1) : '').' ('.$pages.')'.(! empty($r['checked']) ? ' | checked by a lawyer' : '');
                $page += $pages;
            }

            $out[] = '[bundle '.$b['id'].'] '.self::title($b).'. Kind: '.($b['type'] ?? '').'. Court on the cover: '.(($b['court'] ?? '') !== '' ? $b['court'] : 'not set')
                .'. Case number: '.(($b['number'] ?? '') !== '' ? $b['number'] : 'not set').'. First party: '.(($b['p1'] ?? '') !== '' ? $b['p1'] : 'not set')
                .'. Second party: '.(($b['p2'] ?? '') !== '' ? $b['p2'] : 'not set').'. First page number: '.max(1, (int) ($b['start'] ?? 1)).'.'
                .(! empty($b['generated']) ? ' Marked as final by a lawyer.' : '')
                ."\n".($rows ? "Its documents, in order (file | description | date | pages in the bundle):\n".implode("\n", $rows) : 'It has no documents yet.');
        }

        return "The bundles of this case:\n".implode("\n\n", $out);
    }

    /**
     * Adds a bundle, or with bundle_id changes one: its cover details, and all of its documents when documents are sent.
     *
     * @param  array<mixed>|null  $bundles
     * @param  array<string, mixed>  $in
     * @param  Collection<int, ChatFile>  $files  The files in the case folder.
     * @return array{bundles: list<array<string, mixed>>, line: string, id: int}
     */
    public static function save(?array $bundles, array $in, Collection $files, LegalCase $case): array
    {
        $bundles = array_values($bundles ?? []);
        self::known($in, self::DETAILS);
        $new = ! array_key_exists('bundle_id', $in) || $in['bundle_id'] === null;

        if ($new) {
            if (count($bundles) >= self::MAX) {
                throw new WorkflowRefused('The case already has '.self::MAX.' bundles, which is the most it can hold.');
            }
            // As the Case screen starts a bundle: the court and number from the register, the client on its side.
            $respondent = ($case->flow['side'] ?? null) === 'respondent';
            $i = count($bundles);
            $b = ['id' => max(0, ...array_map(fn ($x) => (int) ($x['id'] ?? 0), $bundles), ...[0]) + 1, 'type' => 'idb', 'vol' => 'Jilid 1',
                'court' => (string) $case->authority, 'number' => (string) $case->number, 'p1' => $respondent ? '' : (string) $case->client, 'p2' => $respondent ? (string) $case->client : '',
                'start' => 1, 'rows' => [], 'generated' => null];
        } else {
            $i = self::find($bundles, $in);
            $b = $bundles[$i];
        }
        $was = $b;

        $kind = self::text($in, 'kind', 20);
        if ($kind !== null && ! isset(self::KINDS[$kind])) {
            throw new WorkflowRefused('kind must be one of: '.implode(', ', array_map(fn ($key, $name) => $key.' ('.$name.')', array_keys(self::KINDS), self::KINDS)).'.');
        }

        foreach (['type' => $kind, 'vol' => self::text($in, 'volume', 40), 'court' => self::text($in, 'court', 200), 'number' => self::text($in, 'case_number', 100),
            'p1' => self::text($in, 'first_party', 300), 'p2' => self::text($in, 'second_party', 300), 'start' => self::whole($in, 'first_page', 1, 100000)] as $key => $value) {
            if ($value !== null) {
                $b[$key] = $value;
            }
        }

        foreach ($bundles as $k => $other) {
            if ($k !== $i && ($other['type'] ?? '') === $b['type'] && mb_strtolower(trim((string) ($other['vol'] ?? ''))) === mb_strtolower(trim((string) $b['vol']))) {
                throw new WorkflowRefused('The case already has "'.self::title($other).'" (bundle '.$other['id'].'). Change that one, or give this one another volume.');
            }
        }

        $listed = array_key_exists('documents', $in) && $in['documents'] !== null;
        if ($listed) {
            $b['rows'] = self::rows($in['documents'], $b, $bundles, $files);
        }
        if ($b['type'] !== 'idb') {
            // Parts belong to the common bundle only.
            $b['rows'] = array_map(fn ($r) => array_replace($r, ['part' => '']), $b['rows']);
        } else {
            // Rows are kept in part order: A, B, C, then rows with no part.
            $rank = fn ($r) => ($r['part'] ?? '') === '' ? 3 : (int) strpos('ABC', $r['part']);
            usort($b['rows'], fn ($x, $y) => $rank($x) <=> $rank($y));
        }

        if (! $new && $b === $was) {
            throw new WorkflowRefused('Nothing was changed: the bundle already is as you sent it.');
        }

        // A bundle that changed is no longer the one a lawyer marked as final.
        $b['generated'] = null;
        $bundles[$i] = $b;
        $count = count($b['rows']);
        $docs = $count.' '.($count === 1 ? 'document' : 'documents');
        $details = array_diff_key($b, ['rows' => 1, 'generated' => 1]) !== array_diff_key($was, ['rows' => 1, 'generated' => 1]);

        return [
            'bundles' => $bundles,
            'line' => $new
                ? 'Added the bundle “'.self::title($b).'” with '.$docs
                : 'Changed the bundle “'.self::title($b).'”: '.implode(' and ', array_filter([$details ? 'cover details' : '', $b['rows'] !== $was['rows'] ? 'documents ('.$count.')' : ''])),
            'id' => (int) $b['id'],
        ];
    }

    /**
     * @param  array<mixed>|null  $bundles
     * @param  array<string, mixed>  $in
     * @return array{bundles: list<array<string, mixed>>, line: string}
     */
    public static function remove(?array $bundles, array $in): array
    {
        $bundles = array_values($bundles ?? []);
        self::known($in, ['bundle_id']);
        $i = self::find($bundles, $in);
        $title = self::title($bundles[$i]);
        array_splice($bundles, $i, 1);

        return ['bundles' => $bundles, 'line' => 'Deleted the bundle “'.$title.'”'];
    }

    /**
     * The rows of a bundle as the assistant sends them, in that order. A row that is already in the bundle
     * and did not change keeps the lawyer's tick; any other row waits to be checked.
     *
     * @param  array<string, mixed>  $bundle
     * @param  list<array<string, mixed>>  $bundles
     * @param  Collection<int, ChatFile>  $files
     * @return list<array<string, mixed>>
     */
    private static function rows(mixed $sent, array $bundle, array $bundles, Collection $files): array
    {
        if (! is_array($sent) || ! array_is_list($sent)) {
            throw new WorkflowRefused('documents must be a list of documents.');
        }
        if (count($sent) > self::MAX_ROWS) {
            throw new WorkflowRefused('A bundle can hold up to '.self::MAX_ROWS.' documents.');
        }

        $next = 0;
        foreach ($bundles as $other) {
            foreach ($other['rows'] ?? [] as $r) {
                $next = max($next, (int) ($r['id'] ?? 0));
            }
        }
        $held = collect($bundle['rows'])->keyBy('fileId');
        $rows = [];
        $taken = [];

        foreach ($sent as $n => $doc) {
            try {
                if (! is_array($doc)) {
                    throw new WorkflowRefused('It is not a document.');
                }
                self::known($doc, self::ROW);
                $file = self::fileNamed($doc['file'] ?? null, $files);
                if (isset($taken[$file->id])) {
                    throw new WorkflowRefused('The file "'.$file->name.'" is in the list twice. A file goes into a bundle once.');
                }
                $taken[$file->id] = true;

                $row = $held[$file->id] ?? ['id' => ++$next, 'fileId' => $file->id, 'file' => $file->name, 'desc' => self::tidy($file->name),
                    'date' => $file->created_at?->timezone(Firm::timezone())->format('Y-m-d') ?? '', 'part' => '', 'pages' => max(1, (int) $file->pages), 'checked' => false];
                $before = $row;
                $row['file'] = $file->name;

                if (($desc = self::text($doc, 'description', 300)) !== null) {
                    $row['desc'] = $desc;
                }
                if (array_key_exists('date', $doc) && $doc['date'] !== null) {
                    $row['date'] = self::day($doc['date']);
                }
                if (($part = self::text($doc, 'part', 1)) !== null) {
                    if (! in_array($part, ['', 'A', 'B', 'C'], true)) {
                        throw new WorkflowRefused('part must be A, B or C, or an empty string for not set.');
                    }
                    $row['part'] = $part;
                }
                if (($pages = self::whole($doc, 'pages', 1, 5000)) !== null) {
                    $row['pages'] = $pages;
                }
                if ($row !== $before) {
                    $row['checked'] = false;
                }
                $rows[] = $row;
            } catch (WorkflowRefused $e) {
                throw new WorkflowRefused('Document '.($n + 1).' of documents: '.$e->getMessage());
            }
        }

        return $rows;
    }

    /**
     * @param  Collection<int, ChatFile>  $files
     */
    private static function fileNamed(mixed $wanted, Collection $files): ChatFile
    {
        if (! is_string($wanted) || trim($wanted) === '') {
            throw new WorkflowRefused('Give the file by its exact name in the case folder.');
        }

        $wanted = trim($wanted);
        $hits = $files->filter(fn (ChatFile $f) => $f->name === $wanted);
        if ($hits->isEmpty()) {
            $hits = $files->filter(fn (ChatFile $f) => mb_strtolower($f->name) === mb_strtolower($wanted));
        }
        if ($hits->count() !== 1) {
            throw new WorkflowRefused($hits->isEmpty()
                ? 'The case folder has no file named "'.$wanted.'". Use a file name exactly as the case details list it.'
                : 'The case folder has more than one file named "'.$wanted.'", so the bundle cannot tell which is meant. Ask the lawyer to rename one.');
        }

        return $hits->first();
    }

    /** A description made from a file name, as the Case screen makes it. */
    private static function tidy(string $name): string
    {
        return trim((string) preg_replace('/[_-]+/', ' ', (string) preg_replace('/\.[a-z0-9]+$/i', '', $name)));
    }

    private static function day(mixed $value): string
    {
        if ($value === '') {
            return '';
        }

        $day = is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? CarbonImmutable::createFromFormat('!Y-m-d', $value) : null;
        if (! $day || $day->format('Y-m-d') !== $value || $day->year < 1900 || $day->year > 2100) {
            throw new WorkflowRefused('date must be a real date written as YYYY-MM-DD, for example 2026-12-31, or an empty string when the document shows no date.');
        }

        return $value;
    }

    /**
     * @param  list<array<string, mixed>>  $bundles
     * @param  array<string, mixed>  $in
     */
    private static function find(array $bundles, array $in): int
    {
        $id = self::whole($in, 'bundle_id', 1, PHP_INT_MAX);

        foreach ($bundles as $i => $b) {
            if (($b['id'] ?? null) === $id) {
                return $i;
            }
        }

        throw new WorkflowRefused('This case has no bundle with the id '.($id ?? '(none sent)').'. Use read_case_bundles to see its bundles and their ids.');
    }

    /**
     * @param  array<string, mixed>  $in
     * @param  list<string>  $fields
     */
    private static function known(array $in, array $fields): void
    {
        $unknown = array_diff(array_keys($in), $fields);

        if ($unknown) {
            throw new WorkflowRefused('This does not take '.implode(', ', array_map(fn ($key) => '"'.$key.'"', $unknown)).'. Nothing was changed.');
        }
    }

    /**
     * @param  array<string, mixed>  $in
     */
    private static function text(array $in, string $key, int $max): ?string
    {
        if (! array_key_exists($key, $in) || $in[$key] === null) {
            return null;
        }
        if (! is_string($in[$key])) {
            throw new WorkflowRefused($key.' must be text.');
        }

        $text = trim(preg_replace('/\s+/u', ' ', $in[$key]) ?? '');
        if (mb_strlen($text) > $max) {
            throw new WorkflowRefused($key.' can be up to '.$max.' characters.');
        }

        return $text;
    }

    /**
     * @param  array<string, mixed>  $in
     */
    private static function whole(array $in, string $key, int $min, int $max): ?int
    {
        if (! array_key_exists($key, $in) || $in[$key] === null) {
            return null;
        }

        $value = $in[$key];
        if (is_string($value) && preg_match('/^\d{1,9}$/', $value)) {
            $value = (int) $value;
        }
        if (is_float($value) && floor($value) === $value) {
            $value = (int) $value;
        }
        if (! is_int($value) || $value < $min || $value > $max) {
            throw new WorkflowRefused($key.' must be a whole number'.($max < PHP_INT_MAX ? ' from '.$min.' to '.$max : '').'.');
        }

        return $value;
    }
}
