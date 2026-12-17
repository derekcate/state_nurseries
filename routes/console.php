<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// The server's crontab runs schedule:run every 15 minutes (see CLAUDE.md), so
// times must fall on a quarter hour. 11:00 UTC is 6 or 7 a.m. in the East.
Schedule::command('links:check')->weeklyOn(1, '11:00')->withoutOverlapping();
Schedule::command('stats:report --email')->weeklyOn(1, '11:30');
