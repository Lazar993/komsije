<?php

declare(strict_types=1);

namespace App\Services\Business;

use App\Enums\BuildingRole;
use App\Enums\CompanyMembershipStatus;
use App\Enums\CompanyStatus;
use App\Models\Building;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

final class BuildingAccessService
{
    public function passesCompanyManagementRestriction(User $user, int $buildingId): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        return $this->companyRestrictedBuildingsQuery($user)->whereKey($buildingId)->exists();
    }

    public function canManageBuilding(User $user, int $buildingId): bool
    {
        return $user->isSuperAdmin() || $this->managedBuildingsQuery($user)->whereKey($buildingId)->exists();
    }

    public function managedBuildingsQuery(User $user): Builder
    {
        if ($user->isSuperAdmin()) {
            return Building::query();
        }

        return $this->companyRestrictedBuildingsQuery($user)
            ->whereHas('users', fn (Builder $query): Builder => $query
                ->where('users.id', $user->getKey())
                ->where('building_user.role', BuildingRole::PropertyManager->value));
    }

    private function companyRestrictedBuildingsQuery(User $user): Builder
    {
        return $this->constrainCompanyManagement(Building::query(), $user);
    }

    /**
     * Without a user, the query must be a buildings relationship of the outer users query.
     */
    public function constrainCompanyManagement(Builder $buildings, ?User $user = null): Builder
    {
        return $buildings->where(function (Builder $query) use ($user): void {
            $query->whereNull('buildings.company_id');

            if ($user === null || $user->isActive()) {
                $query->orWhereExists(function (QueryBuilder $membership) use ($user): void {
                    $membership->selectRaw('1')
                        ->from('company_user')
                        ->join('companies', 'companies.id', '=', 'company_user.company_id')
                        ->whereColumn('company_user.company_id', 'buildings.company_id')
                        ->where('company_user.status', CompanyMembershipStatus::Active->value)
                        ->where('companies.status', CompanyStatus::Active->value);

                    if ($user === null) {
                        $membership->whereColumn('company_user.user_id', 'users.id')
                            ->where('users.is_active', true);
                    } else {
                        $membership->where('company_user.user_id', $user->getKey());
                    }
                });
            }
        });
    }

    private function accessibleBuildingsQuery(User $user): Builder
    {
        if ($user->isSuperAdmin()) {
            return Building::query();
        }

        return Building::query()->where(function (Builder $query) use ($user): void {
            $query->whereHas('users', fn (Builder $users): Builder => $users
                ->where('users.id', $user->getKey())
                ->where('building_user.role', BuildingRole::Tenant->value))
                ->orWhereIn('buildings.id', $this->managedBuildingsQuery($user)->select('buildings.id'));
        });
    }

    public function canAccessBuilding(User $user, int $buildingId): bool
    {
        return $user->isSuperAdmin() || $this->accessibleBuildingsQuery($user)->whereKey($buildingId)->exists();
    }

    /** @return list<int> */
    public function accessibleBuildingIds(User $user): array
    {
        return $this->accessibleBuildingsQuery($user)
            ->pluck('buildings.id')->map(fn ($id): int => (int) $id)->all();
    }
}
