<?php

use Illuminate\Support\Facades\Schedule;

// Run with: php artisan schedule:work  (development)
// or a cron entry calling "php artisan schedule:run" every minute (production).
Schedule::command('reminders:send')->everyMinute()->withoutOverlapping();
// Looks for new notifications every two seconds, for almost the whole minute.
Schedule::command('push:send --for=55')->everyMinute()->runInBackground()->withoutOverlapping(2);
