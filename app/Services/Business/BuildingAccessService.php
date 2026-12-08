<?php

declare(strict_types=1);

namespace App\Services\Business;

use App\Enums\BuildingRole;
use App\Models\Building;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

final class BuildingAccessService
{
    public function managementAllowed(User $user, int $buildingId): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        return $this->managementBuildings($user)->whereKey($buildingId)->exists();
    }

    public function managementBuildings(User $user): Builder
    {
        $companyId = app(CompanyAccessService::class)->effectiveMembership($user)?->company_id;

        return Building::query()->where(function (Builder $query) use ($companyId): void {
            $query->whereNull('company_id');

            if ($companyId !== null) {
                $query->orWhere('company_id', $companyId);
            }
        });
    }

    /** @return list<int> */
    public function accessibleBuildingIds(User $user): array
    {
        if ($user->isSuperAdmin()) {
            return Building::query()->pluck('id')->map(fn ($id): int => (int) $id)->all();
        }

        $managedIds = $user->managedBuildingIds();

        return $user->buildings()
            ->where(function ($query) use ($managedIds): void {
                $query->where('building_user.role', BuildingRole::Tenant->value)
                    ->orWhereIn('buildings.id', $managedIds);
            })
            ->pluck('buildings.id')->unique()->map(fn ($id): int => (int) $id)->all();
    }
}
