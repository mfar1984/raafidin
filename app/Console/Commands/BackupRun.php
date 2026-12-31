<?php

namespace App\Console\Commands;

use App\Models\ActivityLog;
use App\Support\Backup;
use App\Support\Firm;
use Illuminate\Console\Command;
use RuntimeException;

class BackupRun extends Command
{
    protected $signature = 'backup:run {--auto : Follow the Security tab: every day, every week (Sundays), or not at all}';

    protected $description = 'Back up the database and every uploaded file into one zip file under storage/app/private/backups.';

    public function handle(): int
    {
        if ($this->option('auto')) {
            $often = Firm::get('security.backup');
            if ($often === 'off' || ($often === 'week' && ! now()->isSunday())) {
                $this->info('No backup is due today.');

                return self::SUCCESS;
            }
        }

        try {
            $made = Backup::run($this->option('auto') ? 'System' : 'The server');
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());
            ActivityLog::create(['who' => 'System', 'type' => 'Maintenance', 'action' => 'Backup failed', 'detail' => $e->getMessage()]);

            return self::FAILURE;
        }

        ActivityLog::create([
            'who' => 'System', 'type' => 'Maintenance', 'action' => 'Backup completed',
            'detail' => $this->option('auto') ? 'Automatic backup' : 'Started from the server',
        ]);
        $this->info('Backed up to '.Backup::folder().DIRECTORY_SEPARATOR.$made['file'].' ('.round($made['size'] / 1048576, 1).' MB).');

        return self::SUCCESS;
    }
}
