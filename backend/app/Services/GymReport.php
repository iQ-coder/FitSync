<?php

namespace App\Services;

use App\Models\AvailabilitySlot;
use App\Models\Gym;
use App\Models\GymMembership;
use App\Models\MaintenanceSchedule;
use App\Models\Payment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The gym owner's monthly report: visits, busiest times, money (with the
 * last six months), how full the classes were and which members did not renew.
 * Dates are counted in the platform timezone.
 */
class GymReport
{
    /** Memberships that end within this many days show in "ending soon". */
    public const ENDING_SOON_DAYS = 14;

    /** A new membership that starts within this many days after the old one ended counts as a renewal. */
    public const RENEWAL_GRACE_DAYS = 30;

    private string $tz;

    public function __construct()
    {
        $this->tz = config('fitsync.timezone');
    }

    public function build(Gym $gym, ?string $month): array
    {
        $start = CarbonImmutable::createFromFormat('!Y-m', $month ?? now($this->tz)->format('Y-m'), $this->tz);
        $end = $start->addMonth();
        $today = now($this->tz)->toDateString();

        $attendance = $gym->attendances()
            ->where('check_in_time', '>=', $start->utc())
            ->where('check_in_time', '<', $end->utc())
            ->get(['check_in_time', 'athlete_id']);

        $daily = [];
        for ($d = $start; $d->lt($end); $d = $d->addDay()) {
            $daily[$d->toDateString()] = 0;
        }
        $byHour = array_fill(0, 24, 0);
        $byWeekday = array_fill(1, 7, 0);
        foreach ($attendance as $a) {
            $local = CarbonImmutable::parse($a->check_in_time)->timezone($this->tz);
            $key = $local->toDateString();
            if (isset($daily[$key])) {
                $daily[$key]++;
            }
            $byHour[$local->hour]++;
            $byWeekday[$local->dayOfWeekIso]++;
        }

        $trend = $this->revenueByMonth($gym, $start->subMonths(5), $end);
        $current = end($trend);
        $previous = $trend[count($trend) - 2];

        $previousVisits = $gym->attendances()
            ->where('check_in_time', '>=', $start->subMonth()->utc())
            ->where('check_in_time', '<', $start->utc())
            ->count();

        return [
            'gym_id' => $gym->gym_id,
            'month' => $start->format('Y-m'),
            'currency' => config('fitsync.currency'),
            'attendance_total' => $attendance->count(),
            'unique_members' => $attendance->pluck('athlete_id')->unique()->count(),
            'attendance_daily' => collect($daily)->map(fn ($count, $date) => ['date' => $date, 'count' => $count])->values(),
            // 0 = midnight ... 23; weekdays 1 = Monday ... 7 = Sunday.
            'visits_by_hour' => $byHour,
            'visits_by_weekday' => array_values($byWeekday),
            'revenue_total' => $current['total'],
            'revenue_memberships' => $current['memberships'],
            'revenue_sessions' => $current['sessions'],
            'revenue_trend' => $trend,
            'previous' => [
                'month' => $previous['month'],
                'attendance_total' => $previousVisits,
                'revenue_total' => $previous['total'],
            ],
            'active_members' => $gym->memberships()->validOn()->count(),
            'vip_members' => $gym->memberships()->validOn()->where('tier', 'vip')->count(),
            'new_memberships' => $gym->memberships()
                ->whereNull('upgraded_from')
                ->where('created_at', '>=', $start->utc())
                ->where('created_at', '<', $end->utc())
                ->count(),
            'classes' => $this->classes($gym, $start, $end),
            'renewals' => $this->renewals($gym, $start, $end, $today),
            'ending_soon' => $this->endingSoon($gym, $today),
            'equipment_in_maintenance' => $gym->equipment()->where('status', '!=', 'operational')->count(),
            'upcoming_maintenance' => MaintenanceSchedule::whereIn('equipment_id', $gym->equipment()->select('equipment_id'))
                ->where('status', 'scheduled')
                ->whereDate('scheduled_date', '>=', $today)
                ->count(),
        ];
    }

    /** What the gym kept each month, split into memberships and sessions/classes. */
    private function revenueByMonth(Gym $gym, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $months = [];
        for ($m = $from; $m->lt($to); $m = $m->addMonth()) {
            $months[$m->format('Y-m')] = ['month' => $m->format('Y-m'), 'memberships' => 0.0, 'sessions' => 0.0, 'total' => 0.0];
        }

        Payment::earned()
            ->where('payment_date', '>=', $from->utc())
            ->where('payment_date', '<', $to->utc())
            ->where(fn ($q) => $q
                ->whereIn('membership_id', $gym->memberships()->select('membership_id'))
                ->orWhereIn('booking_id', $gym->bookings()->select('booking_id')))
            ->get(['amount', 'refunded_amount', 'status', 'membership_id', 'booking_id', 'payment_date'])
            ->each(function (Payment $p) use (&$months) {
                $key = CarbonImmutable::parse($p->payment_date)->timezone($this->tz)->format('Y-m');
                if (isset($months[$key])) {
                    $months[$key][$p->membership_id ? 'memberships' : 'sessions'] += $p->keptAmount();
                }
            });

        return array_values(array_map(fn ($m) => [
            'month' => $m['month'],
            'memberships' => round($m['memberships'], 2),
            'sessions' => round($m['sessions'], 2),
            'total' => round($m['memberships'] + $m['sessions'], 2),
        ], $months));
    }

