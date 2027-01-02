<?php

namespace App\Files;

use ZipArchive;

/**
 * Reads the words out of Word, Excel and PowerPoint files (.docx, .xlsx, .pptx).
 * These are zip files of XML, so no other program is needed.
 *
 * Known limits: paragraph numbers that Word adds by itself are not in the file's
 * text, pictures are skipped (a letterhead that is a picture too), and a formula
 * gives its last saved result.
 */
class OfficeText
{
    /** No single part of a file is read past this size, so a crafted file cannot fill the memory. */
    private const PART_LIMIT = 60 * 1024 * 1024;

    public static function read(string $path, string $ext): string
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new FileRefused('could not be opened. Open it in '.self::app($ext).', save it again, then attach it.');
        }

        try {
            return match ($ext) {
                'docx' => self::word($zip),
                'xlsx' => self::excel($zip),
                'pptx' => self::powerpoint($zip),
            };
        } finally {
            $zip->close();
        }
    }

    private static function app(string $ext): string
    {
        return ['docx' => 'Word', 'xlsx' => 'Excel', 'pptx' => 'PowerPoint'][$ext];
    }

    private static function part(ZipArchive $zip, string $name): ?string
    {
        $stat = $zip->statName($name);

        if ($stat === false) {
            return null;
        }

        if ($stat['size'] > self::PART_LIMIT) {
            throw new FileRefused('is too large to read. Split it into smaller files, or save it as a PDF.');
        }

        $data = $zip->getFromName($name);

        return $data === false ? null : $data;
    }

    private static function plain(string $xml): string
    {
        return html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    private static function attr(string $tag, string $name): ?string
    {
        return preg_match('/\s'.preg_quote($name, '/').'="([^"]*)"/', $tag, $m) ? html_entity_decode($m[1], ENT_QUOTES | ENT_XML1, 'UTF-8') : null;
    }

    private static function tidy(string $text): string
    {
        $text = preg_replace('/[ \t]+\n/', "\n", str_replace("\r", '', $text));

        return trim(preg_replace('/\n{3,}/', "\n\n", $text));
    }

    /* ---------- Word ---------- */

    private static function word(ZipArchive $zip): string
    {
        $body = self::part($zip, 'word/document.xml');

        if ($body === null) {
            throw new FileRefused('is not a Word document. Save it as .docx in Word, then attach it.');
        }

        $text = self::wordText($body);

        // A letterhead, a reference line or a "without prejudice" mark is often in the page header, not in the body.
        $headers = self::wordMargins($zip, 'header');
        if ($headers !== '') {
            $text = "Page header:\n".$headers."\n\n".$text;
        }

        foreach (['word/footnotes.xml' => 'Footnotes', 'word/endnotes.xml' => 'Endnotes', 'word/comments.xml' => 'Comments in the margin'] as $name => $label) {
            $notes = self::part($zip, $name);
            $notes = $notes === null ? '' : self::wordText($notes);

            if ($notes !== '') {
                $text .= "\n\n".$label.":\n".$notes;
            }
        }

        $footers = self::wordMargins($zip, 'footer');
        if ($footers !== '') {
            $text .= "\n\nPage footer:\n".$footers;
        }

        return $text;
    }

    /**
     * The text of the page headers or the page footers. A document can keep several (first page, odd, even);
     * each different one is given once. One that holds only a page number says nothing and is left out.
     */
    private static function wordMargins(ZipArchive $zip, string $kind): string
    {
        $names = [];

        for ($i = 0; $i < $zip->numFiles; $i++) {
            if (preg_match('#^word/'.$kind.'(\d+)\.xml$#', (string) $zip->getNameIndex($i), $m)) {
                $names[(int) $m[1]] = $m[0];
            }
        }

        ksort($names);
        $found = [];

        foreach ($names as $name) {
            $text = self::wordText((string) self::part($zip, $name));

            if (preg_match('/\pL{2}/u', $text) && ! preg_match('/^(page|halaman|muka surat|m\/s)?[\s\d|\/\-.]*(of|daripada|dari)?[\s\d|\/\-.]*$/iu', $text) && ! in_array($text, $found, true)) {
                $found[] = $text;
            }
        }

        return implode("\n\n", $found);
    }

    private static function wordText(string $xml): string
    {
        // Text struck out by Track Changes is not part of the document as it reads now.
        $xml = preg_replace('/<w:del\b[^>]*>.*?<\/w:del>/s', '', $xml);
        // A text box is stored twice, once for newer and once for older versions of Word.
        $xml = preg_replace('/<mc:Fallback\b[^>]*>.*?<\/mc:Fallback>/s', '', $xml);
        $xml = preg_replace('/<w:instrText\b[^>]*>.*?<\/w:instrText>/s', '', $xml);
        $xml = preg_replace('/<w:tab\b[^>]*\/>/', "\t", $xml);
        $xml = preg_replace('/<w:(br|cr)\b[^>]*\/>/', "\n", $xml);
        // A table row stays on one line, its cells separated by tabs.
        $xml = preg_replace('/<\/w:p>\s*<\/w:tc>/', "\t", $xml);
        $xml = str_replace('</w:tc>', "\t", $xml);
        $xml = preg_replace('/<\/w:(p|tr)>/', "\n", $xml);

        return self::tidy(self::plain($xml));
    }

    /* ---------- PowerPoint ---------- */

    private static function powerpoint(ZipArchive $zip): string
    {
        $slides = [];

        for ($i = 0; $i < $zip->numFiles; $i++) {
            if (preg_match('#^ppt/slides/slide(\d+)\.xml$#', (string) $zip->getNameIndex($i), $m)) {
                $slides[(int) $m[1]] = $m[0];
            }
        }

        if (! $slides) {
            throw new FileRefused('is not a PowerPoint presentation. Save it as .pptx in PowerPoint, then attach it.');
        }

        ksort($slides);
        $out = [];

        foreach ($slides as $number => $name) {
            $xml = (string) self::part($zip, $name);
            $xml = preg_replace('/<a:br\b[^>]*\/>/', "\n", $xml);
            $xml = str_replace('</a:p>', "\n", $xml);
            $out[] = 'Slide '.$number.":\n".self::tidy(self::plain($xml));
        }

        return implode("\n\n", $out);
    }

    /* ---------- Excel ---------- */

    private static function excel(ZipArchive $zip): string
    {
        $book = self::part($zip, 'xl/workbook.xml');

        if ($book === null) {
            throw new FileRefused('is not an Excel workbook. Save it as .xlsx in Excel, then attach it.');
        }

        $targets = [];
        preg_match_all('/<Relationship\b[^>]*>/', (string) self::part($zip, 'xl/_rels/workbook.xml.rels'), $rels);
        foreach ($rels[0] as $rel) {
            $targets[self::attr($rel, 'Id')] = ltrim((string) self::attr($rel, 'Target'), '/');
        }

        $strings = self::sharedStrings((string) self::part($zip, 'xl/sharedStrings.xml'));
        $dates = self::dateStyles((string) self::part($zip, 'xl/styles.xml'));
        $from1904 = (bool) preg_match('/<workbookPr\b[^>]*\sdate1904="(1|true)"/', $book);

        $out = [];
        preg_match_all('/<sheet\b[^>]*>/', $book, $sheets);

        foreach ($sheets[0] as $sheet) {
            $target = $targets[self::attr($sheet, 'r:id')] ?? null;
            if ($target === null) {
                continue;
            }

            $xml = self::part($zip, str_starts_with($target, 'xl/') ? $target : 'xl/'.$target);
            if ($xml === null) {
                continue;
            }

            $rows = self::rows($xml, $strings, $dates, $from1904);
            $out[] = 'Sheet: '.self::attr($sheet, 'name')."\n".($rows === '' ? '(empty)' : $rows);
        }

        return implode("\n\n", $out);
    }

    /**
     * @return list<string>
     */
    private static function sharedStrings(string $xml): array
    {
        $strings = [];
        preg_match_all('/<si\b[^>]*?(?:\/>|>(.*?)<\/si>)/s', $xml, $items);

        foreach ($items[1] as $item) {
            // Phonetic guides repeat the text and are not part of the cell.
            $item = preg_replace('/<rPh\b.*?<\/rPh>/s', '', $item);
            preg_match_all('/<t\b[^>]*>(.*?)<\/t>/s', $item, $runs);
            $strings[] = self::plain(implode('', $runs[1]));
        }

        return $strings;
    }

    /**
     * Which cell styles show a number as a date. Excel stores a date as a day count.
     *
     * @return array<int, bool>
     */
    private static function dateStyles(string $xml): array
    {
        $custom = [];
        preg_match_all('/<numFmt\b[^>]*>/', $xml, $formats);
        foreach ($formats[0] as $format) {
            $code = preg_replace('/\[[^\]]*\]|"[^"]*"|\\\\./', '', (string) self::attr($format, 'formatCode'));
            $custom[(int) self::attr($format, 'numFmtId')] = (bool) preg_match('/[dmyhs]/i', $code);
        }

        $styles = [];
        if (preg_match('/<cellXfs\b[^>]*>(.*?)<\/cellXfs>/s', $xml, $m)) {
            preg_match_all('/<xf\b[^>]*>/', $m[1], $xfs);
            foreach ($xfs[0] as $index => $xf) {
                $id = (int) self::attr($xf, 'numFmtId');
                $styles[$index] = $custom[$id] ?? (($id >= 14 && $id <= 22) || ($id >= 27 && $id <= 36) || ($id >= 45 && $id <= 47) || ($id >= 50 && $id <= 58));
            }
        }

        return $styles;
    }

    private static function date(float $serial, bool $from1904): string
    {
        $days = (int) floor($serial);
        $seconds = (int) round(($serial - $days) * 86400);
        $base = new \DateTimeImmutable($from1904 ? '1904-01-01' : '1899-12-30', new \DateTimeZone('UTC'));
        $moment = $base->modify(sprintf('%+d days %+d seconds', $days, $seconds));

        if ($days === 0 && ! $from1904) {
            return $moment->format('H:i:s');
        }

        return $seconds === 0 ? $moment->format('j M Y') : $moment->format('j M Y H:i');
    }

    /**
     * @param  list<string>  $strings
     * @param  array<int, bool>  $dates
     */
    private static function rows(string $xml, array $strings, array $dates, bool $from1904): string
    {
        $lines = [];
        preg_match_all('/<row\b[^>]*>(.*?)<\/row>/s', $xml, $rows);

        foreach ($rows[1] as $row) {
            $cells = [];
            $next = 0;
            preg_match_all('/<c\b([^>]*?)(?:\/>|>(.*?)<\/c>)/s', $row, $found, PREG_SET_ORDER);

            foreach ($found as $cell) {
                $tag = ' '.$cell[1];
                $inner = $cell[2] ?? '';
                $column = $next;

                if (preg_match('/^([A-Z]+)\d+$/', (string) self::attr($tag, 'r'), $ref)) {
                    $column = 0;
                    foreach (str_split($ref[1]) as $letter) {
                        $column = $column * 26 + ord($letter) - 64;
                    }
                    $column--;
                }
                $next = $column + 1;

                $type = self::attr($tag, 't');
                $raw = preg_match('/<v\b[^>]*>(.*?)<\/v>/s', $inner, $v) ? self::plain($v[1]) : '';

                if ($type === 's') {
                    $value = $strings[(int) $raw] ?? '';
                } elseif ($type === 'inlineStr') {
                    preg_match_all('/<t\b[^>]*>(.*?)<\/t>/s', $inner, $runs);
                    $value = self::plain(implode('', $runs[1]));
                } elseif ($type === 'b') {
                    $value = $raw === '1' ? 'TRUE' : 'FALSE';
                } elseif ($raw !== '' && is_numeric($raw) && ($type === null || $type === 'n') && ($dates[(int) self::attr($tag, 's')] ?? false)) {
                    $value = self::date((float) $raw, $from1904);
                } else {
                    $value = $raw;
                }

                $value = trim(preg_replace('/\s+/', ' ', $value));
                if ($value !== '' && $column < 2000) {
                    $cells[$column] = $value;
                }
            }

            if ($cells) {
                $line = [];
                for ($i = 0, $last = max(array_keys($cells)); $i <= $last; $i++) {
                    $line[] = $cells[$i] ?? '';
                }
                $lines[] = implode("\t", $line);
            }
        }

        return implode("\n", $lines);
    }
}
