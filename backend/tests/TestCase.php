<?php

namespace Tests;

use App\Models\Athlete;
use App\Models\AvailabilitySlot;
use App\Models\GymOwner;
use App\Models\Nutritionist;
use App\Models\Trainer;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function makeUser(string $role, array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        $user->forceFill(['role' => $role, 'is_active' => true, 'password_changed_at' => now()])->save();

        match ($role) {
            'athlete' => Athlete::create(['user_id' => $user->id]),
            'trainer' => Trainer::create(['user_id' => $user->id, 'session_price' => 50000]),
            'nutritionist' => Nutritionist::create(['user_id' => $user->id, 'session_price' => 60000]),
            'gym_owner' => GymOwner::create(['user_id' => $user->id]),
            default => null,
        };

        return $user->fresh();
    }

    protected function makeAthleteUser(array $attributes = []): User
    {
        return $this->makeUser('athlete', $attributes);
    }

    protected function makeTrainer(bool $approved = true): User
    {
        $user = $this->makeUser('trainer');
        $user->trainer->forceFill(['certification_status' => $approved ? 'approved' : 'not_submitted'])->save();

        return $user->fresh();
    }

    protected function makeNutritionist(bool $approved = true): User
    {
        $user = $this->makeUser('nutritionist');
        $user->nutritionist->forceFill(['certification_status' => $approved ? 'approved' : 'not_submitted'])->save();

        return $user->fresh();
    }

    protected function makeSlot(array $owner, array $overrides = []): AvailabilitySlot
    {
        return AvailabilitySlot::create(array_merge($owner, [
            'start_time' => now()->addDay()->startOfHour(),
            'end_time' => now()->addDay()->startOfHour()->addHour(),
            'session_mode' => 'in_person',
            'capacity' => 1,
            'booked_count' => 0,
            'status' => 'open',
        ], $overrides));
    }

    protected function card(string $number = '4242424242424242'): array
    {
        return ['number' => $number, 'exp_month' => 12, 'exp_year' => (int) now()->addYears(2)->format('Y'), 'cvc' => '123'];
    }
}
