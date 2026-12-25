<?php

use App\Http\Controllers\Api\AdminController;
use App\Http\Controllers\Api\AthleteNutritionController;
use App\Http\Controllers\Api\AthleteTrainingController;
use App\Http\Controllers\Api\AttendanceController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BookingController;
use App\Http\Controllers\Api\ClassController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\DirectoryController;
use App\Http\Controllers\Api\ExerciseController;
use App\Http\Controllers\Api\FoodController;
use App\Http\Controllers\Api\GymOwnerController;
use App\Http\Controllers\Api\MealLogController;
use App\Http\Controllers\Api\MembershipController;
use App\Http\Controllers\Api\MessageController;
use App\Http\Controllers\Api\MyNutritionistsController;
use App\Http\Controllers\Api\MyTrainersController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\NutritionistController;
use App\Http\Controllers\Api\PasswordResetController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\ProgressController;
use App\Http\Controllers\Api\PushController;
use App\Http\Controllers\Api\ReminderController;
use App\Http\Controllers\Api\ReviewController;
use App\Http\Controllers\Api\SlotController;
use App\Http\Controllers\Api\SupplementController;
use App\Http\Controllers\Api\TrainerController;
use App\Http\Controllers\Api\VerificationController;
use App\Http\Controllers\Api\WaitingListController;
use App\Http\Controllers\Api\WaterController;
use App\Http\Controllers\Api\WeeklySummaryController;
use App\Http\Controllers\Api\WorkoutCommentController;
use App\Http\Controllers\Api\WorkoutController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public
|--------------------------------------------------------------------------
*/

Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:10,1');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
Route::post('/otp/verify', [AuthController::class, 'verifyOtp'])->middleware('throttle:otp-verify');
Route::post('/otp/resend', [AuthController::class, 'resendOtp'])->middleware('throttle:otp-resend');
Route::post('/password/forgot', [PasswordResetController::class, 'forgot'])->middleware('throttle:password-forgot');
Route::post('/password/reset', [PasswordResetController::class, 'reset'])->middleware('throttle:password-reset');

// Directory (FR 3): anyone can browse verified providers and gyms.
Route::get('/trainers', [DirectoryController::class, 'trainers']);
Route::get('/trainers/{id}', [DirectoryController::class, 'trainer'])->whereNumber('id');
Route::get('/nutritionists', [DirectoryController::class, 'nutritionists']);
Route::get('/nutritionists/{id}', [DirectoryController::class, 'nutritionist'])->whereNumber('id');
Route::get('/gyms', [DirectoryController::class, 'gyms']);
Route::get('/gyms/nearby', [DirectoryController::class, 'nearbyGyms'])->middleware('throttle:30,1');
Route::get('/bookings/{id}/calendar', [BookingController::class, 'calendar'])->whereNumber('id')->middleware('signed:relative')->name('bookings.calendar');
Route::get('/gyms/{id}', [DirectoryController::class, 'gym'])->whereNumber('id');

/*
|--------------------------------------------------------------------------
| Authenticated (every role)
|--------------------------------------------------------------------------
*/

