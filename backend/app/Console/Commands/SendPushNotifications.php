<?php

namespace App\Console\Commands;

use App\Services\PushSender;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SendPushNotifications extends Command
{
    protected $signature = 'push:send {--for=0 : Keep looking for new notifications for this many seconds}';

    protected $description = 'Send new notifications to phones and computers where FitSync is closed';

    public function handle(): int
    {
        $end = time() + (int) $this->option('for');
        $sent = 0;

        do {
            // A new sender each time: the key can change while this runs.
            $result = (new PushSender)->sendPending();
            $sent += $result['sent'];
            $left = $end - time();
            if ($left > 0) {
                DB::disconnect(); // do not hold the database while waiting
                sleep(min($left, $result['retry'] ? 15 : 2));
            }
        } while ($left > 0);

        $this->info("Sent {$sent} push notification(s).");

        return self::SUCCESS;
    }
}
