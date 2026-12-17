<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Athlete;
use App\Models\Equipment;
use App\Models\Gym;
use App\Models\GymAttendance;
use App\Models\GymMembership;
use App\Models\MaintenanceSchedule;
use App\Models\Payment;
use App\Models\Trainer;
use App\Models\User;
use App\Services\AttendanceBook;
use App\Services\BookingService;
use App\Services\CheckInCode;
use App\Services\MembershipUpgrade;
use App\Services\Notifier;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Gym owner dashboard (FR 21-25): gyms, trainers, memberships, equipment
 * and maintenance, QR check-in at the gate, attendance and revenue reports.
 */
class GymOwnerController extends Controller
{
    // ---------------------------------------------------------------- gyms

    public function gyms(Request $request): JsonResponse
    {
        $gyms = $this->ownerGyms($request)
            ->withCount([
                'memberships as active_members_count' => fn ($q) => $q->validOn(),
                'equipment',
                'trainers',
            ])
            ->orderBy('name')
            ->get();

        return response()->json(['data' => $gyms->map(fn (Gym $g) => $g->toDirectoryArray() + [
            'active_members_count' => $g->active_members_count,
            'equipment_count' => $g->equipment_count,
            'trainers_count' => $g->trainers_count,
        ])->values()]);
    }

    public function storeGym(Request $request): JsonResponse
    {
        $data = $request->validate($this->gymRules());
        $this->checkVipPrice($data);

        $gym = Gym::create($data + [
            'gym_owner_id' => $request->user()->gymOwner->gym_owner_id,
            'is_active' => true,
        ]);

        return response()->json(['message' => 'Gym created.', 'data' => $gym->toDirectoryArray()], 201);
    }

    public function updateGym(Request $request, string $gymId): JsonResponse
    {
        $gym = $this->gym($request, $gymId);
        $rules = array_map(fn ($r) => array_merge(['sometimes'], array_diff($r, ['required'])), $this->gymRules());
        $rules['is_active'] = ['sometimes', 'boolean'];

        $data = $request->validate($rules);
        $this->checkVipPrice($data + $gym->only(['monthly_price', 'vip_monthly_price']));
        $gym->update($data);

        return response()->json(['message' => 'Gym updated.', 'data' => $gym->fresh()->toDirectoryArray()]);
    }

    private function checkVipPrice(array $data): void
    {
        if (isset($data['vip_monthly_price']) && (float) $data['vip_monthly_price'] < (float) $data['monthly_price']) {
            throw ValidationException::withMessages(['vip_monthly_price' => ['VIP cannot cost less than the normal membership.']]);
        }
    }

