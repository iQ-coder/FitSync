<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PushKey;
use App\Models\PushSubscription;
use App\Services\Notifier;
use App\Services\WebPush;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

/** Notifications while the app is closed: each browser is turned on or off by its user. */
class PushController extends Controller
{
    private const MAX_BROWSERS = 10;

    public function key(): JsonResponse
    {
        return response()->json(['key' => PushKey::current()->public_key]);
    }

    /** Turn on for this browser. The app repeats it at every start, so the row stays current. */
    public function subscribe(Request $request): JsonResponse
    {
        $data = $request->validate([
            'endpoint' => ['required', 'string', 'max:2000'],
            'keys.p256dh' => ['required', 'string', 'max:120'],
            'keys.auth' => ['required', 'string', 'max:40'],
        ]);

        if (! WebPush::isKnownService($data['endpoint'])
            || ! WebPush::isPublicKey(WebPush::decode($data['keys']['p256dh']))
            || strlen(WebPush::decode($data['keys']['auth'])) !== 16) {
            throw ValidationException::withMessages(['endpoint' => ['This browser cannot receive notifications.']]);
        }

        $user = $request->user();
        $hash = hash('sha256', $data['endpoint']);

        // Somebody else used this browser before: they must not get notifications here any more.
        PushSubscription::where('endpoint_hash', $hash)->where('user_id', '!=', $user->id)->delete();
        PushSubscription::updateOrCreate(['endpoint_hash' => $hash], [
            'user_id' => $user->id,
            'token_id' => $user->currentAccessToken()->id,
            'endpoint' => $data['endpoint'],
            'p256dh' => $data['keys']['p256dh'],
            'auth' => $data['keys']['auth'],
        ]);

        $keep = PushSubscription::where('user_id', $user->id)->latest('updated_at')->latest('id')->limit(self::MAX_BROWSERS)->pluck('id');
        PushSubscription::where('user_id', $user->id)->whereNotIn('id', $keep)->delete();

        return response()->json(['message' => 'Notifications are on for this device.']);
    }

    public function unsubscribe(Request $request): Response
    {
        $data = $request->validate(['endpoint' => ['required', 'string', 'max:2000']]);
        PushSubscription::where('user_id', $request->user()->id)->where('endpoint_hash', hash('sha256', $data['endpoint']))->delete();

        return response()->noContent();
    }

    public function test(Request $request): JsonResponse
    {
        Notifier::send($request->user(), 'It works!', 'FitSync can reach this device, also when the app is closed.', 'test', '/notifications');

        return response()->json(['message' => 'Test sent. It arrives in a few seconds.']);
    }
}
