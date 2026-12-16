<?php

namespace App\Console\Commands;

use App\Services\DemoActivity;
use Illuminate\Console\Command;

class ResetDemo extends Command
{
    protected $signature = 'demo:reset {--force : Do not ask first}';

    protected $description = 'Replace the demo athletes\' workouts, routines, plan, meals and weights with fresh sample data';

    public function handle(DemoActivity $demo): int
    {
        if (! app()->environment('local', 'testing', 'demo')) {
            $this->error('Demo data is restricted to local/testing.');

            return self::FAILURE;
        }

        $who = DemoActivity::ATHLETE.' and '.DemoActivity::OTHER;
        if (! $this->option('force') && ! $this->confirm("Delete and rebuild the workouts, routines, trainer plan, meals and weights of {$who}?", true)) {
            return self::SUCCESS;
        }

        $this->info('Created '.$demo->rebuild().' workouts. Other accounts were not changed.');

        return self::SUCCESS;
    }
}
