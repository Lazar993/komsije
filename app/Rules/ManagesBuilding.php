<?php

declare(strict_types=1);

namespace App\Rules;

use App\Models\Building;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Auth;

final class ManagesBuilding implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $user = Auth::user();
        $building = Building::query()->find($value);

        if ($user === null || $building === null || ! $user->isBuildingAdmin((int) $building->getKey())) {
            $fail(__('You are not authorized to manage this building.'));
        }
    }
}
