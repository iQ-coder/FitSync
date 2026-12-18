<?php

namespace Database\Seeders;

use App\Http\Controllers\Api\SupplementController;
use App\Models\Athlete;
use App\Models\AvailabilitySlot;
use App\Models\Booking;
use App\Models\Distributor;
use App\Models\Gym;
use App\Models\GymAttendance;
use App\Models\GymMembership;
use App\Models\GymOwner;
use App\Models\Invoice;
use App\Models\Message;
use App\Models\Nutritionist;
use App\Models\NutritionPlan;
use App\Models\Payment;
use App\Models\ProgressMeasurement;
use App\Models\Reminder;
use App\Models\Review;
use App\Models\Supplement;
use App\Models\SupplementPackage;
use App\Models\Trainer;
use App\Models\TrainingPlan;
use App\Models\User;
use App\Models\VerificationDocument;
use App\Models\VerificationRequest;
use App\Services\DemoActivity;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

/**
 * Demo accounts for every role plus realistic sample data, so every screen
 * has something to show. Local/testing only. Password for every account:
 * DemoPassword!123
 */
class DemoSeeder extends Seeder
{
    public const PASSWORD = 'DemoPassword!123';

    public function run(): void
    {
        if (! app()->environment('local', 'testing', 'demo')) {
            throw new \RuntimeException('Demo seeding is restricted to local/testing.');
        }

        $tz = config('fitsync.timezone');
        $today = CarbonImmutable::now($tz)->startOfDay();

        // ------------------------------------------------------- accounts
        $admin = $this->user('admin@fitsync.test', 'FitSync Admin', User::ROLE_ADMIN);

        $athleteUser = $this->user('athlete@example.test', 'Omar Khalil', User::ROLE_ATHLETE, '+963 944 000 001');
        $athlete = Athlete::firstOrCreate(['user_id' => $athleteUser->id]);
        $athlete->fill([
            'date_of_birth' => '2002-04-18',
            'gender' => 'male',
            'fitness_goals' => 'muscle_gain',
            'medical_conditions' => 'Mild asthma (uses an inhaler before cardio).',
            'location' => 'Damascus',
        ])->save();

        $other = $this->user('other@example.test', 'Lina Saleh', User::ROLE_ATHLETE);
        $otherAthlete = Athlete::firstOrCreate(['user_id' => $other->id]);
        $otherAthlete->fill(['gender' => 'female', 'fitness_goals' => 'weight_loss', 'location' => 'Damascus', 'date_of_birth' => '1999-09-02'])->save();

        $third = $this->user('sami@example.test', 'Sami Darwish', User::ROLE_ATHLETE);
        $thirdAthlete = Athlete::firstOrCreate(['user_id' => $third->id]);
        $thirdAthlete->fill(['gender' => 'male', 'fitness_goals' => 'general_fitness', 'location' => 'Damascus', 'date_of_birth' => '1996-01-20'])->save();

        $trainerUser = $this->user('trainer@example.test', 'Khaled Haddad', User::ROLE_TRAINER, '+963 944 000 002');
        $trainer = Trainer::firstOrCreate(['user_id' => $trainerUser->id]);
        $trainer->fill([
            'specialization' => 'Strength & Conditioning',
            'location' => 'Damascus - Mazzeh',
            'session_price' => 50000,
            'experience_years' => 8,
            'bio' => 'Certified strength coach. I build simple, progressive programs for beginners and intermediate lifters.',
        ])->forceFill(['certification_status' => 'approved'])->save();

        $trainer2User = $this->user('rania.trainer@example.test', 'Rania Youssef', User::ROLE_TRAINER);
        $trainer2 = Trainer::firstOrCreate(['user_id' => $trainer2User->id]);
        $trainer2->fill([
            'specialization' => 'Weight Loss & HIIT',
            'location' => 'Aleppo',
            'session_price' => 40000,
            'experience_years' => 5,
            'bio' => 'Fat-loss and conditioning coach. Online sessions available for athletes outside Aleppo.',
        ])->forceFill(['certification_status' => 'approved'])->save();

        $pendingUser = $this->user('new.trainer@example.test', 'Samer Nassar', User::ROLE_TRAINER);
        $pendingTrainer = Trainer::firstOrCreate(['user_id' => $pendingUser->id]);
        $pendingTrainer->fill(['specialization' => 'Calisthenics', 'location' => 'Homs', 'session_price' => 35000, 'experience_years' => 3])->save();

        $nutritionistUser = $this->user('nutritionist@example.test', 'Dr. Maya Abbas', User::ROLE_NUTRITIONIST, '+963 944 000 003');
        $nutritionist = Nutritionist::firstOrCreate(['user_id' => $nutritionistUser->id]);
        $nutritionist->fill([
            'specialty' => 'Sports Nutrition',
            'location' => 'Damascus',
            'session_price' => 60000,
            'experience_years' => 10,
            'bio' => 'Sports dietitian. Meal plans built around local Syrian food and realistic budgets.',
        ])->forceFill(['certification_status' => 'approved'])->save();

        $ownerUser = $this->user('owner@example.test', 'Fadi Darwish', User::ROLE_GYM_OWNER, '+963 944 000 004');
        $owner = GymOwner::firstOrCreate(['user_id' => $ownerUser->id]);

        // Sample data is created once.
        if (Gym::where('name', 'Iron Gate Gym')->exists()) {
            return;
        }

        // ----------------------------------------------------- verification
        foreach ([$trainer, $trainer2] as $t) {
            VerificationRequest::create([
                'trainer_id' => $t->trainer_id,
                'reviewed_by_user_id' => $admin->id,
                'attempt_number' => 1,
                'status' => 'approved',
                'submitted_at' => now()->subDays(30),
                'reviewed_at' => now()->subDays(29),
            ]);
        }
        VerificationRequest::create([
            'nutritionist_id' => $nutritionist->nutritionist_id,
            'reviewed_by_user_id' => $admin->id,
            'attempt_number' => 1,
            'status' => 'approved',
            'submitted_at' => now()->subDays(40),
            'reviewed_at' => now()->subDays(39),
        ]);

        // A pending request so the admin review queue is not empty.
        $pending = VerificationRequest::create([
            'trainer_id' => $pendingTrainer->trainer_id,
            'attempt_number' => 1,
            'status' => 'pending',
            'submitted_at' => now()->subHours(5),
        ]);
        $path = 'verification/'.$pending->request_id.'/demo-certificate.pdf';
        Storage::disk('local')->put($path, $this->tinyPdf('Demo certificate - Samer Nassar - Calisthenics Level 2'));
        VerificationDocument::create([
            'request_id' => $pending->request_id,
            'document_type' => 'certificate',
            'file_url' => $path,
            'file_type' => 'pdf',
            'original_name' => 'calisthenics-certificate.pdf',
            'uploaded_at' => now()->subHours(5),
        ]);
        $pendingTrainer->forceFill(['certification_status' => 'pending'])->save();

        // -------------------------------------------------------------- gyms
        $gym = Gym::create([
            'gym_owner_id' => $owner->gym_owner_id,
            'name' => 'Iron Gate Gym',
            'description' => 'Strength and conditioning gym with free weights, machines and group classes.',
            'location' => 'Damascus - Mazzeh',
            'latitude' => 33.5030,
            'longitude' => 36.2486,
            'capacity' => 80,
            'session_price' => 15000,
            'monthly_price' => 200000,
            'vip_monthly_price' => 350000,
            'opening_hours' => 'Sat-Thu 06:00-23:00',
            'is_active' => true,
        ]);

        $gym2 = Gym::create([
            'gym_owner_id' => $owner->gym_owner_id,
            'name' => 'Pulse Fitness',
            'description' => 'Small neighbourhood gym focused on cardio and women-only hours.',
            'location' => 'Homs',
            'latitude' => 34.7300,
            'longitude' => 36.7100,
            'capacity' => 40,
            'session_price' => 10000,
            'monthly_price' => 150000,
            'opening_hours' => 'Daily 07:00-22:00',
            'is_active' => true,
        ]);

        $gym->trainers()->attach($trainer->trainer_id, ['hire_date' => $today->subMonths(10)->toDateString(), 'employment_type' => 'full_time', 'status' => 'active']);
        $gym2->trainers()->attach($trainer2->trainer_id, ['hire_date' => $today->subMonths(4)->toDateString(), 'employment_type' => 'part_time', 'status' => 'active']);

        foreach ([['Treadmill #1', 'cardio', 'operational'], ['Treadmill #2', 'cardio', 'maintenance'], ['Squat Rack', 'strength', 'operational'],
            ['Leg Press', 'strength', 'operational'], ['Cable Crossover', 'strength', 'operational'], ['Rowing Machine', 'cardio', 'out_of_order']] as [$name, $type, $status]) {
            $eq = $gym->equipment()->create(['name' => $name, 'type' => $type, 'status' => $status]);
            $eq->maintenance()->create(['scheduled_date' => $today->addDays(rand(2, 25))->toDateString(), 'status' => 'scheduled', 'notes' => 'Monthly inspection']);
            $eq->maintenance()->create(['scheduled_date' => $today->subDays(rand(20, 40))->toDateString(), 'status' => 'done', 'notes' => 'Belt and cable check']);
        }
        $gym2->equipment()->create(['name' => 'Spin Bike x10', 'type' => 'cardio', 'status' => 'operational']);

        // -------------------------------------------------------- memberships
        $membership = GymMembership::create([
            'athlete_id' => $athlete->athlete_id,
            'gym_id' => $gym->gym_id,
            'membership_type' => 'monthly',
            'price' => 200000,
            'start_date' => $today->subDays(10)->toDateString(),
            'end_date' => $today->subDays(10)->addMonth()->subDay()->toDateString(),
            'status' => 'active',
        ]);
        $this->paid($athlete, ['membership_id' => $membership->membership_id], 200000, 'card', now()->subDays(10));

        $m2 = GymMembership::create([
            'athlete_id' => $otherAthlete->athlete_id,
            'gym_id' => $gym->gym_id,
            'membership_type' => 'quarterly',
            'tier' => 'vip',
            'price' => 1050000,
            'start_date' => $today->subDays(40)->toDateString(),
            'end_date' => $today->subDays(40)->addMonths(3)->subDay()->toDateString(),
            'status' => 'active',
        ]);
        $this->paid($otherAthlete, ['membership_id' => $m2->membership_id], 1050000, 'cash', now()->subDays(40));

        for ($i = 1; $i <= 12; $i++) {
            GymAttendance::create(['gym_id' => $gym->gym_id, 'athlete_id' => $athlete->athlete_id, 'membership_id' => $membership->membership_id,
                'check_in_time' => $today->subDays($i)->setTime(18, rand(0, 50))->utc()]);
            if ($i % 2) {
                GymAttendance::create(['gym_id' => $gym->gym_id, 'athlete_id' => $otherAthlete->athlete_id, 'membership_id' => $m2->membership_id,
                    'check_in_time' => $today->subDays($i)->setTime(8, rand(0, 50))->utc()]);
            }
        }

        // -------------------------------------------------------------- slots
        for ($d = 1; $d <= 10; $d++) {
            $day = $today->addDays($d);
            $this->slot(['trainer_id' => $trainer->trainer_id], $day->setTime(18, 0), 60, 'in_person', 1);
            $this->slot(['trainer_id' => $trainer->trainer_id], $day->setTime(20, 0), 45, 'online', 1);
            $this->slot(['trainer_id' => $trainer2->trainer_id], $day->setTime(17, 0), 45, 'online', 3);
            $this->slot(['nutritionist_id' => $nutritionist->nutritionist_id], $day->setTime(12, 0), 30, 'online', 1);
            $this->slot(['gym_id' => $gym->gym_id], $day->setTime(8, 0), 60, 'in_person', 15);
            $this->slot(['gym_id' => $gym2->gym_id], $day->setTime(10, 0), 60, 'in_person', 10);
        }

        // Classes for the next two weeks: [days ahead (repeats weekly), hour, minute, minutes, class].
        $pilatesSlots = [];
        foreach ([
            [1, 7, 0, 60, $gym, ['title' => 'Morning Yoga', 'class_type' => 'yoga', 'level' => 'all', 'capacity' => 12, 'price' => 12000, 'room' => 'Studio 1',
                'description' => 'Slow stretches and breathing to start the day.', 'what_to_bring' => 'Mat, water']],
            [1, 19, 0, 45, $gym, ['title' => 'HIIT Express', 'class_type' => 'hiit', 'level' => 'intermediate', 'capacity' => 15, 'price' => 15000, 'member_price' => 8000, 'room' => 'Main hall',
                'description' => 'Short, hard intervals with bodyweight and kettlebells.', 'what_to_bring' => 'Towel, water']],
            [2, 17, 30, 50, $gym, ['title' => 'Small-group Pilates', 'class_type' => 'pilates', 'level' => 'beginner', 'capacity' => 2, 'price' => 25000, 'member_price' => 15000, 'room' => 'Studio 2',
                'description' => 'Core strength with hands-on corrections. Only two places.', 'what_to_bring' => 'Socks with grip']],
            [3, 18, 0, 45, $gym2, ['title' => 'Spinning', 'class_type' => 'spinning', 'level' => 'all', 'capacity' => 10, 'price' => 10000, 'room' => 'Bike room',
                'description' => 'Ride to music. You set your own resistance.', 'what_to_bring' => 'Towel, water']],
            [4, 8, 0, 60, $gym, ['title' => 'Barbell Basics', 'class_type' => 'strength', 'level' => 'beginner', 'capacity' => 8, 'price' => 15000, 'member_price' => 0, 'room' => 'Weights area',
                'description' => 'Learn the squat, bench press and deadlift safely.', 'coach_trainer_id' => $trainer->trainer_id]],
            [5, 19, 0, 60, $gym, ['title' => 'Boxing Fundamentals', 'class_type' => 'boxing', 'level' => 'beginner', 'capacity' => 12, 'price' => 15000, 'room' => 'Main hall',
                'description' => 'Stance, footwork and the basic punches. No sparring.', 'what_to_bring' => 'Hand wraps']],
        ] as [$d, $h, $min, $len, $g, $class]) {
            foreach ([0, 7] as $week) {
                $s = $this->slot(['gym_id' => $g->gym_id] + $class, $today->addDays($d + $week)->setTime($h, $min), $len, 'in_person', $class['capacity']);
                if ($class['class_type'] === 'pilates') {
                    $pilatesSlots[] = $s;
                }
            }
        }
        foreach ([1, 8] as $d) {
            $this->slot(['trainer_id' => $trainer2->trainer_id, 'title' => 'Online Stretch & Mobility', 'class_type' => 'stretching', 'level' => 'all', 'price' => 8000,
                'description' => 'Thirty easy minutes for tight hips and shoulders.', 'what_to_bring' => 'Mat'], $today->addDays($d)->setTime(20, 0), 30, 'online', 20);
        }
        // A full class, so the waiting list can be tried.
        $this->booking($otherAthlete, $pilatesSlots[0], 'confirmed', 'card');
        $this->booking($thirdAthlete, $pilatesSlots[0], 'confirmed', 'card');

        // Upcoming confirmed online session (card) and a pending pay-on-arrival request.
        $online = AvailabilitySlot::where('trainer_id', $trainer->trainer_id)->where('session_mode', 'online')->orderBy('start_time')->skip(1)->first();
        $this->booking($athlete, $online, 'confirmed', 'card');

        $gymSlot = AvailabilitySlot::where('gym_id', $gym->gym_id)->whereNull('title')->orderBy('start_time')->first();
        $this->booking($thirdAthlete, $gymSlot, 'pending', 'cash');

        $consult = AvailabilitySlot::where('nutritionist_id', $nutritionist->nutritionist_id)->orderBy('start_time')->skip(2)->first();
        $this->booking($athlete, $consult, 'confirmed', 'card');

        // Past sessions: one reviewed, one waiting for a review.
        $pastSlot = $this->slot(['trainer_id' => $trainer->trainer_id], $today->subDays(6)->setTime(18, 0), 60, 'in_person', 1, 'open');
        $past = $this->booking($athlete, $pastSlot, 'completed', 'card');
        Review::create(['athlete_id' => $athlete->athlete_id, 'booking_id' => $past->booking_id, 'trainer_id' => $trainer->trainer_id, 'rating' => 5,
            'comment' => 'Great first session, clear technique cues and a realistic plan.']);

        $pastSlot2 = $this->slot(['trainer_id' => $trainer->trainer_id], $today->subDays(2)->setTime(18, 0), 60, 'in_person', 1, 'open');
        $this->booking($athlete, $pastSlot2, 'confirmed', 'card');

        $pastSlot3 = $this->slot(['trainer_id' => $trainer2->trainer_id], $today->subDays(9)->setTime(17, 0), 45, 'online', 3, 'open');
        $past3 = $this->booking($otherAthlete, $pastSlot3, 'completed', 'card');
        Review::create(['athlete_id' => $otherAthlete->athlete_id, 'booking_id' => $past3->booking_id, 'trainer_id' => $trainer2->trainer_id, 'rating' => 4,
            'comment' => 'Hard but fun HIIT session. Connection dropped once but we continued in chat.']);

        // Attendance: last week's class is marked, yesterday's is still open.
        $yoga = ['gym_id' => $gym->gym_id, 'title' => 'Morning Yoga', 'class_type' => 'yoga', 'level' => 'all', 'price' => 12000, 'room' => 'Studio 1'];
        $lastWeek = $this->slot($yoga, $today->subDays(6)->setTime(7, 0), 60, 'in_person', 14);
        $this->booking($otherAthlete, $lastWeek, 'completed', 'card');
        $this->booking($thirdAthlete, $lastWeek, 'completed', 'card', 'missed');
        $yesterday = $this->slot($yoga, $today->subDay()->setTime(7, 0), 60, 'in_person', 14);
        $this->booking($otherAthlete, $yesterday, 'confirmed', 'card');
        $this->booking($thirdAthlete, $yesterday, 'confirmed', 'card');

        $pastGym = $this->slot(['gym_id' => $gym->gym_id], $today->subDays(3)->setTime(8, 0), 60, 'in_person', 15, 'open');
        $pg = $this->booking($otherAthlete, $pastGym, 'completed', 'cash');
        Review::create(['athlete_id' => $otherAthlete->athlete_id, 'booking_id' => $pg->booking_id, 'gym_id' => $gym->gym_id, 'rating' => 4, 'comment' => 'Clean gym, a bit crowded at 8am.']);

        // Six months of made-up members, visits and classes, so the owner's reports have something to show.
        $this->gymHistory($gym, $today, $trainer);

        // ------------------------------------------------------ training plan
        $plan = TrainingPlan::create([
            'athlete_id' => $athlete->athlete_id,
            'trainer_id' => $trainer->trainer_id,
            'title' => DemoActivity::PLAN,
            'description' => 'Full-body foundation: learn the main lifts, add a little weight every week. Warm up 10 minutes before each session.',
            'duration_weeks' => 8,
            'difficulty' => 'beginner',
            'status' => 'active',
            'start_date' => $today->subDays(14)->toDateString(),
            'end_date' => $today->subDays(14)->addWeeks(8)->subDay()->toDateString(),
        ]);

        // ----------------------------------------------- supplements & QR
        $trusted = Distributor::create(['name' => 'Levant Nutrition Co.', 'contact_info' => 'Damascus, +963 11 000 0000', 'approval_status' => 'approved']);
        $unknown = Distributor::create(['name' => 'QuickSupps Online', 'contact_info' => 'Instagram shop', 'approval_status' => 'rejected']);

        $whey = Supplement::create(['distributor_id' => $trusted->distributor_id, 'registered_by_user_id' => $admin->id, 'name' => 'Whey Protein Isolate 2kg',
            'brand' => 'Levant Pro', 'category' => 'protein', 'batch_number' => 'LP-24-117', 'qr_code' => 'FS-SUP-DEMOWHEYAUTHENTI', 'expiry_date' => $today->addMonths(14)->toDateString()]);
        $creatine = Supplement::create(['distributor_id' => $trusted->distributor_id, 'registered_by_user_id' => $admin->id, 'name' => 'Creatine Monohydrate 300g',
            'brand' => 'Levant Pro', 'category' => 'creatine', 'batch_number' => 'LP-24-201', 'qr_code' => SupplementController::newCode(), 'expiry_date' => $today->addMonths(20)->toDateString()]);
        Supplement::create(['distributor_id' => $trusted->distributor_id, 'registered_by_user_id' => $admin->id, 'name' => 'Omega-3 Fish Oil',
            'brand' => 'Levant Pro', 'category' => 'vitamins', 'batch_number' => 'LP-23-044', 'qr_code' => 'FS-SUP-DEMOOMEGAEXPIRED', 'expiry_date' => $today->subMonths(2)->toDateString()]);
        Supplement::create(['distributor_id' => $unknown->distributor_id, 'registered_by_user_id' => $admin->id, 'name' => 'Mass Gainer 5kg',
            'brand' => 'BigMuscle', 'category' => 'gainer', 'batch_number' => null, 'qr_code' => 'FS-SUP-DEMOGAINERUNVERI', 'expiry_date' => $today->addYear()->toDateString()]);

        $athlete->supplementScans()->create(['supplement_id' => $whey->supplement_id, 'scanned_code' => $whey->qr_code, 'scan_date' => now()->subDays(3), 'verification_result' => 'registered']);
        // Package codes: the first is free, the second already belongs to another buyer, the rest are unused.
        $whey->packages()->create(['code' => 'FS-TUB-DEMOWHEYUNUSED00']);
        $whey->packages()->create(['code' => 'FS-TUB-DEMOWHEYCLAIMED0', 'claimed_by_athlete_id' => $otherAthlete->athlete_id, 'claimed_at' => now()->subDays(5)]);
        foreach (range(1, 4) as $i) {
            $whey->packages()->create(['code' => SupplementPackage::newCode()]);
        }
        $athlete->supplementScans()->create(['supplement_id' => null, 'scanned_code' => 'FS-SUP-FAKE000000000000', 'scan_date' => now()->subDays(8), 'verification_result' => 'unknown']);

        // ----------------------------------------------------- nutrition plan
        $athlete->nutritionists()->syncWithoutDetaching([$nutritionist->nutritionist_id => ['start_date' => $today->subDays(20)->toDateString(), 'status' => 'active']]);
        $otherAthlete->nutritionists()->syncWithoutDetaching([$nutritionist->nutritionist_id => ['start_date' => $today->toDateString(), 'status' => 'pending']]);
        $athlete->trainers()->syncWithoutDetaching([$trainer->trainer_id => ['start_date' => $today->subDays(20)->toDateString(), 'status' => 'active']]);
        // A request waiting for the athlete's answer.
        $athlete->trainers()->syncWithoutDetaching([$trainer2->trainer_id => ['start_date' => $today->toDateString(), 'status' => 'pending']]);
        $otherAthlete->trainers()->syncWithoutDetaching([$trainer2->trainer_id => ['start_date' => $today->subDays(12)->toDateString(), 'status' => 'active']]);

        $nPlan = NutritionPlan::where('athlete_id', $athlete->athlete_id)->where('title', 'Demo Nutrition Plan')->first()
            ?? new NutritionPlan(['athlete_id' => $athlete->athlete_id]);
        $nPlan->fill([
            'nutritionist_id' => $nutritionist->nutritionist_id,
            'title' => DemoActivity::NUTRITION_PLAN,
            'description' => 'Small calorie surplus with high protein. Drink 3 litres of water a day.',
            'daily_calories_target' => 2600,
            'macros_target' => ['protein_g' => 160, 'carbs_g' => 320, 'fat_g' => 75],
            'price' => 60000,
            'plan_duration_type' => 'monthly',
            'start_date' => $today->subDays(7)->toDateString(),
            'end_date' => $today->subDays(7)->addMonth()->subDay()->toDateString(),
            'is_active' => true,
        ])->save();

        $nPlan->meals()->delete();
        foreach ([
            ['breakfast', 'Oats with milk, banana and honey', 650, 25, 105, 14, '08:00'],
            ['lunch', 'Chicken breast, rice and salad', 800, 55, 95, 18, '14:00'],
            ['snack', 'Greek yogurt with almonds', 350, 22, 18, 20, '17:00'],
            ['dinner', 'Lentil soup, eggs and bread', 650, 35, 80, 18, '21:00'],
        ] as [$type, $name, $kcal, $p, $c, $f, $time]) {
            $nPlan->meals()->create(['meal_type' => $type, 'name' => $name, 'calories' => $kcal, 'protein_g' => $p, 'carbs_g' => $c, 'fats_g' => $f, 'scheduled_time' => $time]);
        }
        $nPlan->supplements()->sync([
            $whey->supplement_id => ['dosage' => '1 scoop (30 g)', 'frequency' => 'daily', 'timing' => 'after workout'],
            $creatine->supplement_id => ['dosage' => '5 g', 'frequency' => 'daily', 'timing' => 'with breakfast'],
        ]);

        // -------------------------------------------------------- reminders
        Reminder::create(['user_id' => $athleteUser->id, 'title' => 'Workout at Iron Gate Gym', 'reminder_type' => 'workout', 'remind_time' => '17:30',
            'recurrence' => 'daily', 'training_plan_id' => $plan->training_plan_id, 'is_active' => true]);
        Reminder::create(['user_id' => $athleteUser->id, 'title' => 'Take 5 g of Creatine', 'reminder_type' => 'supplement', 'remind_time' => '08:15',
            'recurrence' => 'daily', 'supplement_id' => $creatine->supplement_id, 'nutrition_plan_id' => $nPlan->nutrition_plan_id, 'is_active' => true]);

        // --------------------------------------------------------- progress
        // Workouts, routines, meals and weights (same data as "php artisan demo:reset").
        app(DemoActivity::class)->rebuild();
        foreach ([8, 4, 0] as $i => $w) {
            ProgressMeasurement::updateOrCreate(['athlete_id' => $athlete->athlete_id, 'date' => $today->subWeeks($w)->toDateString()],
                ['chest' => 96 + $i, 'waist' => 80 + $i * 0.3, 'hips' => 94 + $i * 0.5, 'arm' => 32 + $i * 0.6, 'thigh' => 54 + $i * 0.7]);
        }

        // --------------------------------------------------------- messages
        $conv = [
            [$athleteUser, $trainerUser, 'Hi coach, should I do cardio on rest days?', 26],
            [$trainerUser, $athleteUser, 'Yes, 20 minutes of easy cardio is fine. Keep it light so you recover for Friday.', 25],
            [$athleteUser, $nutritionistUser, 'Can I replace the rice with bulgur at lunch?', 5],
            [$nutritionistUser, $athleteUser, 'Of course - use the same cooked weight. Bulgur has a bit more fibre, which is great.', 4],
        ];
        foreach ($conv as [$from, $to, $text, $hoursAgo]) {
            Message::create(['sender_id' => $from->id, 'receiver_id' => $to->id, 'content' => $text, 'sent_at' => now()->subHours($hoursAgo), 'is_read' => $hoursAgo > 4]);
        }

        \App\Services\Notifier::send($athleteUser, 'Welcome to FitSync', 'Your trainer published a new plan. Open Workouts to see today\'s exercises.', 'plan', '/workouts');
    }

