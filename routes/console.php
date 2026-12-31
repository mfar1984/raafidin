<?php

use Illuminate\Support\Facades\Schedule;

// Needs the server's cron to run `php artisan schedule:run` every minute.
Schedule::command('files:prune')->dailyAt('03:00');
// Both follow the Security tab: how often to back up, and how long chats are kept.
Schedule::command('backup:run --auto')->dailyAt('02:00');
Schedule::command('chats:prune')->dailyAt('03:30');
