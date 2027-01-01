<?php

namespace App\Console\Commands;

use App\Support\LawLibrary;
use Illuminate\Console\Command;

class LawsImport extends Command
{
    protected $signature = 'laws:import {--fresh : Read every law again, also those whose file has not changed}';

    protected $description = 'Put the law library that comes with the application (database/laws) into the database.';

    public function handle(): int
    {
        $count = LawLibrary::import((bool) $this->option('fresh'), fn (string $line) => $this->line($line));

        $this->info('Law library: '.$count['added'].' added, '.$count['updated'].' updated, '.$count['same'].' unchanged, '.$count['removed'].' removed'
            .($count['failed'] ? ', '.$count['failed'].' could not be read' : '').'.');

        return $count['failed'] ? self::FAILURE : self::SUCCESS;
    }
}
