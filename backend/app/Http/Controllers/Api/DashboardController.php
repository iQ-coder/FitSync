<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Gym;
use App\Models\GymAttendance;
use App\Models\GymMembership;
use App\Models\Message;
use App\Models\Payment;
use App\Models\TrainingLog;
use App\Models\TrainingPlan;
use App\Models\User;
use App\Services\AttendanceBook;
use App\Services\TrainingStats;
use App\Services\WeeklyStreak;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Home screen summary for each role. */
class DashboardController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();

        $data = match ($user->role) {
            User::ROLE_ATHLETE => $this->athlete($user),
            User::ROLE_TRAINER, User::ROLE_NUTRITIONIST => $this->provider($user),
            User::ROLE_GYM_OWNER => $this->gymOwner($user),
            User::ROLE_ADMIN => app(AdminController::class)->overview()->getData(true),
            default => [],
        };

        return response()->json([
            'role' => $user->role,
            'unread_messages' => Message::where('receiver_id', $user->id)->where('is_read', false)->count(),
            'unread_notifications' => $user->appNotifications()->where('is_read', false)->count(),
        ] + $data);
    }

    private function upcoming($query): array
    {
        return $query->active()
            ->where('ends_at', '>=', now())
            ->with(['payment.invoice', 'athlete.user', 'trainer.user', 'nutritionist.user', 'gym.owner.user', 'review'])
            ->orderBy('scheduled_at')
            ->limit(5)
            ->get()
            ->map(fn (Booking $b) => $b->toApiArray())
            ->values()
            ->all();
    }

    private function athlete(User $user): array
    {
        $athlete = $user->athlete;
        $tz = config('fitsync.timezone');
        $today = CarbonImmutable::now($tz);

        $plan = $athlete->trainingPlans()->where('status', 'active')->with('exercises')->latest('start_date')->first();
        $todayExercises = $plan && TrainingStats::inPlan($plan, $today->toDateString())
            ? $plan->exercises->where('day_of_week', $today->dayOfWeekIso)
            : collect();

        $doneToday = TrainingLog::whereIn('plan_exercise_id', $todayExercises->pluck('plan_exercise_id'))
            ->whereDate('completed_date', $today->toDateString())
            ->where('is_completed', true)
            ->count();

        $dayStart = $today->startOfDay();
        $calories = (float) $athlete->mealLogs()
            ->where('consumed_at', '>=', $dayStart->utc())
            ->where('consumed_at', '<', $dayStart->addDay()->utc())
            ->sum('calories');

        $nutritionPlan = $athlete->nutritionPlans()
            ->where('is_active', true)
            ->whereDate('start_date', '<=', $today->toDateString())
            ->whereDate('end_date', '>=', $today->toDateString())
            ->first();

        $weights = $athlete->progressWeights()->orderByDesc('date')->limit(2)->get(['date', 'weight']);

        return [
            'upcoming_bookings' => $this->upcoming(Booking::where('athlete_id', $athlete->athlete_id)),
            'training' => [
                'plan' => $plan ? ['training_plan_id' => $plan->training_plan_id, 'title' => $plan->title] : null,
                'exercises_today' => $todayExercises->count(),
                'completed_today' => $doneToday,
                'adherence_7d' => $plan ? TrainingStats::adherence($plan, 7) : null,
                'weekly' => WeeklyStreak::summary($athlete),
            ],
            'nutrition' => [
                'calories_today' => round($calories),
                'target_calories' => $nutritionPlan ? (float) $nutritionPlan->daily_calories_target : null,
                'plan_title' => $nutritionPlan?->title,
            ],
            'progress' => [
                'latest_weight' => $weights->first() ? (float) $weights->first()->weight : null,
                'previous_weight' => $weights->get(1) ? (float) $weights->get(1)->weight : null,
                'goal_weight' => $athlete->progressGoal?->goal_weight !== null ? (float) $athlete->progressGoal->goal_weight : null,
            ],
            'memberships_active' => $athlete->memberships()->validOn()->count(),
            'profile_complete' => $athlete->fitness_goals !== null && $athlete->date_of_birth !== null,
        ];
    }

    private function provider(User $user): array
    {
        $profile = $user->certifiableProfile();
        $isTrainer = $user->hasRole(User::ROLE_TRAINER);
        $monthStart = now()->startOfMonth();

        return [
            'certification_status' => $profile->certification_status,
            'clients_count' => $profile->athletes()->wherePivot('status', 'active')->count(),
            'upcoming_bookings' => $this->upcoming(Booking::forProvider($user)),
            'pending_requests' => Booking::forProvider($user)->where('status', 'pending')->count(),
            'attendance_to_mark' => AttendanceBook::open($user)->whereNull('attendance')->count(),
            'sessions_this_month' => Booking::forProvider($user)
                ->whereIn('status', ['confirmed', 'completed'])
                ->where('scheduled_at', '>=', $monthStart)
                ->count(),
            'earnings_this_month' => Payment::earnedSum(Payment::query()
                ->where('payment_date', '>=', $monthStart)
                ->whereIn('booking_id', Booking::forProvider($user)->select('booking_id'))),
            'rating' => $profile->averageRating(),
            'reviews_count' => $profile->reviews()->count(),
            'active_plans' => $isTrainer
                ? TrainingPlan::where('trainer_id', $profile->trainer_id)->where('status', 'active')->count()
                : $profile->nutritionPlans()->where('is_active', true)->whereDate('end_date', '>=', now()->toDateString())->count(),
        ];
    }

    private function gymOwner(User $user): array
    {
        $gymIds = Gym::where('gym_owner_id', $user->gymOwner?->gym_owner_id ?? 0)->pluck('gym_id');
        $tz = config('fitsync.timezone');
        $dayStart = CarbonImmutable::now($tz)->startOfDay();
        $monthStart = CarbonImmutable::now($tz)->startOfMonth();

        return [
            'gyms_count' => $gymIds->count(),
            'active_members' => GymMembership::whereIn('gym_id', $gymIds)->validOn()->count(),
            'check_ins_today' => GymAttendance::whereIn('gym_id', $gymIds)->where('check_in_time', '>=', $dayStart->utc())->count(),
            'pending_requests' => Booking::forProvider($user)->where('status', 'pending')->count(),
            'attendance_to_mark' => AttendanceBook::open($user)->whereNull('attendance')->count(),
            'pending_membership_payments' => GymMembership::whereIn('gym_id', $gymIds)->where('status', 'pending')->count(),
            'revenue_this_month' => Payment::earnedSum(Payment::query()
                ->where('payment_date', '>=', $monthStart->utc())
                ->where(fn ($q) => $q
                    ->whereIn('membership_id', GymMembership::whereIn('gym_id', $gymIds)->select('membership_id'))
                    ->orWhereIn('booking_id', Booking::whereIn('gym_id', $gymIds)->select('booking_id')))),
            'equipment_attention' => \App\Models\Equipment::whereIn('gym_id', $gymIds)->where('status', '!=', 'operational')->count(),
            'upcoming_bookings' => $this->upcoming(Booking::forProvider($user)),
        ];
    }
}
