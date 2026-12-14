<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AvailabilitySlot;
use App\Models\Booking;
use App\Models\Gym;
use App\Models\User;
use App\Services\BookingService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * FR 15: providers publish, edit and cancel their available slots;
 * booked athletes are notified when a slot is cancelled.
 */
class SlotController extends Controller
{
    public function __construct(private BookingService $bookings)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'scope' => ['sometimes', Rule::in(['upcoming', 'past', 'all'])],
            'gym_id' => ['sometimes', 'integer'],
        ]);

        $scope = $data['scope'] ?? 'upcoming';

        $slots = AvailabilitySlot::ownedBy($request->user())
            ->with(['trainer.user', 'nutritionist.user', 'gym', 'bookings' => fn ($q) => $q->active()->with('athlete.user')])
            ->when(isset($data['gym_id']), fn ($q) => $q->where('gym_id', $data['gym_id']))
            ->when($scope === 'upcoming', fn ($q) => $q->where('end_time', '>=', now())->orderBy('start_time'))
            ->when($scope === 'past', fn ($q) => $q->where('end_time', '<', now())->orderByDesc('start_time'))
            ->when($scope === 'all', fn ($q) => $q->orderByDesc('start_time'))
            ->limit(200)
            ->get();

        return response()->json([
            'data' => $slots->map(fn (AvailabilitySlot $s) => $s->toApiArray() + [
                'attendees' => $s->bookings->map(fn (Booking $b) => [
                    'booking_id' => $b->booking_id,
                    'name' => $b->athlete?->user?->name,
                    'status' => $b->status,
                ])->values(),
            ])->values(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = $this->validated($request, $user);

        $owner = $this->ownerColumns($user, $data['gym_id'] ?? null);
        $start = CarbonImmutable::parse($data['start_time'])->utc();
        $end = CarbonImmutable::parse($data['end_time'])->utc();
        $repeat = (int) ($data['repeat_weeks'] ?? 0);

        $created = DB::transaction(function () use ($owner, $start, $end, $repeat, $data) {
            $slots = [];

            for ($week = 0; $week <= $repeat; $week++) {
                $s = $start->addWeeks($week);
                $e = $end->addWeeks($week);
                $this->assertNoOverlap($owner, $s, $e);

                $slots[] = AvailabilitySlot::create($owner + [
                    'start_time' => $s,
                    'end_time' => $e,
                    'session_mode' => $data['session_mode'],
                    'capacity' => $data['capacity'],
                    'price' => $data['price'] ?? null,
                    'status' => 'open',
                    'booked_count' => 0,
                ]);
            }

            return $slots;
        });

        return response()->json([
            'message' => count($created) > 1 ? count($created).' slots created.' : 'Slot created.',
            'data' => collect($created)->map(fn (AvailabilitySlot $s) => $s->fresh(['trainer.user', 'nutritionist.user', 'gym'])->toApiArray()),
        ], 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $slot = AvailabilitySlot::ownedBy($request->user())->findOrFail($id);

        if ($slot->status !== 'open') {
            return response()->json(['message' => 'A cancelled slot cannot be edited.'], 409);
        }

        $data = $request->validate([
            'start_time' => ['sometimes', 'date', 'after:now'],
            'end_time' => ['sometimes', 'date'],
            'session_mode' => ['sometimes', Rule::in(['in_person', 'online'])],
            'capacity' => ['sometimes', 'integer', 'min:1', 'max:500'],
            'price' => ['sometimes', 'nullable', 'numeric', 'min:0'],
        ]);

        $start = CarbonImmutable::parse($data['start_time'] ?? $slot->start_time)->utc();
        $end = CarbonImmutable::parse($data['end_time'] ?? $slot->end_time)->utc();

        if ($end->lte($start)) {
            throw ValidationException::withMessages(['end_time' => ['The end time must be after the start time.']]);
        }

        if (isset($data['capacity']) && $data['capacity'] < $slot->booked_count) {
            throw ValidationException::withMessages(['capacity' => ["{$slot->booked_count} seats are already booked."]]);
        }

        $timeChanged = ! $start->equalTo($slot->start_time) || ! $end->equalTo($slot->end_time);

        if ($timeChanged) {
            $this->assertNoOverlap($slot->only(['trainer_id', 'nutritionist_id', 'gym_id']), $start, $end, $slot->slot_id);
        }

        DB::transaction(function () use ($slot, $data, $start, $end, $timeChanged) {
            $slot->update(array_merge($data, ['start_time' => $start, 'end_time' => $end]));

            if ($timeChanged) {
                // Keep bookings in sync and tell the athletes.
                foreach ($slot->bookings()->active()->with('athlete')->get() as $booking) {
                    $booking->update(['scheduled_at' => $start, 'ends_at' => $end]);

                    \App\Services\Notifier::send(
                        $booking->athlete?->user_id,
                        'Session rescheduled',
                        "{$slot->providerName()} moved your session to ".$start->timezone(config('fitsync.timezone'))->format('D d M, H:i').'.',
                        'booking',
                        '/bookings'
                    );
                }
            }
        });

        return response()->json([
            'message' => 'Slot updated.',
            'data' => $slot->fresh(['trainer.user', 'nutritionist.user', 'gym'])->toApiArray(),
        ]);
    }

    /** Cancel a slot: every active booking is cancelled and refunded, athletes are notified. */
    public function destroy(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['reason' => ['sometimes', 'nullable', 'string', 'max:255']]);
        $slot = AvailabilitySlot::ownedBy($request->user())->findOrFail($id);

        foreach ($slot->bookings()->active()->get() as $booking) {
            $this->bookings->cancel($booking, $request->user(), $data['reason'] ?? 'The session was cancelled by the provider.');
        }

        $slot->update(['status' => 'cancelled']);

        return response()->json(['message' => 'Slot cancelled.']);
    }

    private function validated(Request $request, User $user): array
    {
        $rules = [
            'start_time' => ['required', 'date', 'after:now'],
            'end_time' => ['required', 'date', 'after:start_time'],
            'session_mode' => ['required', Rule::in(['in_person', 'online'])],
            'capacity' => ['required', 'integer', 'min:1', 'max:500'],
            'price' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'repeat_weeks' => ['sometimes', 'integer', 'min:0', 'max:12'],
        ];

        if ($user->hasRole(User::ROLE_GYM_OWNER)) {
            $rules['gym_id'] = ['required', 'integer'];
            $rules['session_mode'] = ['required', Rule::in(['in_person'])];
        }

        $data = $request->validate($rules);

        $start = CarbonImmutable::parse($data['start_time']);
        $end = CarbonImmutable::parse($data['end_time']);

        if ($start->diffInMinutes($end) > 12 * 60) {
            throw ValidationException::withMessages(['end_time' => ['A session cannot be longer than 12 hours.']]);
        }

        return $data;
    }

    private function ownerColumns(User $user, ?int $gymId): array
    {
        return match ($user->role) {
            User::ROLE_TRAINER => ['trainer_id' => $user->trainer->trainer_id],
            User::ROLE_NUTRITIONIST => ['nutritionist_id' => $user->nutritionist->nutritionist_id],
            User::ROLE_GYM_OWNER => ['gym_id' => Gym::where('gym_owner_id', $user->gymOwner?->gym_owner_id)
                ->findOrFail($gymId)->gym_id],
        };
    }

    /** A trainer/nutritionist cannot be in two places at once (gyms may run parallel classes). */
    private function assertNoOverlap(array $owner, CarbonImmutable $start, CarbonImmutable $end, ?int $ignoreId = null): void
    {
        if (! empty($owner['gym_id'])) {
            return;
        }

        $column = ! empty($owner['trainer_id']) ? 'trainer_id' : 'nutritionist_id';

        $overlap = AvailabilitySlot::where($column, $owner[$column])
            ->where('status', 'open')
            ->when($ignoreId, fn ($q) => $q->where('slot_id', '!=', $ignoreId))
            ->where('start_time', '<', $end)
            ->where('end_time', '>', $start)
            ->exists();

        if ($overlap) {
            throw ValidationException::withMessages([
                'start_time' => ['This time overlaps another of your slots ('.$start->timezone(config('fitsync.timezone'))->format('D d M, H:i').').'],
            ]);
        }
    }
}
