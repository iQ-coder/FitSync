<?php

namespace Tests\Feature;

use App\Models\AvailabilitySlot;
use App\Models\Booking;
use App\Models\Gym;
use App\Models\GymAttendance;
use App\Models\GymMembership;
use App\Models\Payment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class GymReportTest extends TestCase
{
    use RefreshDatabase;

    private Gym $gym;

    private string $base;

    protected function setUp(): void
    {
        parent::setUp();
        // Friday 18 December 2026, noon in Damascus.
        $this->travelTo(CarbonImmutable::create(2026, 12, 18, 12, 0, 0, 'Asia/Damascus'));

        $owner = $this->makeUser('gym_owner');
        $this->gym = Gym::create([
            'gym_owner_id' => $owner->gymOwner->gym_owner_id, 'name' => 'Report Gym', 'location' => 'Damascus',
            'capacity' => 50, 'session_price' => 10000, 'monthly_price' => 100000, 'is_active' => true,
        ]);
        $this->base = "/api/owner/gyms/{$this->gym->gym_id}/report";
        Sanctum::actingAs($owner);
    }

    private function local(string $at): CarbonImmutable
    {
        return CarbonImmutable::parse($at, 'Asia/Damascus');
    }

    private function member(string $name): User
    {
        return $this->makeAthleteUser(['name' => $name]);
    }

    private function membership(User $u, string $start, string $end, string $status = 'active', array $extra = []): GymMembership
    {
        return GymMembership::create($extra + [
            'athlete_id' => $u->athlete->athlete_id, 'gym_id' => $this->gym->gym_id, 'membership_type' => 'monthly',
            'tier' => 'standard', 'price' => 100000, 'start_date' => $start, 'end_date' => $end, 'status' => $status,
        ]);
    }

    private function checkIn(User $u, string $at): void
    {
        GymAttendance::create(['gym_id' => $this->gym->gym_id, 'athlete_id' => $u->athlete->athlete_id, 'check_in_time' => $this->local($at)->utc()]);
    }

    public function test_busiest_times_money_by_month_and_last_month(): void
    {
        $a = $this->member('Rami');
        $m = $this->membership($a, '2026-12-01', '2026-12-31');

        // Monday 14 Dec at 18:xx (three visits), Tuesday 15 Dec at 07:10, and two in November.
        foreach (['2026-12-14 18:05', '2026-12-14 18:40', '2026-12-14 18:59', '2026-12-15 07:10', '2026-11-03 09:00', '2026-11-04 09:00'] as $at) {
            $this->checkIn($a, $at);
        }
        // Early on 1 December in Damascus is still 30 November in UTC: it counts for December.
        $this->checkIn($a, '2026-12-01 01:30');

        Payment::create(['athlete_id' => $a->athlete->athlete_id, 'membership_id' => $m->membership_id, 'amount' => 100000, 'method' => 'cash', 'status' => 'paid', 'payment_date' => $this->local('2026-12-01 01:00')->utc()]);
        $oct = $this->membership($a, '2026-10-01', '2026-10-31', 'expired');
        $nov = $this->membership($a, '2026-11-01', '2026-11-30', 'expired');
        Payment::create(['athlete_id' => $a->athlete->athlete_id, 'membership_id' => $oct->membership_id, 'amount' => 50000, 'refunded_amount' => 10000, 'method' => 'card', 'status' => 'partially_refunded', 'payment_date' => $this->local('2026-10-10 10:00')->utc()]);
        Payment::create(['athlete_id' => $a->athlete->athlete_id, 'membership_id' => $nov->membership_id, 'amount' => 99999, 'method' => 'card', 'status' => 'refunded', 'payment_date' => $this->local('2026-11-10 10:00')->utc()]);
        $slot = AvailabilitySlot::create(['gym_id' => $this->gym->gym_id, 'start_time' => $this->local('2026-11-20 08:00')->utc(), 'end_time' => $this->local('2026-11-20 09:00')->utc(),
            'session_mode' => 'in_person', 'capacity' => 10, 'booked_count' => 1, 'price' => 20000, 'status' => 'open']);
        $b = Booking::create(['athlete_id' => $a->athlete->athlete_id, 'slot_id' => $slot->slot_id, 'gym_id' => $this->gym->gym_id, 'session_type' => 'gym', 'session_mode' => 'in_person',
            'scheduled_at' => $slot->start_time, 'ends_at' => $slot->end_time, 'price' => 20000, 'status' => 'completed']);
        Payment::create(['athlete_id' => $a->athlete->athlete_id, 'booking_id' => $b->booking_id, 'amount' => 20000, 'method' => 'cash', 'status' => 'paid', 'payment_date' => $this->local('2026-11-20 08:00')->utc()]);

        $r = $this->getJson($this->base)->assertOk();

        $this->assertSame(5, $r->json('attendance_total'));
        $this->assertSame(3, $r->json('visits_by_hour.18'));
        $this->assertSame(1, $r->json('visits_by_hour.7'));
        $this->assertSame(1, $r->json('visits_by_hour.1'));
        $this->assertSame([3, 2, 0, 0, 0, 0, 0], $r->json('visits_by_weekday'), 'Monday first; 1 Dec 2026 is a Tuesday');
        $this->assertEquals(100000, $r->json('revenue_total'));
        $this->assertSame(['2026-07', '2026-08', '2026-09', '2026-10', '2026-11', '2026-12'], array_column($r->json('revenue_trend'), 'month'));
        $this->assertEquals(['month' => '2026-10', 'memberships' => 40000, 'sessions' => 0, 'total' => 40000], $r->json('revenue_trend.3'));
        $this->assertEquals(['month' => '2026-11', 'memberships' => 0, 'sessions' => 20000, 'total' => 20000], $r->json('revenue_trend.4'));
        $this->assertEquals(['month' => '2026-11', 'attendance_total' => 2, 'revenue_total' => 20000], $r->json('previous'));

        // An earlier month can be opened.
        $nov = $this->getJson($this->base.'?month=2026-11')->assertOk();
        $this->assertSame(2, $nov->json('attendance_total'));
        $this->assertSame('2026-06', $nov->json('revenue_trend.0.month'));
    }

    public function test_how_full_the_classes_were(): void
    {
        $a = $this->member('A');
        $b = $this->member('B');
        $class = fn (string $at, string $status = 'open', ?string $title = 'Yoga') => AvailabilitySlot::create([
            'gym_id' => $this->gym->gym_id, 'title' => $title, 'class_type' => 'yoga', 'start_time' => $this->local($at)->utc(), 'end_time' => $this->local($at)->addHour()->utc(),
            'session_mode' => 'in_person', 'capacity' => 2, 'booked_count' => 0, 'price' => 10000, 'status' => $status,
        ]);
        $book = fn (AvailabilitySlot $s, User $u, string $status = 'completed', ?string $attendance = null) => Booking::create([
            'athlete_id' => $u->athlete->athlete_id, 'slot_id' => $s->slot_id, 'gym_id' => $this->gym->gym_id, 'session_type' => 'gym', 'session_mode' => 'in_person',
            'scheduled_at' => $s->start_time, 'ends_at' => $s->end_time, 'price' => 10000, 'status' => $status, 'attendance' => $attendance,
        ]);

        $full = $class('2026-12-07 07:00');
        $book($full, $a, 'completed', 'attended');
        $book($full, $b, 'completed', 'missed');
        $half = $class('2026-12-14 07:00');
        $book($half, $a, 'confirmed');
        $book($half, $b, 'cancelled');

        $book($class('2026-12-21 07:00'), $a, 'confirmed');          // not held yet
        $book($class('2026-12-10 07:00', 'cancelled'), $a, 'cancelled'); // called off
        $book($class('2026-12-10 08:00', 'open', null), $a);           // a gym slot, not a class
        $book($class('2026-11-30 07:00'), $a);                         // last month

        $c = $this->getJson($this->base)->assertOk()->json('classes');

        $this->assertSame(2, $c['held']);
        $this->assertSame(75, $c['fill_percent']);
        $this->assertSame(50, $c['show_percent']);
        $this->assertSame([[
            'title' => 'Yoga', 'class_type' => 'yoga', 'sessions' => 2, 'seats' => 4, 'booked' => 3, 'came' => 1, 'missed' => 1,
            'fill_percent' => 75, 'full_sessions' => 1, 'show_percent' => 50,
        ]], $c['by_class']);
    }

    public function test_members_who_did_not_renew_and_those_ending_soon(): void
    {
        $renewed = $this->member('Renewed');
        $this->membership($renewed, '2026-11-05', '2026-12-04', 'expired');
        $this->membership($renewed, '2026-12-05', '2027-01-04');

        $gone = $this->member('Gone');
        $this->membership($gone, '2026-11-10', '2026-12-09', 'expired');

        $late = $this->member('Reserved');
        $this->membership($late, '2026-11-01', '2026-11-30', 'expired');  // ended last month
        $this->membership($late, '2026-12-02', '2026-12-02', 'expired');  // a one-day pass, ended this month
        $this->membership($late, '2026-12-20', '2027-01-19', 'pending');  // reserved, paying at the desk

        $vip = $this->member('Upgraded');
        $old = $this->membership($vip, '2026-11-08', '2026-12-07', 'upgraded');
        $this->membership($vip, '2026-11-20', '2026-12-07', 'expired', ['tier' => 'vip', 'upgraded_from' => $old->membership_id, 'price' => 30000]);

        $cancelled = $this->member('Cancelled');
        $this->membership($cancelled, '2026-11-03', '2026-12-02', 'cancelled');

        $soon = $this->member('Soon');
        $this->membership($soon, '2026-11-26', '2026-12-25');
        $ready = $this->member('Ready');
        $this->membership($ready, '2026-11-27', '2026-12-26');
        $this->membership($ready, '2026-12-27', '2027-01-26');
        $this->membership($this->member('Later'), '2026-12-15', '2027-01-14');

        $r = $this->getJson($this->base)->assertOk();

        $this->assertSame(4, $r->json('renewals.ended'));
        $this->assertSame(2, $r->json('renewals.renewed'));
        $this->assertSame(50, $r->json('renewals.renewal_percent'));
        $this->assertSame(['Upgraded', 'Gone'], array_column($r->json('renewals.not_renewed'), 'name'));
        $this->assertSame('vip', $r->json('renewals.not_renewed.0.tier'));
        $this->assertSame($gone->id, $r->json('renewals.not_renewed.1.user_id'));
        $this->assertSame(['Soon'], array_column($r->json('ending_soon'), 'name'));
        $this->assertSame('2026-12-25', $r->json('ending_soon.0.end_date'));

        // Last month: the November membership of "Reserved" came back within 30 days.
        $nov = $this->getJson($this->base.'?month=2026-11')->assertOk();
        $this->assertSame(1, $nov->json('renewals.ended'));
        $this->assertSame(100, $nov->json('renewals.renewal_percent'));
    }

    public function test_an_empty_month_has_no_percentages(): void
    {
        $r = $this->getJson($this->base)->assertOk();

        $this->assertNull($r->json('classes.fill_percent'));
        $this->assertNull($r->json('renewals.renewal_percent'));
        $this->assertSame(array_fill(0, 24, 0), $r->json('visits_by_hour'));
        $this->assertSame([], $r->json('ending_soon'));
    }

    public function test_only_the_owner_sees_the_report(): void
    {
        Sanctum::actingAs($this->makeUser('gym_owner'));
        $this->getJson($this->base)->assertNotFound();

        Sanctum::actingAs($this->makeAthleteUser());
        $this->getJson($this->base)->assertForbidden();
    }
}
