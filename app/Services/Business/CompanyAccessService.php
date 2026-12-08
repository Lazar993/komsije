<?php

declare(strict_types=1);

namespace App\Services\Business;

use App\Enums\CompanyMembershipStatus;
use App\Enums\CompanyRole;
use App\Enums\CompanyStatus;
use App\Models\Building;
use App\Models\Company;
use App\Models\CompanyMembership;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

final class CompanyAccessService
{
    public function effectiveMembership(User $user): ?CompanyMembership
    {
        if (! $user->isActive()) {
            return null;
        }

        return $user->companyMembership()
            ->where('status', CompanyMembershipStatus::Active->value)
            ->whereHas('company', fn (Builder $query): Builder => $query->where('status', CompanyStatus::Active->value))
            ->first();
    }

    public function canAccessCompany(User $user, ?Company $company): bool
    {
        if (! $user->isActive() || $company === null || ! $company->exists || ! Company::query()->whereKey($company->getKey())->exists()) {
            return false;
        }

        return $user->isSuperAdmin() || $this->effectiveMembership($user)?->company_id === $company->getKey();
    }

    public function canAdministerCompany(User $user, ?Company $company): bool
    {
        if (! $user->isActive() || $company === null || ! $company->exists) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return Company::query()->whereKey($company->getKey())->exists();
        }

        $membership = $this->effectiveMembership($user);

        return $membership?->company_id === $company->getKey() && $membership->role === CompanyRole::Admin;
    }

    public function canAccessPortfolioBuilding(User $user, Company $company, Building $building): bool
    {
        return $this->canAdministerCompany($user, $company)
            && Building::query()->whereKey($building->getKey())->where('company_id', $company->getKey())->exists();
    }

    public function buildings(User $user, ?Company $company): Builder
    {
        if (! $this->canAdministerCompany($user, $company)) {
            return Building::query()->whereRaw('1 = 0');
        }

        return Building::query()->where('company_id', $company->getKey());
    }

    public function memberships(User $user, ?Company $company): Builder
    {
        if (! $this->canAdministerCompany($user, $company)) {
            return CompanyMembership::query()->whereRaw('1 = 0');
        }

        return CompanyMembership::query()->where('company_id', $company->getKey());
    }
}
