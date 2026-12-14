<?php

use Illuminate\Support\Facades\Schedule;

// Run with: php artisan schedule:work  (development)
// or a cron entry calling "php artisan schedule:run" every minute (production).
Schedule::command('reminders:send')->everyMinute()->withoutOverlapping();
