<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote')->hourly();

Schedule::command('app:complete-slot-bookings')->everyMinute();

Schedule::command('batches:tick')->everyMinute();

Schedule::command('fcm:prune-stale --days=60')->daily();

Schedule::command('tutor-requests:expire')->hourly();

Schedule::command('google:refresh-tokens')->monthly();
