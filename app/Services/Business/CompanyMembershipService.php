<?php

declare(strict_types=1);

namespace App\Services\Business;

use App\Enums\BuildingRole;
use App\Enums\CompanyMembershipStatus;
use App\Enums\CompanyRole;
use App\Models\Company;
use App\Models\CompanyMembership;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CompanyMembershipService
{
    public function __construct(private readonly CompanyAdministration $administration) {}

    public function attach(User $actor, Company $company, int $userId, CompanyRole $role): CompanyMembership
    {
        $this->administration->authorize($actor);

        try {
            return DB::transaction(function () use ($actor, $company, $userId, $role): CompanyMembership {
                $company = Company::query()->lockForUpdate()->findOrFail($company->getKey());
                $user = User::query()->lockForUpdate()->find($userId);
                if ($user === null || ! $user->isActive() || $user->isSuperAdmin()) {
                    throw ValidationException::withMessages(['user_id' => __('Select an active non-super-admin user.')]);
                }
                if ($user->companyMembership()->exists()) {
                    throw ValidationException::withMessages(['user_id' => __('This user already has a company membership.')]);
                }
                if ($user->buildings()->wherePivot('role', BuildingRole::PropertyManager->value)
                    ->whereNotNull('buildings.company_id')->where('buildings.company_id', '!=', $company->getKey())->exists()) {
                    throw ValidationException::withMessages(['user_id' => __('This user manages a building belonging to another company.')]);
                }

                $membership = new CompanyMembership([
                    'role' => $role,
                    'status' => CompanyMembershipStatus::Active,
                ]);
                $membership->company()->associate($company);
                $membership->user()->associate($user);
                $membership->save();
                $this->administration->audit($company, $actor, 'membership_attached', ['user_id' => $userId, 'role' => $role->value]);

                return $membership;
            }, 3);
        } catch (QueryException $exception) {
            if (in_array($exception->errorInfo[0] ?? null, ['23000', '23505'], true)
                && CompanyMembership::query()->where('user_id', $userId)->exists()) {
                throw ValidationException::withMessages(['user_id' => __('This user already has a company membership.')]);
            }

            throw $exception;
        }
    }
}
