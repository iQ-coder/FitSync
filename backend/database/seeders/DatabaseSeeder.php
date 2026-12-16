<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Reference data (every environment)
        $this->call(FoodSeeder::class);
        $this->call(ExerciseSeeder::class);

        // Demo accounts and sample data: never on a real production server
        if (app()->environment('local', 'testing', 'demo')) {
            $this->call(MealTrackingSeeder::class);
            $this->call(DemoSeeder::class);
        }
    }
}
