<?php

namespace App\Console\Commands;

use App\Services\AttendanceBook;
use App\Services\BookingReminders;
use App\Services\ReminderDispatcher;
use App\Services\WaitingList;
use Illuminate\Console\Command;

class SendReminders extends Command
{
    protected $signature = 'reminders:send';

    protected $description = 'Send the reminders that are due pass on free seats nobody took and complete finished sessions';

    public function handle(ReminderDispatcher $dispatcher, WaitingList $waiting, BookingReminders $bookings, AttendanceBook $attendance): int
    {
        $count = $dispatcher->dispatch() + $bookings->dispatch();
        $waiting->expireOffers();
        $attendance->finishEnded();
        $this->info("Sent {$count} reminder(s).");

        return self::SUCCESS;
    }
}