    // ------------------------------------------------------------- helpers

    private function user(string $email, string $name, string $role, ?string $phone = null): User
    {
        $user = User::firstOrCreate(['email' => $email], ['name' => $name, 'password' => Hash::make(self::PASSWORD)]);

        $user->forceFill([
            'name' => $name,
            'phone' => $phone,
            'role' => $role,
            'is_active' => true,
            'email_verified_at' => $user->email_verified_at ?? now(),
            'password_changed_at' => now(),
        ])->save();

        return $user;
    }

    /**
     * Sample history for one gym: 24 members who join over the last six months,
     * most of them renewing every month and some stopping; their visits on open
     * days (the gym is closed on Fridays); and the weekly classes of the last
     * eight weeks with who came. Everything is made up and fixed, not random.
     */
    private function gymHistory(Gym $gym, CarbonImmutable $today, Trainer $coach): void
    {
        $names = ['Ahmad Nasser', 'Hala Mansour', 'Yazan Haddad', 'Rasha Khoury', 'Tarek Saba', 'Nour Hamdan', 'Bassel Kanaan', 'Dana Atassi',
            'Majd Shami', 'Reem Halabi', 'Fares Zein', 'Lama Jaber', 'Wael Qassab', 'Sara Mardini', 'Mazen Halwani', 'Mais Tello',
            'Hadi Sabbagh', 'Ruba Azem', 'Karim Laham', 'Joud Barakat', 'Anas Rifai', 'Yara Daher', 'Ghaith Nahhas', 'Tala Sukkar'];
        $password = Hash::make(self::PASSWORD);
        $hours = [7, 18, 19, 17, 8, 20, 18, 6, 21, 19, 12, 18];
        $visitsEvery = [2, 3, 3, 4, 2, 5];
        $members = [];
        $rows = [];

        foreach ($names as $i => $name) {
            $user = new User(['name' => $name, 'email' => sprintf('member%02d@example.test', $i + 1), 'password' => $password, 'locale' => 'en']);
            $user->forceFill(['role' => User::ROLE_ATHLETE, 'is_active' => true, 'email_verified_at' => now(), 'password_changed_at' => now()])->save();
            $member = Athlete::create(['user_id' => $user->id, 'gender' => $i % 2 ? 'female' : 'male', 'location' => 'Damascus']);
            $members[] = $member;

            $type = $i % 6 === 5 ? 'quarterly' : 'monthly';
            $tier = $i % 5 === 2 ? 'vip' : 'standard';
            $keeps = match (true) {
                $i % 5 === 0 => 2,      // leaves after two memberships
                $i % 7 === 3 => 3,
                $i % 11 === 6 => 1,
                default => 99,          // keeps renewing
            };
            $start = $today->subDays(175 - $i * 6);

            for ($n = 0; $n < $keeps && $start->lte($today); $n++) {
                $end = $start->addMonthsNoOverflow((int) config('fitsync.membership_months')[$type])->subDay();
                $price = $gym->membershipPrice($type, $tier);
                $m = GymMembership::create([
                    'athlete_id' => $member->athlete_id, 'gym_id' => $gym->gym_id, 'membership_type' => $type, 'tier' => $tier, 'price' => $price,
                    'start_date' => $start->toDateString(), 'end_date' => $end->toDateString(), 'status' => $end->lt($today) ? 'expired' : 'active',
                ]);
                $m->forceFill(['created_at' => $start->setTime(9, 0)->utc()])->save();
                $paidAt = $start->setTime(9 + $i % 8, 15);
                $this->paid($member, ['membership_id' => $m->membership_id], $price, $i % 3 ? 'card' : 'cash', $paidAt->gt(now()) ? now() : $paidAt->utc());

                for ($d = $start; $d->lte($end) && $d->lt($today); $d = $d->addDay()) {
                    $k = (int) $today->subDays(200)->diffInDays($d); // days since a fixed start, always positive
                    if ($d->dayOfWeekIso === 5 || ($k + $i * 3) % $visitsEvery[$i % 6] !== 0) {
                        continue;
                    }
                    $hour = min(22, $hours[$i % 12] + ($k % 5 === 0 ? 1 : 0));
                    $at = $d->setTime($hour, ($k * 13 + $i * 7) % 60)->utc();
                    $rows[] = ['gym_id' => $gym->gym_id, 'athlete_id' => $member->athlete_id, 'membership_id' => $m->membership_id,
                        'check_in_time' => $at, 'created_at' => $at, 'updated_at' => $at];
                }

                // Some come back a few days late.
                $start = $end->addDays($i % 4 === 1 ? 5 : 1);
            }
        }

        foreach (array_chunk($rows, 200) as $chunk) {
            GymAttendance::insert($chunk);
        }

        // [days from today in the weekly schedule, hour, minute, minutes, class, usual number of bookings, how much it varies]
        $classes = [
            [1, 7, 0, 60, ['title' => 'Morning Yoga', 'class_type' => 'yoga', 'level' => 'all', 'capacity' => 12, 'price' => 12000, 'room' => 'Studio 1'], 6, 5],
            [1, 19, 0, 45, ['title' => 'HIIT Express', 'class_type' => 'hiit', 'level' => 'intermediate', 'capacity' => 15, 'price' => 15000, 'member_price' => 8000, 'room' => 'Main hall'], 12, 4],
            [2, 17, 30, 50, ['title' => 'Small-group Pilates', 'class_type' => 'pilates', 'level' => 'beginner', 'capacity' => 2, 'price' => 25000, 'member_price' => 15000, 'room' => 'Studio 2'], 1, 2],
            [4, 8, 0, 60, ['title' => 'Barbell Basics', 'class_type' => 'strength', 'level' => 'beginner', 'capacity' => 8, 'price' => 15000, 'member_price' => 0, 'room' => 'Weights area', 'coach_trainer_id' => $coach->trainer_id], 5, 4],
            [5, 19, 0, 60, ['title' => 'Boxing Fundamentals', 'class_type' => 'boxing', 'level' => 'beginner', 'capacity' => 12, 'price' => 15000, 'room' => 'Main hall'], 4, 5],
        ];

        foreach (range(1, 8) as $week) {
            foreach ($classes as $c => [$d, $h, $min, $len, $class, $usual, $varies]) {
                $day = $today->addDays($d - 7 * $week);
                // Leave the last two days for marking attendance by hand, and skip the yoga class the demo already has.
                if ($day->gt($today->subDays(2)) || ($class['class_type'] === 'yoga' && $day->eq($today->subDays(6)))) {
                    continue;
                }
                $slot = $this->slot(['gym_id' => $gym->gym_id] + $class, $day->setTime($h, $min), $len, 'in_person', $class['capacity']);
                $count = min($class['capacity'], $usual + ($week * 3 + $c) % $varies);
                for ($j = 0; $j < $count; $j++) {
                    $member = $members[($week * 5 + $c * 7 + $j * 5) % count($members)];
                    $this->booking($member, $slot, 'completed', $j % 3 ? 'card' : 'cash', ($week + $j + $c) % 9 === 0 ? 'missed' : 'attended');
                }
            }
        }
    }

