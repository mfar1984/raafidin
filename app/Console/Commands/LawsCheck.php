<?php

namespace App\Console\Commands;

use App\Support\LawCheck;
use Illuminate\Console\Command;

class LawsCheck extends Command
{
    protected $signature = 'laws:check {--auto : For the scheduler: start a check only when one is due, and work for under a minute}';

    protected $description = 'Check the law library against the publishers\' websites: is the file each text was taken from still the one published?';

    public function handle(): int
    {
        if ($this->option('auto')) {
            if (! LawCheck::running() && LawCheck::due()) {
                LawCheck::start();
            }
            if (LawCheck::running()) {
                LawCheck::step(50);
            }

            return self::SUCCESS;
        }

        $at = LawCheck::start();
        $this->line('Checking '.$at['total'].' laws. The publishers are asked slowly, so this takes about '.max(1, (int) ceil($at['eta'] / 60)).' minutes.');

        while (($at = LawCheck::step(20))['status'] === 'running') {
            $this->line($at['done'].' of '.$at['total'].' checked.');
        }

        $last = $at['last'] ?? [];
        $this->info('Law library: '.($last['same'] ?? 0).' unchanged, '.($last['changed'] ?? 0).' changed at the publisher, '.($last['unknown'] ?? 0).' could not be checked.');
        foreach ($at['changed'] as $law) {
            $this->line('Changed: '.$law['label'].'. '.$law['note']);
        }

        return self::SUCCESS;
    }
}
