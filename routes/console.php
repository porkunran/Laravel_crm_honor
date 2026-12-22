<?php

use App\Actions\Alerts\SendDueAlerts;
use App\Actions\Bookings\SendBookingReminders;
use App\Actions\Integrations\CleanUpInbox;
use App\Actions\Integrations\PollMailbox;
use App\Actions\Inventory\ReleaseExpiredBlocks;
use App\Actions\Visits\SendVisitReminders;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

/*
| cPanel runs one cron line every minute: php artisan schedule:run
| Tasks run inside that process (Schedule::call) because many shared hosts disable proc_open.
*/

Schedule::call(fn () => Artisan::call('auth:clear-resets'))->name('clear-password-resets')->dailyAt('03:10');

// First-response, reminder and overdue alerts.
Schedule::call(fn () => app(SendDueAlerts::class)->handle())->name('due-alerts')->everyMinute()->withoutOverlapping(5);

// Units blocked for 48 hours go back on sale.
Schedule::call(fn () => app(ReleaseExpiredBlocks::class)->handle())->name('release-blocked-units')->everyMinute()->withoutOverlapping(5);

// A day before and 2 hours before each site visit.
Schedule::call(fn () => app(SendVisitReminders::class)->handle())->name('visit-reminders')->everyMinute()->withoutOverlapping(5);

// Payments due in 7 days, overdue payments and loans that are taking too long.
Schedule::call(fn () => app(SendBookingReminders::class)->handle())->name('booking-reminders')->dailyAt('09:00')->withoutOverlapping(30);

// New emails in the leads mailbox. Before the queue worker, so their leads are made in the same minute.
Schedule::call(fn () => app(PollMailbox::class)->handle())->name('leads-mailbox')->everyMinute()->withoutOverlapping(5);

// Events whose job was lost, and raw content that is no longer needed.
Schedule::call(fn () => app(CleanUpInbox::class)->requeueLost())->name('requeue-events')->everyFiveMinutes();
Schedule::call(fn () => app(CleanUpInbox::class)->handle())->name('clean-up-inbox')->dailyAt('03:20');

// Keep this last: it works through the queue for up to 55 seconds.
Schedule::call(fn () => Artisan::call('queue:work', ['--stop-when-empty' => true, '--max-time' => 55, '--tries' => 3, '--backoff' => 30]))
    ->name('queue-worker')
    ->everyMinute()
    ->withoutOverlapping(5);
