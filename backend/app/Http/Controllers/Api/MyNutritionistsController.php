<?php

namespace App\Http\Controllers\Api;

use App\Models\Athlete;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** Nutritionists see health notes, weight and the food diary. */
class MyNutritionistsController extends MyProvidersController
{
    protected string $provider = 'nutritionist';

    protected string $athleteWord = 'Client';

    protected string $shared = 'health data and meals';

    protected string $listUrl = '/clients';

    protected function providers(Athlete $athlete): BelongsToMany
    {
        return $athlete->nutritionists();
    }
}