    private function slot(array $owner, CarbonImmutable $start, int $minutes, string $mode, int $capacity, string $status = 'open'): AvailabilitySlot
    {
        return AvailabilitySlot::create($owner + [
            'start_time' => $start->utc(),
            'end_time' => $start->addMinutes($minutes)->utc(),
            'session_mode' => $mode,
            'capacity' => $capacity,
            'booked_count' => 0,
            'status' => $status,
        ]);
    }

    private function booking(Athlete $athlete, AvailabilitySlot $slot, string $status, string $method, ?string $attendance = null): Booking
    {
        ['price' => $price, 'type' => $priceType] = $slot->priceFor($athlete->load('memberships'));

        $booking = Booking::create([
            'athlete_id' => $athlete->athlete_id,
            'slot_id' => $slot->slot_id,
            'trainer_id' => $slot->trainer_id,
            'nutritionist_id' => $slot->nutritionist_id,
            'gym_id' => $slot->gym_id,
            'session_type' => $slot->sessionType(),
            'session_mode' => $slot->session_mode,
            'scheduled_at' => $slot->start_time,
            'ends_at' => $slot->end_time,
            'price' => $price,
            'price_type' => $priceType,
            'status' => $status,
            'attendance' => $attendance ?? ($status === 'completed' ? 'attended' : null),
        ]);

        $slot->increment('booked_count');

        $isPaid = $method === 'card' || $status === 'completed';
        $payment = Payment::create([
            'athlete_id' => $athlete->athlete_id,
            'booking_id' => $booking->booking_id,
            'amount' => $price,
            'method' => $method,
            'status' => $isPaid ? 'paid' : 'pending',
            'transaction_id' => $method === 'card' ? 'txn_demo_'.$booking->booking_id.'_'.bin2hex(random_bytes(6)) : null,
            'card_last4' => $method === 'card' ? '4242' : null,
            'card_brand' => $method === 'card' ? 'visa' : null,
            'payment_date' => $isPaid ? $slot->start_time->copy()->subDay() : null,
        ]);

        if ($isPaid && $price > 0) {
            $this->invoice($payment);
        }

        return $booking;
    }

