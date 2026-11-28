<?php

use Illuminate\Support\Facades\Schedule;

// Scheduled voting operations (run `php artisan schedule:work` locally, cron `schedule:run` in production)
Schedule::command('competitions:sync-status')->everyMinute()->withoutOverlapping();
Schedule::command('leaderboard:snapshot')->hourly()->withoutOverlapping();
Schedule::command('votes:recount')->dailyAt('03:00')->withoutOverlapping();
Schedule::command('verifications:prune')->dailyAt('04:00');
Schedule::command('sanctum:prune-expired --hours=24')->daily();
