<?php

namespace App\Services;

use App\Models\PushKey;
use App\Models\PushSubscription;
use App\Models\UserNotification;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Sends new in-app notifications to the browsers that turned notifications on. Runs in the
 * background (push:send), so a slow push service never slows down the app.
 */
class PushSender
{
    /** After this time without success a notification is only shown in the app. */
    private const KEEP_TRYING_MINUTES = 60;

    private ?PushKey $key = null;

    /** @return array{sent: int, retry: bool} retry: the internet or a push service is down */
    public function sendPending(): array
    {
        $waiting = UserNotification::whereNull('pushed_at')
            ->where('is_read', false)
            ->where('created_at', '>=', now()->subMinutes(self::KEEP_TRYING_MINUTES))
            ->whereIn('user_id', PushSubscription::select('user_id')->whereHas('user', fn ($q) => $q->where('is_active', true)))
            ->orderBy('notification_id')
            ->limit(30)
            ->get();
        if ($waiting->isEmpty()) {
            return ['sent' => 0, 'retry' => false];
        }

        // Never made here, and an unreadable key stops the command: the app makes a new one when it is opened.
        $this->key = PushKey::findOrFail(1);
        $this->key->private_key;

        $browsers = PushSubscription::whereIn('user_id', $waiting->pluck('user_id')->unique())->get();
        $requests = [];
        foreach ($waiting as $notification) {
            // Not what happened before this browser was added.
            foreach ($browsers->where('user_id', $notification->user_id)->where('created_at', '<=', $notification->created_at) as $browser) {
                if ($request = $this->request($notification, $browser)) {
                    $requests["{$notification->notification_id}:{$browser->id}"] = $request;
                }
            }
        }

        $answers = $requests === [] ? [] : Http::pool(fn (Pool $pool) => array_map(
            fn (string $name) => $pool->as($name)->connectTimeout(5)->timeout(10)
                ->withHeaders($requests[$name]['headers'])
                ->withBody($requests[$name]['body'], 'application/octet-stream')
                ->withOptions(['allow_redirects' => false])
                ->post($requests[$name]['url']),
            array_keys($requests)
        ));

        return $this->record($waiting, $answers);
    }

    /** @return array{url: string, headers: array<string, string>, body: string}|null */
    private function request(UserNotification $notification, PushSubscription $browser): ?array
    {
        try {
            return [
                'url' => $browser->endpoint,
                'headers' => [
                    'Authorization' => WebPush::authorization($browser->endpoint, $this->contact(), $this->key->public_key, $this->key->private_key),
                    'Content-Encoding' => 'aes128gcm',
                    'TTL' => '86400', // a phone that is off gets it within a day
                    'Urgency' => 'high',
                ],
                'body' => WebPush::encrypt(json_encode([
                    'id' => $notification->notification_id,
                    'title' => $notification->title,
                    'body' => mb_strimwidth($notification->message, 0, 400, '...'),
                    'path' => $notification->link ?: '/notifications',
                    'test' => $notification->type === 'test',
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), WebPush::decode($browser->p256dh), WebPush::decode($browser->auth)),
            ];
        } catch (Throwable $e) {
            Log::warning('Push message could not be prepared: '.$e->getMessage());

            return null;
        }
    }

    /**
     * @param  array<string, Response|Throwable>  $answers
     * @return array{sent: int, retry: bool}
     */
    private function record(Collection $waiting, array $answers): array
    {
        $sent = 0;
        $again = [];
        $done = [];

        foreach ($answers as $name => $answer) {
            [$notificationId, $browserId] = explode(':', $name);
            $status = $answer instanceof Response ? $answer->status() : 0;

            if ($status >= 200 && $status < 300) {
                $sent++;
                $done[$notificationId] = true;
            } elseif ($status === 404 || $status === 410) {
                // The person removed the app or blocked notifications.
                PushSubscription::whereKey($browserId)->delete();
            } elseif ($status === 0 || $status === 429 || $status >= 500) {
                $again[$notificationId] = true;
            } else {
                Log::warning("A push service refused a message ({$status}): ".mb_strimwidth($answer->body(), 0, 200));
            }
        }

        // Try again only if no device got it: nobody should see the same notification twice.
        $again = array_diff_key($again, $done);
        UserNotification::whereIn('notification_id', $waiting->pluck('notification_id')->diff(array_keys($again)))->update(['pushed_at' => now()]);

        return ['sent' => $sent, 'retry' => $again !== []];
    }

    /** Push services want a way to reach the sender: the address of the site, or the site's mail address. */
    private function contact(): string
    {
        $url = (string) config('app.url');

        return config('fitsync.push.contact') ?: (str_starts_with($url, 'https://') ? $url : 'mailto:'.config('mail.from.address'));
    }
}
