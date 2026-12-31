<?php

use Illuminate\Support\Facades\Schedule;

// Needs the server's cron to run `php artisan schedule:run` every minute.
Schedule::command('files:prune')->dailyAt('03:00');