Route::middleware(['auth:sanctum', 'active'])->group(function () {

    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);
    Route::put('/me/profile', [ProfileController::class, 'update']);
    Route::post('/me/photo', [ProfileController::class, 'storePhoto'])->middleware('throttle:20,1');
    Route::delete('/me/photo', [ProfileController::class, 'destroyPhoto']);
    Route::put('/me/password', [ProfileController::class, 'changePassword']);
    Route::get('/me/deletion-request', [ProfileController::class, 'deletionRequest']);
    Route::post('/me/deletion-request', [ProfileController::class, 'requestDeletion']);

    Route::get('/dashboard', [DashboardController::class, 'show']);

    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead']);
    Route::post('/notifications/{id}/read', [NotificationController::class, 'markRead'])->whereNumber('id');
    Route::delete('/notifications/{id}', [NotificationController::class, 'destroy'])->whereNumber('id');

    // Notifications while the app is closed.
    Route::get('/push/key', [PushController::class, 'key']);
    Route::put('/push/subscription', [PushController::class, 'subscribe'])->middleware('throttle:30,1');
    Route::delete('/push/subscription', [PushController::class, 'unsubscribe']);
    Route::post('/push/test', [PushController::class, 'test'])->middleware('throttle:5,1');

    Route::get('/conversations', [MessageController::class, 'conversations']);
    Route::get('/contacts', [MessageController::class, 'contacts']);
    Route::get('/messages/{userId}', [MessageController::class, 'thread'])->whereNumber('userId');
    Route::post('/messages', [MessageController::class, 'send'])->middleware('throttle:60,1');

    Route::get('/reminders', [ReminderController::class, 'index']);
    Route::post('/reminders', [ReminderController::class, 'store']);
    Route::put('/reminders/{id}', [ReminderController::class, 'update'])->whereNumber('id');
    Route::delete('/reminders/{id}', [ReminderController::class, 'destroy'])->whereNumber('id');

    // Bookings: athletes and providers see their own; both may cancel and join.
    Route::get('/classes', [ClassController::class, 'index']);
    Route::get('/bookings', [BookingController::class, 'index']);
    Route::get('/bookings/{id}', [BookingController::class, 'show'])->whereNumber('id');
    Route::post('/bookings/{id}/cancel', [BookingController::class, 'cancel'])->whereNumber('id');
    Route::post('/bookings/{id}/join', [BookingController::class, 'join'])->whereNumber('id');
    Route::post('/bookings/{id}/fallback-chat', [BookingController::class, 'fallbackToChat'])->whereNumber('id');

    Route::get('/verification-documents/{id}', [VerificationController::class, 'download'])->whereNumber('id');

    /*
    |----------------------------------------------------------------------
    | Athlete
    |----------------------------------------------------------------------
    */
    Route::middleware('role:athlete')->group(function () {
        Route::post('/bookings', [BookingController::class, 'store'])->middleware('throttle:20,1');
        Route::get('/waiting-list', [WaitingListController::class, 'index']);
        Route::post('/slots/{id}/waiting-list', [WaitingListController::class, 'store'])->whereNumber('id')->middleware('throttle:20,1');
        Route::delete('/slots/{id}/waiting-list', [WaitingListController::class, 'destroy'])->whereNumber('id');
        Route::post('/reviews', [ReviewController::class, 'store']);

        Route::get('/payments', [PaymentController::class, 'index']);
        Route::get('/payments/{id}/invoice', [PaymentController::class, 'invoice'])->whereNumber('id');

        Route::get('/memberships', [MembershipController::class, 'index']);
        Route::post('/memberships', [MembershipController::class, 'store'])->middleware('throttle:20,1');
        Route::post('/memberships/{id}/upgrade', [MembershipController::class, 'upgrade'])->whereNumber('id')->middleware('throttle:20,1');
        Route::get('/check-in-code', [MembershipController::class, 'checkInCode']);
        Route::get('/attendance', [MembershipController::class, 'attendance']);

        // Who may see the athlete's data
        Route::get('/my-trainers', [MyTrainersController::class, 'index']);
        Route::post('/my-trainers/{id}/accept', [MyTrainersController::class, 'accept'])->whereNumber('id');
        Route::delete('/my-trainers/{id}', [MyTrainersController::class, 'destroy'])->whereNumber('id');
        Route::get('/my-nutritionists', [MyNutritionistsController::class, 'index']);
        Route::post('/my-nutritionists/{id}/accept', [MyNutritionistsController::class, 'accept'])->whereNumber('id');
        Route::delete('/my-nutritionists/{id}', [MyNutritionistsController::class, 'destroy'])->whereNumber('id');

        Route::get('/training-plans', [AthleteTrainingController::class, 'plans']);
        Route::get('/training-plans/{id}/day', [AthleteTrainingController::class, 'day'])->whereNumber('id');
        Route::post('/training-logs', [AthleteTrainingController::class, 'log']);
        Route::get('/workout-sessions', [AthleteTrainingController::class, 'sessions']);
        Route::post('/workout-sessions', [AthleteTrainingController::class, 'storeSession']);

        // Set-by-set workout logger
        Route::get('/workouts', [WorkoutController::class, 'index']);
        Route::post('/workouts', [WorkoutController::class, 'store']);
        Route::get('/workouts/stats', [WorkoutController::class, 'stats']);
        Route::put('/workouts/weekly-goal', [WorkoutController::class, 'saveWeeklyGoal']);
        Route::get('/workouts/previous', [WorkoutController::class, 'previous']);
        Route::get('/workouts/{id}', [WorkoutController::class, 'show'])->whereNumber('id');
        Route::patch('/workouts/{id}', [WorkoutController::class, 'update'])->whereNumber('id');
        Route::delete('/workouts/{id}', [WorkoutController::class, 'destroy'])->whereNumber('id');
        Route::post('/workouts/{id}/comments', [WorkoutCommentController::class, 'storeByAthlete'])->whereNumber('id')->middleware('throttle:30,1');
        Route::get('/exercises/{id}/history', [WorkoutController::class, 'exerciseHistory'])->whereNumber('id');
        Route::get('/routines', [WorkoutController::class, 'routines']);
        Route::post('/routines', [WorkoutController::class, 'storeRoutine']);
        Route::get('/routines/{id}', [WorkoutController::class, 'showRoutine'])->whereNumber('id');
        Route::put('/routines/{id}', [WorkoutController::class, 'updateRoutine'])->whereNumber('id');
        Route::delete('/routines/{id}', [WorkoutController::class, 'destroyRoutine'])->whereNumber('id');

        Route::get('/nutrition-plans', [AthleteNutritionController::class, 'plans']);

        Route::post('/supplements/verify', [SupplementController::class, 'verify'])->middleware('throttle:30,1');
        Route::post('/supplements/packages/{code}/claim', [SupplementController::class, 'claim'])->middleware('throttle:30,1');
        Route::delete('/supplements/packages/{code}/claim', [SupplementController::class, 'unclaim'])->middleware('throttle:30,1');
        Route::get('/supplements/scans', [SupplementController::class, 'history']);
        Route::patch('/supplements/scans/{id}', [SupplementController::class, 'saveChecks'])->whereNumber('id');

        Route::get('/water', [WaterController::class, 'show']);
        Route::post('/water', [WaterController::class, 'add']);
        Route::delete('/water', [WaterController::class, 'reset']);
        Route::post('/water/import', [WaterController::class, 'import']);
        Route::get('/weekly-summary', WeeklySummaryController::class);

        // Meal tracking
        Route::get('/meal-logs/summary', [MealLogController::class, 'summary']);
        Route::get('/meal-logs', [MealLogController::class, 'index']);
        Route::post('/meal-logs', [MealLogController::class, 'store']);
        Route::patch('/meal-logs/{id}', [MealLogController::class, 'update'])->whereNumber('id');
        Route::delete('/meal-logs/{id}', [MealLogController::class, 'destroy'])->whereNumber('id');
        Route::post('/foods/barcode', [FoodController::class, 'barcode'])->middleware('throttle:30,1');
        Route::post('/foods/custom', [FoodController::class, 'storeCustom'])->middleware('throttle:30,1');
        Route::get('/planned-meals', [MealLogController::class, 'plannedMeals']);

        // Progress
        Route::get('/progress', [ProgressController::class, 'index']);
        Route::get('/progress/weights', [ProgressController::class, 'weights']);
        Route::post('/progress/weights', [ProgressController::class, 'storeWeight']);
        Route::delete('/progress/weights/{date}', [ProgressController::class, 'destroyWeight'])
            ->where('date', '\d{4}-\d{2}-\d{2}');
        Route::get('/progress/goal', [ProgressController::class, 'showGoal']);
        Route::put('/progress/goal', [ProgressController::class, 'saveGoal']);
        Route::get('/progress/measurements', [ProgressController::class, 'measurements']);
        Route::post('/progress/measurements', [ProgressController::class, 'storeMeasurement']);
        Route::get('/progress/photos', [ProgressController::class, 'photos']);
        Route::post('/progress/photos', [ProgressController::class, 'storePhoto']);
        Route::delete('/progress/photos/{id}', [ProgressController::class, 'destroyPhoto'])->whereNumber('id');
    });

    // Food catalog: athletes log meals, nutritionists build plans.
    Route::middleware('role:athlete,nutritionist')->group(function () {
        Route::get('/foods', [FoodController::class, 'index']);
        Route::post('/foods/calculate', [FoodController::class, 'calculate']);
    });

    /*
    |----------------------------------------------------------------------
    | Providers (trainer, nutritionist, gym owner)
    |----------------------------------------------------------------------
    */
    Route::middleware('role:trainer,nutritionist,gym_owner')->group(function () {
        Route::get('/slots', [SlotController::class, 'index']);
        Route::post('/bookings/{id}/accept', [BookingController::class, 'accept'])->whereNumber('id');
        Route::post('/bookings/{id}/reject', [BookingController::class, 'reject'])->whereNumber('id');
        Route::get('/session-attendance', [AttendanceController::class, 'index']);
        Route::put('/bookings/{id}/attendance', [AttendanceController::class, 'update'])->whereNumber('id');
        Route::post('/slots/{id}/attendance/all', [AttendanceController::class, 'allCame'])->whereNumber('id');
        Route::post('/bookings/{id}/mark-paid', [BookingController::class, 'markPaid'])->whereNumber('id');

        // Publishing slots requires an approved certificate (trainers / nutritionists).
        Route::middleware('certified')->group(function () {
            Route::post('/slots', [SlotController::class, 'store']);
            Route::put('/slots/{id}', [SlotController::class, 'update'])->whereNumber('id');
            Route::delete('/slots/{id}', [SlotController::class, 'destroy'])->whereNumber('id');
        });
    });

    Route::middleware('role:trainer,nutritionist')->group(function () {
        Route::get('/verification', [VerificationController::class, 'mine']);
        Route::post('/verification', [VerificationController::class, 'submit'])->middleware('throttle:10,1');
    });

    /*
    |----------------------------------------------------------------------
    | Trainer
    |----------------------------------------------------------------------
    */
    Route::middleware('role:trainer')->prefix('trainer')->group(function () {
        Route::post('/check-in', [AttendanceController::class, 'checkIn'])->middleware('throttle:120,1');
        Route::get('/trainees', [TrainerController::class, 'trainees']);
        Route::get('/trainees/{athleteId}', [TrainerController::class, 'trainee'])->whereNumber('athleteId');
        Route::get('/trainees/{athleteId}/workouts', [TrainerController::class, 'workouts'])->whereNumber('athleteId');
        Route::get('/trainees/{athleteId}/workouts/{id}', [TrainerController::class, 'workout'])->whereNumber(['athleteId', 'id']);
        Route::get('/trainees/{athleteId}/exercises/{exerciseId}/history', [TrainerController::class, 'exerciseHistory'])->whereNumber(['athleteId', 'exerciseId']);
        Route::post('/trainees/{athleteId}/workouts/{id}/comments', [WorkoutCommentController::class, 'storeByTrainer'])
            ->whereNumber(['athleteId', 'id'])->middleware('throttle:30,1');
        Route::get('/plans', [TrainerController::class, 'plans']);

        Route::middleware('certified')->group(function () {
            Route::post('/trainees', [TrainerController::class, 'addTrainee'])->middleware('throttle:20,1');
            Route::post('/plans', [TrainerController::class, 'storePlan']);
            Route::put('/plans/{id}', [TrainerController::class, 'updatePlan'])->whereNumber('id');
            Route::delete('/plans/{id}', [TrainerController::class, 'destroyPlan'])->whereNumber('id');
            Route::post('/exercises', [ExerciseController::class, 'store']);
        });
    });

    Route::get('/exercises', [ExerciseController::class, 'index'])->middleware('role:trainer,athlete');
    Route::delete('/workout-comments/{id}', [WorkoutCommentController::class, 'destroy'])->whereNumber('id')->middleware('role:trainer,athlete');

    /*
    |----------------------------------------------------------------------
    | Nutritionist
    |----------------------------------------------------------------------
    */
    Route::middleware('role:nutritionist')->prefix('nutritionist')->group(function () {
        Route::get('/clients', [NutritionistController::class, 'clients']);
        Route::get('/clients/{athleteId}', [NutritionistController::class, 'client'])->whereNumber('athleteId');
        Route::get('/plans', [NutritionistController::class, 'plans']);
        Route::get('/supplements', [NutritionistController::class, 'supplements']);

        Route::get('/athletes/{athleteId}/meal-logs', [MealLogController::class, 'nutritionistIndex'])
            ->whereNumber('athleteId');

        Route::middleware('certified')->group(function () {
            Route::post('/clients', [NutritionistController::class, 'addClient'])->middleware('throttle:20,1');
            Route::post('/plans', [NutritionistController::class, 'storePlan']);
            Route::put('/plans/{id}', [NutritionistController::class, 'updatePlan'])->whereNumber('id');
        });
    });

    /*
    |----------------------------------------------------------------------
    | Gym owner
    |----------------------------------------------------------------------
    */
    Route::middleware('role:gym_owner')->prefix('owner')->group(function () {
        Route::get('/gyms', [GymOwnerController::class, 'gyms']);
        Route::post('/gyms', [GymOwnerController::class, 'storeGym']);

        Route::prefix('/gyms/{gymId}')->whereNumber('gymId')->group(function () {
            Route::put('/', [GymOwnerController::class, 'updateGym']);

            Route::get('/trainers', [GymOwnerController::class, 'trainers']);
            Route::post('/trainers', [GymOwnerController::class, 'addTrainer']);
            Route::put('/trainers/{trainerId}', [GymOwnerController::class, 'updateTrainer'])->whereNumber('trainerId');
            Route::delete('/trainers/{trainerId}', [GymOwnerController::class, 'removeTrainer'])->whereNumber('trainerId');

            Route::get('/memberships', [GymOwnerController::class, 'memberships']);
            Route::post('/memberships', [GymOwnerController::class, 'storeMembership']);
            Route::post('/memberships/{membershipId}/renew', [GymOwnerController::class, 'renewMembership'])->whereNumber('membershipId');
            Route::post('/memberships/{membershipId}/upgrade', [GymOwnerController::class, 'upgradeMembership'])->whereNumber('membershipId');
            Route::post('/memberships/{membershipId}/confirm-payment', [GymOwnerController::class, 'confirmMembershipPayment'])->whereNumber('membershipId');
            Route::post('/memberships/{membershipId}/cancel', [GymOwnerController::class, 'cancelMembership'])->whereNumber('membershipId');

            Route::get('/equipment', [GymOwnerController::class, 'equipment']);
            Route::post('/equipment', [GymOwnerController::class, 'storeEquipment']);
            Route::put('/equipment/{equipmentId}', [GymOwnerController::class, 'updateEquipment'])->whereNumber('equipmentId');
            Route::delete('/equipment/{equipmentId}', [GymOwnerController::class, 'destroyEquipment'])->whereNumber('equipmentId');
            Route::post('/equipment/{equipmentId}/maintenance', [GymOwnerController::class, 'storeMaintenance'])->whereNumber('equipmentId');
            Route::put('/maintenance/{maintenanceId}', [GymOwnerController::class, 'updateMaintenance'])->whereNumber('maintenanceId');

            Route::post('/check-in', [GymOwnerController::class, 'checkIn'])->middleware('throttle:120,1');
            Route::get('/attendance', [GymOwnerController::class, 'attendance']);
            Route::get('/report', [GymOwnerController::class, 'report']);
        });
    });

    /*
    |----------------------------------------------------------------------
    | Admin (verification officer)
    |----------------------------------------------------------------------
    */
    Route::middleware('role:admin')->prefix('admin')->group(function () {
        Route::get('/overview', [AdminController::class, 'overview']);
        Route::get('/users', [AdminController::class, 'users']);
        Route::put('/users/{id}/active', [AdminController::class, 'setActive'])->whereNumber('id');
        Route::get('/deletion-requests', [AdminController::class, 'deletionRequests']);
        Route::post('/deletion-requests/{id}', [AdminController::class, 'processDeletion'])->whereNumber('id');

        Route::get('/verifications', [VerificationController::class, 'index']);
        Route::post('/verifications/{id}/approve', [VerificationController::class, 'approve'])->whereNumber('id');
        Route::post('/verifications/{id}/reject', [VerificationController::class, 'reject'])->whereNumber('id');

        Route::get('/distributors', [SupplementController::class, 'distributors']);
        Route::post('/distributors', [SupplementController::class, 'storeDistributor']);
        Route::put('/distributors/{id}', [SupplementController::class, 'updateDistributor'])->whereNumber('id');
        Route::get('/supplements', [SupplementController::class, 'supplements']);
        Route::post('/supplements', [SupplementController::class, 'storeSupplement']);
        Route::put('/supplements/{id}', [SupplementController::class, 'updateSupplement'])->whereNumber('id');
        Route::get('/supplements/{id}/packages', [SupplementController::class, 'packages'])->whereNumber('id');
        Route::post('/supplements/{id}/packages', [SupplementController::class, 'storePackages'])->whereNumber('id');
    });
});
