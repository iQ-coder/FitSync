<?php

namespace App\Console\Commands;

use App\Services\BookingReminders;
use App\Services\ReminderDispatcher;
use App\Services\WaitingList;
use Illuminate\Console\Command;

class SendReminders extends Command
{
    protected $signature = 'reminders:send';

    protected $description = 'Send the reminders that are due and pass on free seats nobody took';

    public function handle(ReminderDispatcher $dispatcher, WaitingList $waiting, BookingReminders $bookings): int
    {
        $count = $dispatcher->dispatch() + $bookings->dispatch();
        $waiting->expireOffers();
        $this->info("Sent {$count} reminder(s).");

        return self::SUCCESS;
    }
}