    private function paid(Athlete $athlete, array $target, float $amount, string $method, $date): Payment
    {
        $payment = Payment::create($target + [
            'athlete_id' => $athlete->athlete_id,
            'amount' => $amount,
            'method' => $method,
            'status' => 'paid',
            'transaction_id' => $method === 'card' ? 'txn_demo_m_'.bin2hex(random_bytes(8)) : null,
            'card_last4' => $method === 'card' ? '4242' : null,
            'card_brand' => $method === 'card' ? 'visa' : null,
            'payment_date' => $date,
        ]);

        $this->invoice($payment);

        return $payment;
    }

    private function invoice(Payment $payment): void
    {
        Invoice::create([
            'payment_id' => $payment->payment_id,
            'invoice_number' => 'INV-'.$payment->payment_date->format('Ym').'-'.str_pad((string) $payment->payment_id, 6, '0', STR_PAD_LEFT),
            'amount' => $payment->amount,
            'issued_at' => $payment->payment_date,
        ]);
    }

    /** A minimal valid one-page PDF, so the admin can open the demo document. */
    private function tinyPdf(string $text): string
    {
        $text = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
        $stream = "BT /F1 18 Tf 60 750 Td ({$text}) Tj ET";
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            '<< /Length '.strlen($stream)." >>\nstream\n{$stream}\nendstream",
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $i => $obj) {
            $offsets[] = strlen($pdf);
            $pdf .= ($i + 1)." 0 obj\n{$obj}\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";
        foreach ($offsets as $o) {
            $pdf .= str_pad((string) $o, 10, '0', STR_PAD_LEFT)." 00000 n \n";
        }

        return $pdf."trailer\n<< /Size ".(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF";
    }
}
