<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Company;
use App\Models\User;
use App\Services\Business\CompanyAccessService;

final class CompanyPolicy
{
    public function __construct(private readonly CompanyAccessService $access) {}

    public function viewAny(User $user): bool
    {
        return $user->isCompanyAdmin();
    }

    public function view(User $user, Company $company): bool
    {
        return $this->access->canAdministerCompany($user, $company);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, Company $company): bool
    {
        return $this->access->canAdministerCompany($user, $company);
    }

    public function delete(User $user, Company $company): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function forceDelete(User $user, Company $company): bool
    {
        return false;
    }

    public function forceDeleteAny(User $user): bool
    {
        return false;
    }

    public function manageMembers(User $user, Company $company): bool
    {
        return $this->access->canAdministerCompany($user, $company);
    }

    public function manageBuildings(User $user, Company $company): bool
    {
        return $this->access->canAdministerCompany($user, $company);
    }

    public function viewAnalytics(User $user, Company $company): bool
    {
        return $this->access->canAdministerCompany($user, $company);
    }

    public function viewTickets(User $user, Company $company): bool
    {
        return $this->access->canAdministerCompany($user, $company);
    }
}
