<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\CompanyMembershipStatus;
use App\Enums\CompanyRole;
use App\Models\Company;
use App\Models\CompanyMembership;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<CompanyMembership> */
class CompanyMembershipFactory extends Factory
{
    protected $model = CompanyMembership::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'user_id' => User::factory(),
            'role' => CompanyRole::Manager,
            'status' => CompanyMembershipStatus::Active,
        ];
    }
}
