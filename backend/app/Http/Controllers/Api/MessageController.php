<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Message;
use App\Models\User;
use App\Services\Notifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * FR 9: direct messages between athletes and their trainers,
 * nutritionists and gyms.
 */
class MessageController extends Controller
{
    /** Conversation list with the last message and unread count. */
    public function conversations(Request $request): JsonResponse
    {
        $me = $request->user()->id;

        $messages = Message::where('sender_id', $me)
            ->orWhere('receiver_id', $me)
            ->latest('message_id')
            ->limit(1000)
            ->get();

        $partners = $messages->groupBy(fn (Message $m) => $m->sender_id === $me ? $m->receiver_id : $m->sender_id);
        $users = User::whereIn('id', $partners->keys())->get()->keyBy('id');

        $data = $partners->map(function (Collection $msgs, $partnerId) use ($users, $me) {
            $last = $msgs->first();

            return [
                'user' => $users[$partnerId]?->toPublicArray(),
                'last_message' => $last->toApiArray(),
                'unread_count' => $msgs->where('receiver_id', $me)->where('is_read', false)->count(),
            ];
        })->filter(fn ($c) => $c['user'] !== null)->values();

        return response()->json(['data' => $data]);
    }

    /** People this user can start a conversation with. */
    public function contacts(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->contactUsers($request->user())->map->toPublicArray()->values()]);
    }

    public function thread(Request $request, string $userId): JsonResponse
    {
        $me = $request->user();
        $other = User::findOrFail($userId);

        $messages = Message::where(fn ($q) => $q->where('sender_id', $me->id)->where('receiver_id', $other->id))
            ->orWhere(fn ($q) => $q->where('sender_id', $other->id)->where('receiver_id', $me->id))
            ->orderBy('message_id')
            ->limit(500)
            ->get();

        Message::where('sender_id', $other->id)->where('receiver_id', $me->id)->where('is_read', false)->update(['is_read' => true]);

        return response()->json([
            'user' => $other->toPublicArray(),
            'can_message' => $this->canMessage($me, $other),
            'data' => $messages->map(fn (Message $m) => $m->toApiArray())->values(),
        ]);
    }

    public function send(Request $request): JsonResponse
    {
        $data = $request->validate([
            'receiver_id' => ['required', 'integer'],
            'content' => ['required', 'string', 'max:2000'],
            'booking_id' => ['sometimes', 'nullable', 'integer'],
        ]);

        $me = $request->user();
        $other = User::where('is_active', true)->findOrFail($data['receiver_id']);

        if (! $this->canMessage($me, $other)) {
            return response()->json(['message' => 'You cannot message this user.'], 403);
        }

        $bookingId = null;
        if (! empty($data['booking_id'])) {
            $booking = Booking::find($data['booking_id']);
            $bookingId = $booking && $booking->isParticipant($me) && $booking->isParticipant($other) ? $booking->booking_id : null;
        }

        $message = Message::create([
            'sender_id' => $me->id,
            'receiver_id' => $other->id,
            'booking_id' => $bookingId,
            'content' => trim($data['content']),
            'sent_at' => now(),
            'is_read' => false,
        ]);

        Notifier::send($other, 'New message from '.$me->name, mb_strimwidth($message->content, 0, 120, '...'), 'message', '/messages?user='.$me->id);

        return response()->json(['data' => $message->toApiArray()], 201);
    }

    /**
     * Athletes can talk to providers (trainers, nutritionists, gym owners)
     * and admins can talk to anyone; providers reply to athletes who
     * contacted them or are linked to them. Athletes cannot message each other.
     */
    private function canMessage(User $a, User $b): bool
    {
        if ($a->id === $b->id || ! $b->is_active) {
            return false;
        }

        if ($a->hasRole(User::ROLE_ADMIN) || $b->hasRole(User::ROLE_ADMIN)) {
            return true;
        }

        $athlete = $a->hasRole(User::ROLE_ATHLETE) ? $a : ($b->hasRole(User::ROLE_ATHLETE) ? $b : null);
        $provider = $athlete?->is($a) ? $b : $a;

        if (! $athlete || ! $provider->isProvider()) {
            return false;
        }

        // An athlete may contact any provider listed on the platform.
        if ($athlete->is($a)) {
            return true;
        }

        // A provider may write to athletes linked to them or who wrote first.
        return $this->contactUsers($provider)->contains('id', $athlete->id)
            || Message::where('sender_id', $athlete->id)->where('receiver_id', $provider->id)->exists();
    }

    private function contactUsers(User $user): Collection
    {
        $ids = collect();

        if ($user->hasRole(User::ROLE_ATHLETE)) {
            $athlete = $user->athlete;
            $ids = $ids
                ->merge($athlete->trainers()->wherePivot('status', 'active')->with('user')->get()->pluck('user.id'))
                ->merge($athlete->nutritionists()->wherePivot('status', 'active')->with('user')->get()->pluck('user.id'))
                ->merge($athlete->memberships()->with('gym.owner')->get()->pluck('gym.owner.user_id'))
                ->merge($athlete->bookings()->with(['trainer', 'nutritionist', 'gym.owner'])->get()->map(fn (Booking $b) => $b->providerUser()?->id));
        } elseif ($user->hasRole(User::ROLE_TRAINER)) {
            $ids = $user->trainer->athletes()->wherePivot('status', 'active')->pluck('athletes.user_id');
        } elseif ($user->hasRole(User::ROLE_NUTRITIONIST)) {
            $ids = $user->nutritionist->athletes()->wherePivot('status', 'active')->pluck('athletes.user_id');
        } elseif ($user->hasRole(User::ROLE_GYM_OWNER)) {
            $ids = Booking::forProvider($user)->with('athlete')->get()->pluck('athlete.user_id')
                ->merge(\App\Models\GymMembership::whereIn('gym_id', \App\Models\Gym::where('gym_owner_id', $user->gymOwner?->gym_owner_id ?? 0)->select('gym_id'))
                    ->with('athlete')->get()->pluck('athlete.user_id'));
        }

        return User::whereIn('id', $ids->filter()->unique())->where('is_active', true)->orderBy('name')->get();
    }
}
