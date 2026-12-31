<?php

namespace App\Console\Commands;

use App\Models\ActivityLog;
use App\Models\Chat;
use App\Support\Firm;
use Illuminate\Console\Command;

class ChatsPrune extends Command
{
    protected $signature = 'chats:prune';

    protected $description = 'Delete chats older than the time set under "Keep chat history for" on the Security tab.';

    public function handle(): int
    {
        $years = Firm::get('security.keep');
        if ($years === 'ever') {
            $this->info('Chats are kept until someone deletes them.');

            return self::SUCCESS;
        }

        // A chat counts from its last question, so one still in use is never removed.
        $old = Chat::where(fn ($q) => $q->where('asked_at', '<', now()->subYears((int) $years))
            ->orWhere(fn ($n) => $n->whereNull('asked_at')->where('created_at', '<', now()->subYears((int) $years))))->get();
        $old->each->deleteWithFiles();

        if ($old->isNotEmpty()) {
            ActivityLog::create(['who' => 'System', 'type' => 'Maintenance', 'action' => 'Deleted old chats', 'detail' => $old->count().' older than '.$years.' '.($years === '1' ? 'year' : 'years')]);
        }
        $this->info('Deleted '.$old->count().' '.($old->count() === 1 ? 'chat' : 'chats').'.');

        return self::SUCCESS;
    }
}
