<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Needs a real cron entry calling "php artisan schedule:run" every minute
// on the server (standard Laravel scheduler setup) - nothing in this file
// fires on its own without that.
Schedule::command('digest:executive')
    ->weeklyOn(1, '07:00')
    ->timezone(config('app.timezone'))
    ->withoutOverlapping();
