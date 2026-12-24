<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Poll ALL pending OTP orders every minute (both 5sim and SMS-Bus)
// Saves SMS codes to DB and auto-refunds if provider says number expired
Schedule::command('otp:check-pending-orders')
    ->everyMinute()
    ->withoutOverlapping();

// Expire activations that have passed their expires_at time
// Cancels at provider and refunds user immediately
Schedule::command('activations:expire-otp')
    ->everyMinute()
    ->withoutOverlapping();

// Auto-cancel + refund any pending activation older than 3 minutes with no SMS
Schedule::command('activations:process-expired', ['--limit=100', '--timeout=3'])
    ->everyMinute()
    ->withoutOverlapping();

// Poll pending social boost orders every 2 minutes
Schedule::command('social:check-pending-orders', ['--limit=50'])
    ->everyTwoMinutes()
    ->withoutOverlapping();

Schedule::command('giftcards:reconcile')->everyFiveMinutes();

Schedule::command('giftcards:reconcile-withdrawals')->everyMinute()->withoutOverlapping();

// Settle electricity orders that ClubKonnect had not confirmed yet
Schedule::command('electricity:reconcile')->everyMinute()->withoutOverlapping();

// Settle cable TV orders that were still pending when the customer left
Schedule::command('cable:reconcile')->everyFiveMinutes()->withoutOverlapping();
