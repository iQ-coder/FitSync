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
        // One sender at a time, or people get everything twice. The lock ends with the process.
        $lock = fopen(storage_path('framework/push.lock'), 'c');
        if (! $lock || ! flock($lock, LOCK_EX | LOCK_NB)) {
            $this->info('Another sender is running.');

            return self::SUCCESS;
        }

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

        fclose($lock);
        $this->info("Sent {$sent} push notification(s).");

        return self::SUCCESS;
    }
}
