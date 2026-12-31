<?php

namespace App\Support;

use App\Models\FirmSetting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

/**
 * A backup is one zip file in private storage: every table as lines of JSON, and every uploaded file.
 * It holds client documents and sign-in details, so it is never placed under public/.
 */
class Backup
{
    /** Tables that hold nothing worth keeping: who is signed in right now, and scratch data. */
    private const SKIP = ['sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs'];

    private const FOLDER = 'backups';

    public const KEEP = 7;

    public static function folder(): string
    {
        return Storage::disk('local')->path(self::FOLDER);
    }

    /**
     * Makes a backup and returns what it is.
     *
     * @return array{file: string, size: int, at: string, by: string}
     */
    public static function run(string $by): array
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('This server cannot make zip files. Ask the host to turn on the PHP zip extension.');
        }

        @set_time_limit(0);
        File::ensureDirectoryExists(self::folder());
        $name = 'backup-'.now()->format('Y-m-d-His').'.zip';
        $path = self::folder().DIRECTORY_SEPARATOR.$name;

        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('The backup file could not be made. Check that storage/app is writable.');
        }

        $scratch = [];
        try {
            foreach (self::tables() as $table) {
                $file = tempnam(sys_get_temp_dir(), 'bk');
                $scratch[] = $file;
                $out = fopen($file, 'w');
                // Binary columns do not survive JSON, and the app has none: every file is kept on disk.
                foreach (DB::table($table)->cursor() as $row) {
                    fwrite($out, json_encode((array) $row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");
                }
                fclose($out);
                $zip->addFile($file, 'database/'.$table.'.jsonl');
            }

            $root = Storage::disk('local')->path('');
            foreach (File::allFiles($root) as $file) {
                $inside = str_replace('\\', '/', $file->getRelativePathname());
                if (! str_starts_with($inside, self::FOLDER.'/')) {
                    $zip->addFile($file->getPathname(), 'files/'.$inside);
                    // Documents and pictures barely shrink, and storing them as they are is much quicker.
                    $zip->setCompressionName('files/'.$inside, ZipArchive::CM_STORE);
                }
            }
            $zip->addFromString('README.txt', "Backup of the law assistant, made ".now()->toDayDateTimeString().".\r\n\r\n"
                ."database/  one file for each table, one row on each line, as JSON\r\nfiles/     every uploaded file\r\n\r\n"
                ."To put it back: php artisan backup:restore <this file>\r\nThe APP_KEY in .env must be the one in use when the backup was made, or two-step verification keys cannot be read.\r\n");

            if (! $zip->close()) {
                throw new RuntimeException('The backup could not be written. The disk may be full.');
            }
        } finally {
            array_map(fn (string $file) => @unlink($file), $scratch);
        }

        $made = ['file' => $name, 'size' => filesize($path), 'at' => now()->toIso8601String(), 'by' => $by];
        FirmSetting::updateOrCreate(['key' => 'backup_last'], ['value' => $made]);

        // Only the newest few are kept, so backups do not fill the disk.
        foreach (array_slice(self::all(), self::KEEP) as $old) {
            @unlink(self::folder().DIRECTORY_SEPARATOR.$old);
        }

        return $made;
    }

    /**
     * The backups on the server, newest first.
     *
     * @return list<string>
     */
    public static function all(): array
    {
        $files = array_map('basename', glob(self::folder().DIRECTORY_SEPARATOR.'backup-*.zip') ?: []);
        rsort($files);

        return $files;
    }

    /**
     * @return array{file: string, size: int, at: string, by: string}|null
     */
    public static function last(): ?array
    {
        $last = FirmSetting::find('backup_last')?->value;

        return $last && is_file(self::folder().DIRECTORY_SEPARATOR.$last['file']) ? $last : null;
    }

    /**
     * Puts a backup back: every table in it is emptied and filled again, and every file is written back.
     *
     * @return array{tables: int, rows: int, files: int}
     */
    public static function restore(string $path): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new RuntimeException('That file could not be opened as a backup.');
        }

        @set_time_limit(0);
        $count = ['tables' => 0, 'rows' => 0, 'files' => 0];
        $known = self::tables();
        Schema::disableForeignKeyConstraints();
        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entry = $zip->getNameIndex($i);
                if (preg_match('#^database/([A-Za-z0-9_]+)\.jsonl$#', $entry, $m) && in_array($m[1], $known, true)) {
                    DB::table($m[1])->delete();
                    $in = $zip->getStream($entry);
                    $rows = [];
                    while (($line = fgets($in)) !== false) {
                        if (trim($line) !== '') {
                            $rows[] = json_decode($line, true);
                        }
                        if (count($rows) === 200) {
                            DB::table($m[1])->insert($rows);
                            $count['rows'] += 200;
                            $rows = [];
                        }
                    }
                    if ($rows) {
                        DB::table($m[1])->insert($rows);
                        $count['rows'] += count($rows);
                    }
                    fclose($in);
                    $count['tables']++;
                } elseif (str_starts_with($entry, 'files/') && ! str_ends_with($entry, '/') && ! str_contains($entry, '..')) {
                    Storage::disk('local')->put(substr($entry, 6), $zip->getStream($entry));
                    $count['files']++;
                }
            }
        } finally {
            Schema::enableForeignKeyConstraints();
            $zip->close();
        }

        return $count;
    }

    /**
     * Bytes the uploaded files take, and the bytes still free on the disk they are on.
     *
     * @return array{used: int, files: int, free: ?int}
     */
    public static function storage(): array
    {
        $used = 0;
        $files = 0;
        $root = Storage::disk('local')->path('');
        if (is_dir($root)) {
            foreach (File::allFiles($root) as $file) {
                if (! str_starts_with(str_replace('\\', '/', $file->getRelativePathname()), self::FOLDER.'/')) {
                    $used += $file->getSize();
                    $files++;
                }
            }
        }
        $free = is_dir($root) ? @disk_free_space($root) : false;

        return ['used' => $used, 'files' => $files, 'free' => $free === false ? null : (int) $free];
    }

    /**
     * @return list<string>
     */
    private static function tables(): array
    {
        $names = array_map(fn (array $table) => $table['name'], Schema::getTables());

        return array_values(array_filter($names, fn (string $name) => ! in_array($name, self::SKIP, true) && ! str_starts_with($name, 'sqlite_')));
    }
}