    private function gymRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:2000'],
            'location' => ['required', 'string', 'max:150'],
            // Both or neither: a pin on the map for "Gyms near me".
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'capacity' => ['required', 'integer', 'min:1', 'max:10000'],
            'session_price' => ['required', 'numeric', 'min:0'],
            'monthly_price' => ['required', 'numeric', 'min:0'],
            'vip_monthly_price' => ['nullable', 'numeric', 'min:0'],
            'opening_hours' => ['nullable', 'string', 'max:100'],
        ];
    }

    // ------------------------------------------------------------ trainers

    public function trainers(Request $request, string $gymId): JsonResponse
    {
        $gym = $this->gym($request, $gymId);

        return response()->json(['data' => $gym->trainers()->with('user')->get()->map(fn (Trainer $t) => $t->toDirectoryArray() + [
            'email' => $t->user?->email,
            'certification_status' => $t->certification_status,
            'hire_date' => $t->pivot->hire_date,
            'employment_type' => $t->pivot->employment_type,
            'status' => $t->pivot->status,
        ])->values()]);
    }

    /** FR 21: link a trainer account to the gym by email. */
    public function addTrainer(Request $request, string $gymId): JsonResponse
    {
        $gym = $this->gym($request, $gymId);

        $data = $request->validate([
            'email' => ['required', 'email'],
            'employment_type' => ['required', Rule::in(['full_time', 'part_time', 'freelance'])],
            'hire_date' => ['sometimes', 'date_format:Y-m-d'],
        ]);

        $user = User::where('email', mb_strtolower($data['email']))->where('role', User::ROLE_TRAINER)->first();

        if (! $user?->trainer) {
            return response()->json(['message' => 'No trainer account uses this email.'], 404);
        }

        $gym->trainers()->syncWithoutDetaching([
            $user->trainer->trainer_id => [
                'hire_date' => $data['hire_date'] ?? now(config('fitsync.timezone'))->toDateString(),
                'employment_type' => $data['employment_type'],
                'status' => 'active',
            ],
        ]);

        Notifier::send($user, 'Added to a gym', "{$gym->name} added you to its trainers.", 'system', '/profile');

        return response()->json(['message' => 'Trainer linked to the gym.'], 201);
    }

    public function updateTrainer(Request $request, string $gymId, string $trainerId): JsonResponse
    {
        $gym = $this->gym($request, $gymId);
        abort_unless($gym->trainers()->where('trainers.trainer_id', $trainerId)->exists(), 404);

        $data = $request->validate([
            'employment_type' => ['sometimes', Rule::in(['full_time', 'part_time', 'freelance'])],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
        ]);

        $gym->trainers()->updateExistingPivot($trainerId, $data);

        return response()->json(['message' => 'Trainer updated.']);
    }

    public function removeTrainer(Request $request, string $gymId, string $trainerId): JsonResponse
    {
        $gym = $this->gym($request, $gymId);
        $gym->trainers()->detach($trainerId);

        return response()->json(['message' => 'Trainer removed from the gym.']);
    }

    // --------------------------------------------------------- memberships

    public function memberships(Request $request, string $gymId): JsonResponse
    {
        $gym = $this->gym($request, $gymId);
        $data = $request->validate(['status' => ['sometimes', Rule::in(['active', 'pending', 'cancelled', 'expired', 'all'])]]);
        $status = $data['status'] ?? 'all';

        $this->expireMemberships($gym);

        $memberships = $gym->memberships()
            ->with(['athlete.user', 'gym'])
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->latest('membership_id')
            ->get();

        return response()->json(['data' => $memberships->map(fn (GymMembership $m) => $m->toApiArray())->values()]);
    }

    /** FR 22: register a member at the desk (paid in cash). */
    public function storeMembership(Request $request, string $gymId, BookingService $bookings): JsonResponse
    {
        $gym = $this->gym($request, $gymId);

        $data = $request->validate([
            'email' => ['required', 'email'],
            'membership_type' => ['required', Rule::in(array_keys(config('fitsync.membership_months')))],
            'tier' => ['sometimes', Rule::in(['standard', 'vip'])],
            'start_date' => ['sometimes', 'date_format:Y-m-d'],
        ]);

        $athlete = User::where('email', mb_strtolower($data['email']))->where('role', User::ROLE_ATHLETE)->first()?->athlete;

        if (! $athlete) {
            return response()->json(['message' => 'No athlete account uses this email.'], 404);
        }

        $membership = DB::transaction(function () use ($gym, $athlete, $data, $request, $bookings) {
            $membership = MembershipController::createMembership($gym, $athlete, $data['membership_type'], $data['start_date'] ?? null, tier: $data['tier'] ?? 'standard');

            $payment = Payment::create([
                'athlete_id' => $athlete->athlete_id,
                'membership_id' => $membership->membership_id,
                'amount' => $membership->price,
                'method' => 'cash',
                'status' => 'pending',
            ]);

            $bookings->markCashPaid($payment, $request->user());

            return $membership;
        });

        Notifier::send($athlete->user_id, 'Membership activated', "Your {$membership->membership_type} membership at {$gym->name} is active until {$membership->end_date->format('Y-m-d')}.", 'payment', '/memberships');

        return response()->json(['message' => 'Membership registered.', 'data' => $membership->load('athlete.user', 'gym')->toApiArray()], 201);
    }

    /** FR 22: renew (a new period starting after the current one, paid at the desk). */
    public function renewMembership(Request $request, string $gymId, string $membershipId, BookingService $bookings): JsonResponse
    {
        $gym = $this->gym($request, $gymId);
        $old = $gym->memberships()->with('athlete')->findOrFail($membershipId);

        $data = $request->validate([
            'membership_type' => ['sometimes', Rule::in(array_keys(config('fitsync.membership_months')))],
        ]);

        $membership = DB::transaction(function () use ($gym, $old, $data, $request, $bookings) {
            $membership = MembershipController::createMembership($gym, $old->athlete, $data['membership_type'] ?? $old->membership_type, tier: $old->tier);

            $payment = Payment::create([
                'athlete_id' => $old->athlete_id,
                'membership_id' => $membership->membership_id,
                'amount' => $membership->price,
                'method' => 'cash',
                'status' => 'pending',
            ]);

            $bookings->markCashPaid($payment, $request->user());

            return $membership;
        });

        Notifier::send($old->athlete->user_id, 'Membership renewed', "Your membership at {$gym->name} was renewed until {$membership->end_date->format('Y-m-d')}.", 'payment', '/memberships');

        return response()->json(['message' => 'Membership renewed.', 'data' => $membership->load('athlete.user', 'gym')->toApiArray()], 201);
    }

    /** Standard -> VIP, the difference paid in cash at the desk. */
    public function upgradeMembership(Request $request, string $gymId, string $membershipId, MembershipUpgrade $upgrade): JsonResponse
    {
        $data = $request->validate(['expected_price' => ['required', 'numeric', 'min:0']]);
        $membership = $this->gym($request, $gymId)->memberships()->findOrFail($membershipId);
        $result = $upgrade->run($membership->membership_id, (float) $data['expected_price'], null, $request->user());

        return response()->json(['message' => $result['message'], 'data' => ($result['membership'] ?? null)?->toApiArray()], $result['status']);
    }

    /** A member reserved online and paid cash at the desk: record it and activate the membership. */
    public function confirmMembershipPayment(Request $request, string $gymId, string $membershipId, BookingService $bookings): JsonResponse
    {
        $gym = $this->gym($request, $gymId);
        $membership = $gym->memberships()->with(['athlete', 'payments'])->findOrFail($membershipId);
        $payment = $membership->payments->firstWhere('status', 'pending');

        if ($membership->status !== 'pending' || ! $payment) {
            return response()->json(['message' => 'This membership is not waiting for payment.'], 409);
        }

        DB::transaction(function () use ($membership, $payment, $request, $bookings) {
            $bookings->markCashPaid($payment, $request->user());
            $membership->update(['status' => 'active']);
        });

        Notifier::send($membership->athlete->user_id, 'Membership activated', "Your membership at {$gym->name} is now active.", 'payment', '/memberships');

        return response()->json(['message' => 'Payment recorded. Membership is active.', 'data' => $membership->fresh(['athlete.user', 'gym'])->toApiArray()]);
    }

    public function cancelMembership(Request $request, string $gymId, string $membershipId): JsonResponse
    {
        $gym = $this->gym($request, $gymId);
        $membership = $gym->memberships()->with('athlete')->findOrFail($membershipId);

        if (in_array($membership->status, ['cancelled', 'expired', 'upgraded'], true)) {
            return response()->json(['message' => 'This membership is not active.'], 409);
        }

        $membership->update(['status' => 'cancelled']);

        Notifier::send($membership->athlete->user_id, 'Membership cancelled', "Your membership at {$gym->name} was cancelled.", 'system', '/memberships');

        return response()->json(['message' => 'Membership cancelled.', 'data' => $membership->load('athlete.user', 'gym')->toApiArray()]);
    }

    // ---------------------------------------------------------- equipment

    public function equipment(Request $request, string $gymId): JsonResponse
    {
        $gym = $this->gym($request, $gymId);

        return response()->json(['data' => $gym->equipment()->with('maintenance')->orderBy('name')->get()]);
    }

    public function storeEquipment(Request $request, string $gymId): JsonResponse
    {
        $gym = $this->gym($request, $gymId);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'type' => ['nullable', 'string', 'max:60'],
            'status' => ['sometimes', Rule::in(['operational', 'maintenance', 'out_of_order'])],
        ]);

        $equipment = $gym->equipment()->create($data + ['status' => 'operational']);

        return response()->json(['message' => 'Equipment added.', 'data' => $equipment->load('maintenance')], 201);
    }

    public function updateEquipment(Request $request, string $gymId, string $equipmentId): JsonResponse
    {
        $equipment = $this->gym($request, $gymId)->equipment()->findOrFail($equipmentId);

        $equipment->update($request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'type' => ['sometimes', 'nullable', 'string', 'max:60'],
            'status' => ['sometimes', Rule::in(['operational', 'maintenance', 'out_of_order'])],
        ]));

        return response()->json(['message' => 'Equipment updated.', 'data' => $equipment->fresh('maintenance')]);
    }

    public function destroyEquipment(Request $request, string $gymId, string $equipmentId)
    {
        $this->gym($request, $gymId)->equipment()->findOrFail($equipmentId)->delete();

        return response()->noContent();
    }

    /** FR 23: schedule periodic maintenance. */
    public function storeMaintenance(Request $request, string $gymId, string $equipmentId): JsonResponse
    {
        $equipment = $this->gym($request, $gymId)->equipment()->findOrFail($equipmentId);

        $data = $request->validate([
            'scheduled_date' => ['required', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'repeat_every_days' => ['sometimes', 'integer', 'min:1', 'max:365'],
            'occurrences' => ['sometimes', 'integer', 'min:1', 'max:24'],
        ]);

        $count = (int) ($data['occurrences'] ?? 1);
        $every = (int) ($data['repeat_every_days'] ?? 30);
        $date = CarbonImmutable::createFromFormat('!Y-m-d', $data['scheduled_date']);

        for ($i = 0; $i < $count; $i++) {
            $equipment->maintenance()->create([
                'scheduled_date' => $date->addDays($i * $every)->toDateString(),
                'status' => 'scheduled',
                'notes' => $data['notes'] ?? null,
            ]);
        }

        return response()->json(['message' => 'Maintenance scheduled.', 'data' => $equipment->fresh('maintenance')], 201);
    }

    public function updateMaintenance(Request $request, string $gymId, string $maintenanceId): JsonResponse
    {
        $gym = $this->gym($request, $gymId);
        $item = MaintenanceSchedule::whereIn('equipment_id', $gym->equipment()->select('equipment_id'))->findOrFail($maintenanceId);

        $data = $request->validate([
            'scheduled_date' => ['sometimes', 'date_format:Y-m-d'],
            'status' => ['sometimes', Rule::in(['scheduled', 'done', 'cancelled'])],
            'notes' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ]);

        $item->update($data);

        // Finishing maintenance puts the machine back in service.
        if (($data['status'] ?? null) === 'done' && $item->equipment->status === 'maintenance') {
            $item->equipment->update(['status' => 'operational']);
        }

        return response()->json(['message' => 'Maintenance updated.', 'data' => $item->fresh()]);
    }

    // ------------------------------------------------- check-in & reports

    /**
     * Use case 4 "Scan QR & Check-in": the gate scanner (owner's device)
     * reads the member's rotating QR code.
     */
    public function checkIn(Request $request, string $gymId, CheckInCode $codes, AttendanceBook $book): JsonResponse
    {
        $gym = $this->gym($request, $gymId);
        $data = $request->validate(['code' => ['required', 'string', 'max:200']]);

        $athleteId = $codes->verify($data['code']);

        if (! $athleteId) {
            return response()->json([
                'access' => 'denied',
                'message' => 'Invalid or expired QR code. Ask the member to refresh it.',
            ], 422);
        }

        $athlete = Athlete::with('user')->find($athleteId);

        if (! $athlete || ! $athlete->user?->is_active) {
            return response()->json(['access' => 'denied', 'message' => 'Unknown member.'], 422);
        }

        $membership = $athlete->memberships()->where('gym_id', $gym->gym_id)->validOn()
            ->orderByRaw("CASE WHEN tier = 'vip' THEN 0 ELSE 1 END")->latest('end_date')->first();

        // A confirmed gym session around now also grants entry, and the athlete came to it.
        $session = $athlete->bookings()
            ->where('gym_id', $gym->gym_id)
            ->where('status', 'confirmed')
            ->where('scheduled_at', '<=', now()->addHour())
            ->where('ends_at', '>=', now())
            ->orderBy('scheduled_at')
            ->first();
        $booking = $membership ? null : $session;

        if (! $membership && ! $booking) {
            Notifier::send($athlete->user_id, 'Entry refused', "You have no active membership at {$gym->name}. Please renew it to enter.", 'system', '/memberships');

            return response()->json([
                'access' => 'denied',
                'member' => $athlete->user->name,
                'message' => 'No active membership. Please renew the subscription.',
            ], 403);
        }

        $attendance = GymAttendance::create([
            'gym_id' => $gym->gym_id,
            'athlete_id' => $athlete->athlete_id,
            'membership_id' => $membership?->membership_id,
            'booking_id' => $booking?->booking_id,
            'check_in_time' => now(),
        ]);
        if ($session) {
            $book->mark($session, true);
        }

        return response()->json([
            'access' => 'granted',
            'member' => $athlete->user->name,
            'tier' => $membership?->tier,
            'message' => "Welcome, {$athlete->user->name}!",
            'membership_end_date' => $membership?->end_date?->format('Y-m-d'),
            'check_in_time' => $attendance->check_in_time->toIso8601String(),
        ]);
    }

    public function attendance(Request $request, string $gymId): JsonResponse
    {
        $gym = $this->gym($request, $gymId);
        $data = $request->validate(['date' => ['sometimes', 'date_format:Y-m-d']]);

        $tz = config('fitsync.timezone');
        $day = CarbonImmutable::createFromFormat('!Y-m-d', $data['date'] ?? now($tz)->toDateString(), $tz);

        $rows = $gym->attendances()
            ->with('athlete.user')
            ->where('check_in_time', '>=', $day->utc())
            ->where('check_in_time', '<', $day->addDay()->utc())
            ->latest('check_in_time')
            ->get();

        return response()->json([
            'date' => $day->toDateString(),
            'data' => $rows->map(fn (GymAttendance $a) => [
                'attendance_id' => $a->attendance_id,
                'member' => $a->athlete?->user?->name,
                'check_in_time' => $a->check_in_time->toIso8601String(),
                'via' => $a->membership_id ? 'membership' : 'booking',
            ])->values(),
        ]);
    }

    /** FR 24: monthly attendance and revenue report. */
    public function report(Request $request, string $gymId): JsonResponse
    {
        $gym = $this->gym($request, $gymId);
        $data = $request->validate(['month' => ['sometimes', 'date_format:Y-m']]);

        $tz = config('fitsync.timezone');
        $start = CarbonImmutable::createFromFormat('!Y-m', $data['month'] ?? now($tz)->format('Y-m'), $tz);
        $end = $start->addMonth();

        $attendance = $gym->attendances()
            ->where('check_in_time', '>=', $start->utc())
            ->where('check_in_time', '<', $end->utc())
            ->get(['check_in_time', 'athlete_id']);

        $daily = [];
        for ($d = $start; $d->lt($end); $d = $d->addDay()) {
            $daily[$d->toDateString()] = 0;
        }
        foreach ($attendance as $a) {
            $key = CarbonImmutable::parse($a->check_in_time)->timezone($tz)->toDateString();
            if (isset($daily[$key])) {
                $daily[$key]++;
            }
        }

        $payments = Payment::earned()
            ->where('payment_date', '>=', $start->utc())
            ->where('payment_date', '<', $end->utc())
            ->where(fn ($q) => $q
                ->whereIn('membership_id', $gym->memberships()->select('membership_id'))
                ->orWhereIn('booking_id', $gym->bookings()->select('booking_id')))
            ->get(['amount', 'refunded_amount', 'status', 'membership_id', 'booking_id']);

        $membershipRevenue = $payments->whereNotNull('membership_id')->sum(fn (Payment $p) => $p->keptAmount());
        $sessionRevenue = $payments->whereNotNull('booking_id')->sum(fn (Payment $p) => $p->keptAmount());

        return response()->json([
            'gym_id' => $gym->gym_id,
            'month' => $start->format('Y-m'),
            'currency' => config('fitsync.currency'),
            'attendance_total' => $attendance->count(),
            'unique_members' => $attendance->pluck('athlete_id')->unique()->count(),
            'attendance_daily' => collect($daily)->map(fn ($count, $date) => ['date' => $date, 'count' => $count])->values(),
            'revenue_total' => round($membershipRevenue + $sessionRevenue, 2),
            'revenue_memberships' => round($membershipRevenue, 2),
            'revenue_sessions' => round($sessionRevenue, 2),
            'active_members' => $gym->memberships()->validOn()->count(),
            'vip_members' => $gym->memberships()->validOn()->where('tier', 'vip')->count(),
            'new_memberships' => $gym->memberships()
                ->whereNull('upgraded_from')
                ->where('created_at', '>=', $start->utc())
                ->where('created_at', '<', $end->utc())
                ->count(),
            'equipment_in_maintenance' => $gym->equipment()->where('status', '!=', 'operational')->count(),
            'upcoming_maintenance' => MaintenanceSchedule::whereIn('equipment_id', $gym->equipment()->select('equipment_id'))
                ->where('status', 'scheduled')
                ->whereDate('scheduled_date', '>=', now($tz)->toDateString())
                ->count(),
        ]);
    }

    // ------------------------------------------------------------ helpers

    private function ownerGyms(Request $request)
    {
        return Gym::where('gym_owner_id', $request->user()->gymOwner?->gym_owner_id ?? 0);
    }

    private function gym(Request $request, string $gymId): Gym
    {
        return $this->ownerGyms($request)->findOrFail($gymId);
    }

    private function expireMemberships(Gym $gym): void
    {
        $gym->memberships()
            ->where('status', 'active')
            ->whereDate('end_date', '<', now(config('fitsync.timezone'))->toDateString())
            ->update(['status' => 'expired']);
    }
}
