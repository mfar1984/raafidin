<?php

namespace App\Files;

use Illuminate\Support\Facades\Storage;

/**
 * Checks an uploaded file and gets it ready for Claude.
 *
 * Claude reads PDFs and pictures as they are. Everything else is turned into
 * text here, because the API does not take Word, Excel or PowerPoint files.
 */
class FileReader
{
    /**
     * @param  string  $path  Where the upload is kept on the private disk.
     * @return array{kind: string, sent_path: string, sent_mime: string, pages: ?int}
     *
     * @throws FileRefused with the reason, written to follow the file's name.
     */
    public static function prepare(string $path, string $ext): array
    {
        $disk = Storage::disk('local');
        $full = $disk->path($path);

        return match ($ext) {
            'pdf' => self::pdf($path, $full),
            'png', 'jpg', 'jpeg' => self::image($path, $full),
            'docx', 'xlsx', 'pptx' => self::text($path, OfficeText::read($full, $ext)),
            default => self::text($path, self::plainText((string) file_get_contents($full)), keep: true),
        };
    }

    private static function pdf(string $path, string $full): array
    {
        $data = (string) file_get_contents($full);

        if (! str_contains(substr($data, 0, 1024), '%PDF-')) {
            throw new FileRefused('is not a PDF file.');
        }

        // An encrypted PDF names its /Encrypt entry in the trailer, which is never compressed.
        if (str_contains($data, '/Encrypt')) {
            throw new FileRefused('is password-protected or encrypted, and Claude cannot read such a PDF. Save a copy without the protection, then attach it.');
        }

        // A page count when the file states it plainly. Newer PDFs pack it away; then Claude checks it.
        $pages = preg_match_all('/\/Type\s*\/Page(?![a-zA-Z])/', $data) ?: null;
        $limit = config('assistant.files.pdf_pages');

        if ($pages !== null && $pages > $limit) {
            throw new FileRefused('has '.$pages.' pages. Claude reads up to '.$limit.' pages at a time, so split it into smaller PDFs.');
        }

        return ['kind' => 'pdf', 'sent_path' => $path, 'sent_mime' => 'application/pdf', 'pages' => $pages];
    }

    private static function image(string $path, string $full): array
    {
        $info = @getimagesize($full);

        if (! $info || ! in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG], true)) {
            throw new FileRefused('is not a PNG or JPG picture.');
        }

        [$width, $height] = $info;
        $edge = config('assistant.files.image_edge');
        $mime = $info[2] === IMAGETYPE_PNG ? 'image/png' : 'image/jpeg';

        if (max($width, $height) <= $edge && filesize($full) <= config('assistant.files.image_bytes')) {
            return ['kind' => 'image', 'sent_path' => $path, 'sent_mime' => $mime, 'pages' => null];
        }

        // Make a smaller copy to send. The upload itself is kept as it is.
        $scale = min(1, $edge / max($width, $height));
        $w = max(1, (int) round($width * $scale));
        $h = max(1, (int) round($height * $scale));

        if (! self::memoryFor(($width * $height + $w * $h) * 5)) {
            throw new FileRefused('is too large a picture for the server to resize ('.$width.' × '.$height.' pixels). Save it smaller, then attach it.');
        }

        $source = $info[2] === IMAGETYPE_PNG ? @imagecreatefrompng($full) : @imagecreatefromjpeg($full);
        if (! $source) {
            throw new FileRefused('could not be read as a picture. Save it again as JPG or PNG, then attach it.');
        }

        $small = imagecreatetruecolor($w, $h);
        imagefill($small, 0, 0, imagecolorallocate($small, 255, 255, 255));
        imagecopyresampled($small, $source, 0, 0, 0, 0, $w, $h, $width, $height);

        // A phone photo is often stored sideways with a note on how to turn it.
        $turn = [3 => 180, 6 => -90, 8 => 90][$info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data') ? (int) (@exif_read_data($full)['Orientation'] ?? 0) : 0] ?? 0;
        if ($turn) {
            $small = imagerotate($small, $turn, 0);
        }

        ob_start();
        imagejpeg($small, null, 85);
        $jpeg = (string) ob_get_clean();

        $sent = preg_replace('/\.[^.]+$/', '', $path).'.sent.jpg';
        Storage::disk('local')->put($sent, $jpeg);

        return ['kind' => 'image', 'sent_path' => $sent, 'sent_mime' => 'image/jpeg', 'pages' => null];
    }

    private static function memoryFor(int $bytes): bool
    {
        $limit = ini_get('memory_limit');

        if ($limit === false || $limit === '' || (int) $limit <= 0) {
            return true;
        }

        $units = ['K' => 1024, 'M' => 1024 ** 2, 'G' => 1024 ** 3];
        $limit = (int) $limit * ($units[strtoupper(substr($limit, -1))] ?? 1);

        return memory_get_usage() + $bytes < $limit * 0.9;
    }

    /**
     * @param  bool  $keep  The upload is already plain text, so it is sent as it is when nothing had to change.
     */
    private static function text(string $path, string $text, bool $keep = false): array
    {
        if (trim($text) === '') {
            throw new FileRefused('has no text that could be read. If it is a scan, attach it as a PDF or a picture instead.');
        }

        $limit = config('assistant.files.text_chars');
        if (mb_strlen($text) > $limit) {
            throw new FileRefused('has more text than one question can carry (about '.number_format(mb_strlen($text)).' characters; the limit is '.number_format($limit).'). Attach only the part you need.');
        }

        $disk = Storage::disk('local');
        $sent = $path;

        if (! $keep || $disk->get($path) !== $text) {
            $sent = preg_replace('/\.[^.]+$/', '', $path).'.sent.txt';
            $disk->put($sent, $text);
        }

        return ['kind' => 'text', 'sent_path' => $sent, 'sent_mime' => 'text/plain', 'pages' => null];
    }

    private static function plainText(string $data): string
    {
        if (str_starts_with($data, "\xFF\xFE") || str_starts_with($data, "\xFE\xFF")) {
            $data = mb_convert_encoding($data, 'UTF-8', 'UTF-16');
        }

        $data = preg_replace('/^\xEF\xBB\xBF/', '', $data);

        if (str_contains($data, "\0")) {
            throw new FileRefused('is not a text file.');
        }

        // Files saved by older Windows programs are not in UTF-8.
        return mb_check_encoding($data, 'UTF-8') ? $data : mb_convert_encoding($data, 'UTF-8', 'Windows-1252');
    }
}
