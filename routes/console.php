<?php

use App\Console\Commands\RetryPendingFelCommand;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Scheduled Tasks
|--------------------------------------------------------------------------
|
| FEL contingency: retries invoices with status=sent and fel_uuid IS NULL.
| Runs every 15 minutes during business hours (Guatemala, UTC-6).
| On failure, Laravel logs the exception — no silent swallowing.
|
| Manual recovery for a specific tenant:
|   php artisan fel:retry-pending --tenant=acme --dry-run
|   php artisan fel:retry-pending --tenant=acme
|
*/

Schedule::command(RetryPendingFelCommand::class)
    ->everyFifteenMinutes()
    ->between('06:00', '22:00')  // Guatemala business hours (UTC-6 = server UTC+0 offset handled by APP_TIMEZONE)
    ->withoutOverlapping(10)      // max 10 min lock — prevents pile-up if certificador is slow
    ->runInBackground()
    ->appendOutputTo(storage_path('logs/fel-contingency.log'));
