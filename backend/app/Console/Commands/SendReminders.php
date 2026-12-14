<?php

namespace App\Console\Commands;

use App\Services\ReminderDispatcher;
use Illuminate\Console\Command;

class SendReminders extends Command
{
    protected $signature = 'reminders:send';

    protected $description = 'Send the workout, meal and supplement reminders that are due';

    public function handle(ReminderDispatcher $dispatcher): int
    {
        $count = $dispatcher->dispatch();
        $this->info("Sent {$count} reminder(s).");

        return self::SUCCESS;
    }
}
