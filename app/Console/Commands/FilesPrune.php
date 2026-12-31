<?php

namespace App\Console\Commands;

use App\Models\ChatFile;
use Illuminate\Console\Command;

class FilesPrune extends Command
{
    protected $signature = 'files:prune';

    protected $description = 'Delete uploads that were never sent with a question, for example from a browser that was closed.';

    public function handle(): int
    {
        $files = ChatFile::doesntHave('messages')->whereNull('legal_case_id')->where('created_at', '<', now()->subHours(config('assistant.files.unused_hours')))->get();
        $files->each->deleteWithContents();

        $this->info('Deleted '.$files->count().' unused '.($files->count() === 1 ? 'upload' : 'uploads').'.');

        return self::SUCCESS;
    }
}