    /** Classes that already took place this month, grouped by name. */
    private function classes(Gym $gym, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $slots = AvailabilitySlot::where('gym_id', $gym->gym_id)
            ->whereNotNull('title')
            ->where('status', '!=', 'cancelled')
            ->where('start_time', '>=', $start->utc())
            ->where('start_time', '<', min($end, CarbonImmutable::now())->utc())
            ->withCount([
                'bookings as booked' => fn ($q) => $q->whereIn('status', ['pending', 'confirmed', 'completed']),
                'bookings as came' => fn ($q) => $q->where('attendance', 'attended'),
                'bookings as missed' => fn ($q) => $q->where('attendance', 'missed'),
            ])
            ->get(['slot_id', 'title', 'class_type', 'capacity', 'start_time']);

        $rows = $slots->groupBy('title')->map(function (Collection $group, string $title) {
            $seats = (int) $group->sum('capacity');
            $booked = (int) $group->sum('booked');
            $came = (int) $group->sum('came');
            $missed = (int) $group->sum('missed');

            return [
                'title' => $title,
                'class_type' => $group->first()->class_type,
                'sessions' => $group->count(),
                'seats' => $seats,
                'booked' => $booked,
                'came' => $came,
                'missed' => $missed,
                'fill_percent' => $seats ? (int) round($booked / $seats * 100) : 0,
                'full_sessions' => $group->filter(fn ($s) => $s->capacity > 0 && $s->booked >= $s->capacity)->count(),
                'show_percent' => $came + $missed ? (int) round($came / ($came + $missed) * 100) : null,
            ];
        })->sortByDesc('fill_percent')->values();

        $seats = $rows->sum('seats');
        $marked = $rows->sum('came') + $rows->sum('missed');

        return [
            'held' => $slots->count(),
            'seats' => $seats,
            'booked' => $rows->sum('booked'),
            'fill_percent' => $seats ? (int) round($rows->sum('booked') / $seats * 100) : null,
            'show_percent' => $marked ? (int) round($rows->sum('came') / $marked * 100) : null,
            'by_class' => $rows,
        ];
    }

    /** Memberships that ended this month (until today), and who has not come back. */
    private function renewals(Gym $gym, CarbonImmutable $start, CarbonImmutable $end, string $today): array
    {
        $ended = $gym->memberships()
            ->with('athlete.user:id,name')
            ->whereIn('status', ['active', 'expired'])
            ->whereDate('end_date', '>=', $start->toDateString())
            ->whereDate('end_date', '<', min($end->toDateString(), $today))
            ->orderBy('end_date')
            ->get();

        $later = $this->laterMemberships($gym, $ended);

        $notRenewed = $ended->reject(fn (GymMembership $m) => $this->renewedBy($m, $later))->values();

        return [
            'ended' => $ended->count(),
            'renewed' => $ended->count() - $notRenewed->count(),
            'renewal_percent' => $ended->count() ? (int) round(($ended->count() - $notRenewed->count()) / $ended->count() * 100) : null,
            'not_renewed' => $notRenewed->map(fn (GymMembership $m) => $this->member($m))->values(),
        ];
    }

    /** Members whose membership ends soon and who have not renewed yet. */
    private function endingSoon(Gym $gym, string $today): array
    {
        $soon = $gym->memberships()
            ->with('athlete.user:id,name')
            ->validOn($today)
            ->whereDate('end_date', '<=', CarbonImmutable::parse($today, $this->tz)->addDays(self::ENDING_SOON_DAYS)->toDateString())
            ->orderBy('end_date')
            ->get();

        $later = $this->laterMemberships($gym, $soon);

        return $soon->reject(fn (GymMembership $m) => $this->renewedBy($m, $later))
            ->map(fn (GymMembership $m) => $this->member($m))
            ->values()
            ->all();
    }

    private function laterMemberships(Gym $gym, Collection $memberships): Collection
    {
        if ($memberships->isEmpty()) {
            return collect();
        }

        return $gym->memberships()
            ->whereIn('athlete_id', $memberships->pluck('athlete_id')->unique())
            ->whereIn('status', ['active', 'expired', 'upgraded', 'pending'])
            ->whereNull('upgraded_from')
            ->get(['membership_id', 'athlete_id', 'start_date', 'status'])
            ->groupBy('athlete_id');
    }

    /** A paid membership (or one reserved and waiting for payment) that starts after this one, soon after it ends. */
    private function renewedBy(GymMembership $m, Collection $later): bool
    {
        $limit = $m->end_date->copy()->addDays(self::RENEWAL_GRACE_DAYS)->toDateString();

        return $later->get($m->athlete_id, collect())->contains(fn (GymMembership $n) => $n->membership_id !== $m->membership_id
            && $n->start_date->toDateString() > $m->start_date->toDateString()
            && $n->start_date->toDateString() <= $limit);
    }

    private function member(GymMembership $m): array
    {
        return [
            'membership_id' => $m->membership_id,
            'user_id' => $m->athlete?->user?->id,
            'name' => $m->athlete?->user?->name,
            'membership_type' => $m->membership_type,
            'tier' => $m->tier,
            'end_date' => $m->end_date->toDateString(),
        ];
    }
}
