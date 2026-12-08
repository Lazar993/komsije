<?php

declare(strict_types=1);

namespace App\Services\Business;

use App\Enums\BuildingAuditAction;
use App\Enums\BuildingRole;
use App\Enums\BuildingStatus;
use App\Enums\CompanyMembershipStatus;
use App\Models\Building;
use App\Models\Company;
use App\Models\CompanyMembership;
use App\Models\User;
use App\Services\BuildingLifecycleService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CompanyBuildingService
{
    public function __construct(
        private readonly CompanyAdministration $administration,
        private readonly BuildingLifecycleService $buildingLifecycle,
    ) {}

    public function attach(User $actor, Company $company, int $buildingId): Building
    {
        $this->administration->authorize($actor);

        return DB::transaction(function () use ($actor, $company, $buildingId): Building {
            $company = Company::query()->lockForUpdate()->findOrFail($company->getKey());
            if (! $company->isActive()) {
                throw ValidationException::withMessages(['building_id' => __('Buildings can only be associated with an active company.')]);
            }
            $building = Building::query()->lockForUpdate()->find($buildingId);
            if ($building === null || $building->company_id !== null || $building->status === BuildingStatus::Archived) {
                throw ValidationException::withMessages(['building_id' => __('Select an eligible standalone, non-archived building.')]);
            }

            $managerIds = DB::table('building_user')->where('building_id', $buildingId)
                ->where('role', BuildingRole::PropertyManager->value)->orderBy('user_id')->lockForUpdate()->pluck('user_id');
            $activeManagers = User::query()->whereIn('id', $managerIds)
                ->where('is_active', true)->orderBy('id')->lockForUpdate()->pluck('id');
            $activeMemberships = CompanyMembership::query()->whereIn('user_id', $activeManagers)
                ->where('company_id', $company->getKey())
                ->where('status', CompanyMembershipStatus::Active->value)
                ->lockForUpdate()->pluck('user_id');
            if ($managerIds->count() !== $activeMemberships->count()) {
                throw ValidationException::withMessages(['building_id' => __('Every assigned manager must have an active membership in this company.')]);
            }

            $building->company()->associate($company);
            $building->save();
            $this->buildingLifecycle->log($building, BuildingAuditAction::CompanyAssociated, $actor, [
                'previous_company_id' => null,
                'new_company_id' => $company->getKey(),
            ]);
            $this->administration->audit($company, $actor, 'building_attached', ['building_id' => $building->getKey()]);

            return $building;
        }, 3);
    }
}
