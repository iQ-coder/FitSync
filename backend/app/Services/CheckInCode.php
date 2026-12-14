<?php

namespace App\Services;

/**
 * Rotating member QR code for gym check-in (use case "Scan QR & Check-in").
 *
 * The code is "<athleteId>.<window>.<signature>", where window changes every
 * N seconds and the signature is an HMAC-SHA256 with the application key.
 * A screenshot therefore stops working after at most two windows, which
 * prevents sharing or forging the code.
 */
class CheckInCode
{
    public function window(?int $timestamp = null): int
    {
        $seconds = max(5, (int) config('fitsync.check_in.window_seconds', 30));

        return intdiv($timestamp ?? time(), $seconds);
    }

    public function secondsLeft(): int
    {
        $seconds = max(5, (int) config('fitsync.check_in.window_seconds', 30));

        return $seconds - (time() % $seconds);
    }

    public function make(int $athleteId, ?int $window = null): string
    {
        $window ??= $this->window();

        return $athleteId.'.'.$window.'.'.$this->sign($athleteId, $window);
    }

    /** Returns the athlete id when the code is authentic and fresh, otherwise null. */
    public function verify(string $code): ?int
    {
        if (! preg_match('/^(\d+)\.(\d+)\.([a-f0-9]{64})$/', trim($code), $m)) {
            return null;
        }

        [$all, $athleteId, $window, $signature] = $m;
        $athleteId = (int) $athleteId;
        $window = (int) $window;
        $current = $this->window();

        // Accept the current and the previous window to tolerate clock skew / slow scanners.
        if ($window !== $current && $window !== $current - 1) {
            return null;
        }

        return hash_equals($this->sign($athleteId, $window), $signature) ? $athleteId : null;
    }

    private function sign(int $athleteId, int $window): string
    {
        return hash_hmac('sha256', "checkin|{$athleteId}|{$window}", (string) config('app.key'));
    }
}
