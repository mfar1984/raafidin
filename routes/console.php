<?php

use Illuminate\Support\Facades\Schedule;

// Needs the server's cron to run `php artisan schedule:run` every minute.
Schedule::command('files:prune')->dailyAt('03:00');
// Both follow the Security tab: how often to back up, and how long chats are kept.
Schedule::command('backup:run --auto')->dailyAt('02:00');
Schedule::command('chats:prune')->dailyAt('03:30');
// Checks the law library against the publishers' websites, as often as the AI tab says, and carries on a check someone started.
Schedule::command('laws:check --auto')->everyMinute()->withoutOverlapping(10);
