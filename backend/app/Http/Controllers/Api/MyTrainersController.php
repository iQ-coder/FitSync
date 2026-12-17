<?php

namespace App\Http\Controllers\Api;

use App\Models\Athlete;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** Trainers see health notes, workouts and progress. */
class MyTrainersController extends MyProvidersController
{
    protected string $provider = 'trainer';

    protected string $athleteWord = 'Trainee';

    protected string $shared = 'progress';

    protected string $listUrl = '/trainees';

    protected function providers(Athlete $athlete): BelongsToMany
    {
        return $athlete->trainers();
    }
}
