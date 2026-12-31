<?php

namespace App\Console\Commands;

use App\Models\ActivityLog;
use App\Support\Backup;
use Illuminate\Console\Command;
use RuntimeException;

class BackupRestore extends Command
{
    protected $signature = 'backup:restore {file : A backup zip file, or its name in storage/app/private/backups} {--force : Do not ask first}';

    protected $description = 'Put a backup back. Everything now in the database is replaced by what the backup holds.';

    public function handle(): int
    {
        $file = $this->argument('file');
        $path = is_file($file) ? $file : Backup::folder().DIRECTORY_SEPARATOR.basename($file);
        if (! is_file($path)) {
            $this->error('There is no backup file at '.$path.'.');

            return self::FAILURE;
        }

        if (! $this->option('force') && ! $this->confirm('This replaces every chat, case, person and setting with what was in the backup. Anything added since is lost. Go on?')) {
            $this->info('Nothing was changed.');

            return self::SUCCESS;
        }

        try {
            $count = Backup::restore($path);
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        ActivityLog::create(['who' => 'System', 'type' => 'Maintenance', 'action' => 'Backup restored', 'detail' => basename($path)]);
        $this->info('Restored '.$count['rows'].' rows in '.$count['tables'].' tables and '.$count['files'].' files. Everyone has to sign in again.');

        return self::SUCCESS;
    }
}
