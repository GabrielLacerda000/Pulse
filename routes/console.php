<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('follow-ups:run')->everyMinute()->withoutOverlapping();
Schedule::command('ops:health')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('telescope:prune --hours=48')->daily();
