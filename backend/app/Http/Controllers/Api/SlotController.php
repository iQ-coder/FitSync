<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AvailabilitySlot;
use App\Models\Booking;
use App\Models\Gym;
use App\Models\User;
use App\Services\BookingService;
use App\Services\Notifier;
use App\Services\WaitingList;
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
    private const CLASS_FIELDS = ['title', 'class_type', 'level', 'description', 'room', 'what_to_bring', 'coach_trainer_id'];

    public function __construct(private BookingService $bookings, private WaitingList $waiting)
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
            ->with(['trainer.user', 'nutritionist.user', 'gym', 'coach.user', 'bookings' => fn ($q) => $q->active()->with('athlete.user')])
            ->withCount(['waitlist as waiting_count' => fn ($q) => $q->where('status', 'waiting'), 'waitlist as held_count' => fn ($q) => $q->where('status', 'offered')])
            ->when(isset($data['gym_id']), fn ($q) => $q->where('gym_id', $data['gym_id']))
            ->when($scope === 'upcoming', fn ($q) => $q->where('end_time', '>=', now())->orderBy('start_time'))
            ->when($scope === 'past', fn ($q) => $q->where('end_time', '<', now())->orderByDesc('start_time'))
            ->when($scope === 'all', fn ($q) => $q->orderByDesc('start_time'))
            ->limit(200)
            ->get();

        return response()->json([
            'data' => $slots->map(fn (AvailabilitySlot $s) => $s->toApiArray() + [
                'waiting_count' => $s->waiting_count,
                'held_count' => $s->held_count,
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
        $class = $this->classFields($data, $owner);

        $created = DB::transaction(function () use ($owner, $start, $end, $repeat, $data, $class) {
            $slots = [];

            for ($week = 0; $week <= $repeat; $week++) {
                $s = $start->addWeeks($week);
                $e = $end->addWeeks($week);
                $this->assertNoOverlap($owner + $class, $s, $e);

                $slots[] = AvailabilitySlot::create($owner + $class + [
                    'start_time' => $s,
                    'end_time' => $e,
                    'session_mode' => $data['session_mode'],
                    'capacity' => $data['capacity'],
                    'price' => $data['price'] ?? null,
                    'member_price' => $this->memberPrice($data, $class + $owner),
                    'status' => 'open',
                    'booked_count' => 0,
                ]);
            }

            return $slots;
        });

        $this->tellCoach($created[0], count($created));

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
            'member_price' => ['sometimes', 'nullable', 'numeric', 'min:0'],
        ] + $this->classRules());

        $start = CarbonImmutable::parse($data['start_time'] ?? $slot->start_time)->utc();
        $end = CarbonImmutable::parse($data['end_time'] ?? $slot->end_time)->utc();

        if ($end->lte($start)) {
            throw ValidationException::withMessages(['end_time' => ['The end time must be after the start time.']]);
        }

        if (isset($data['capacity']) && $data['capacity'] < $slot->booked_count) {
            throw ValidationException::withMessages(['capacity' => ["{$slot->booked_count} seats are already booked."]]);
        }

        $timeChanged = ! $start->equalTo($slot->start_time) || ! $end->equalTo($slot->end_time);

        $owner = $slot->only(['trainer_id', 'nutritionist_id', 'gym_id']);
        $class = array_key_exists('title', $data) ? $this->classFields($data, $owner) : $slot->only(self::CLASS_FIELDS);
        $newCoach = ($class['coach_trainer_id'] ?? null) && $class['coach_trainer_id'] !== $slot->coach_trainer_id;

        if ($timeChanged || $newCoach) {
            $this->assertNoOverlap($class + $owner, $start, $end, $slot->slot_id);
        }

        DB::transaction(function () use ($slot, $data, $class, $start, $end, $timeChanged) {
            if (array_key_exists('member_price', $data) || ! $class['title']) {
                $data['member_price'] = $this->memberPrice($data, $class + $slot->only('gym_id'));
            }
            $slot->update(array_merge($data, $class, ['start_time' => $start, 'end_time' => $end]));

            if ($timeChanged) {
                // Keep bookings in sync and tell the athletes.
                foreach ($slot->bookings()->active()->with('athlete')->get() as $booking) {
                    $booking->update(['scheduled_at' => $start, 'ends_at' => $end, 'reminded_day_at' => null, 'reminded_hour_at' => null, 'moved_at' => now()]);

                    Notifier::send(
                        $booking->athlete?->user_id,
                        'Session rescheduled',
                        "{$slot->providerName()} moved your session to ".$start->timezone(config('fitsync.timezone'))->format('D d M, H:i').'. If it does not suit you, you can cancel for free.',
                        'booking',
                        '/bookings'
                    );
                }
                $this->waiting->moved($slot, $start);
            }

            // More seats: the athletes in line come first.
            $this->waiting->offerFreeSeats(AvailabilitySlot::whereKey($slot->slot_id)->lockForUpdate()->first());
        });

        if ($newCoach) {
            $this->tellCoach($slot, 1);
        }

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

        // Closed first, so the seats of the cancelled bookings are not offered to the waiting list.
        $slot->update(['status' => 'cancelled']);
        $this->waiting->close($slot);

        foreach ($slot->bookings()->active()->get() as $booking) {
            $this->bookings->cancel($booking, $request->user(), $data['reason'] ?? 'The session was cancelled by the provider.');
        }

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
            'member_price' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'repeat_weeks' => ['sometimes', 'integer', 'min:0', 'max:12'],
        ] + $this->classRules();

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

    private function classRules(): array
    {
        return [
            'title' => ['sometimes', 'nullable', 'string', 'max:80'],
            'class_type' => ['required_with:title', 'nullable', Rule::in(AvailabilitySlot::CLASS_TYPES)],
            'level' => ['sometimes', 'nullable', Rule::in(AvailabilitySlot::LEVELS)],
            'description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'room' => ['sometimes', 'nullable', 'string', 'max:60'],
            'what_to_bring' => ['sometimes', 'nullable', 'string', 'max:150'],
            'coach_trainer_id' => ['sometimes', 'nullable', 'integer'],
        ];
    }

    /** Class details; all empty when the slot has no title, because then it is a normal session. */
    private function classFields(array $data, array $owner): array
    {
        $isClass = filled($data['title'] ?? null);
        $fields = [];
        foreach (self::CLASS_FIELDS as $key) {
            $fields[$key] = $isClass ? ($data[$key] ?? null) : null;
        }
        if ($isClass) {
            $fields['level'] ??= 'all';
        }

        $fields['coach_trainer_id'] = empty($owner['gym_id']) || ! $fields['coach_trainer_id'] ? null : (int) $fields['coach_trainer_id'];
        if ($fields['coach_trainer_id'] && ! Gym::find($owner['gym_id'])->trainers()->where('trainers.trainer_id', $fields['coach_trainer_id'])->where('certification_status', 'approved')->exists()) {
            throw ValidationException::withMessages(['coach_trainer_id' => ['Choose one of the verified trainers of this gym.']]);
        }

        return $fields;
    }

    /** Only classes of a gym have a member price; gym visits are already part of every membership. */
    private function memberPrice(array $data, array $slot): ?float
    {
        return ! empty($slot['gym_id']) && ! empty($slot['title']) && isset($data['member_price']) ? (float) $data['member_price'] : null;
    }

    private function tellCoach(AvailabilitySlot $slot, int $weeks): void
    {
        if (! $slot->coach_trainer_id) {
            return;
        }

        $slot->load(['coach', 'gym']);
        $when = $slot->start_time->timezone(config('fitsync.timezone'))->format('D d M, H:i');
        Notifier::send($slot->coach?->user_id, 'You teach a class', "{$slot->gym?->name}: {$slot->title}, {$when}".($weeks > 1 ? " ({$weeks} weeks)." : '.'), 'booking', '/classes');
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

    /** A trainer/nutritionist cannot be in two places at once, also as a gym's coach (gyms may run parallel classes). */
    private function assertNoOverlap(array $owner, CarbonImmutable $start, CarbonImmutable $end, ?int $ignoreId = null): void
    {
        $trainerId = $owner['trainer_id'] ?? $owner['coach_trainer_id'] ?? null;
        $nutritionistId = $owner['nutritionist_id'] ?? null;
        if (! $trainerId && ! $nutritionistId) {
            return;
        }

        $overlap = AvailabilitySlot::query()
            ->when($trainerId, fn ($q) => $q->where(fn ($w) => $w->where('trainer_id', $trainerId)->orWhere('coach_trainer_id', $trainerId)))
            ->when(! $trainerId, fn ($q) => $q->where('nutritionist_id', $nutritionistId))
            ->where('status', 'open')
            ->when($ignoreId, fn ($q) => $q->where('slot_id', '!=', $ignoreId))
            ->where('start_time', '<', $end)
            ->where('end_time', '>', $start)
            ->exists();

        if ($overlap) {
            throw ValidationException::withMessages([
                'start_time' => [(empty($owner['gym_id']) ? 'This time overlaps another of your slots (' : 'The coach is busy at this time (').$start->timezone(config('fitsync.timezone'))->format('D d M, H:i').').'],
            ]);
        }
    }
}
