<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\CompanyRole;
use App\Models\Company;
use App\Models\CompanyMembership;
use App\Models\User;
use App\Services\Business\CompanyAccessService;

final class CompanyMembershipPolicy
{
    public function __construct(private readonly CompanyAccessService $access) {}

    public function viewAny(User $user, ?Company $company = null): bool
    {
        return $this->access->canAdministerCompany($user, $company);
    }

    public function view(User $user, CompanyMembership $membership): bool
    {
        return $this->access->canAdministerCompany($user, $membership->company);
    }

    public function create(User $user, ?Company $company = null, ?CompanyRole $role = null): bool
    {
        return $role === CompanyRole::Manager && $this->access->canAdministerCompany($user, $company);
    }

    public function update(User $user, CompanyMembership $membership, ?CompanyRole $role = null): bool
    {
        return $membership->role === CompanyRole::Manager
            && $role === CompanyRole::Manager
            && $this->access->canAdministerCompany($user, $membership->company);
    }

    public function delete(User $user, CompanyMembership $membership): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function forceDelete(User $user, CompanyMembership $membership): bool
    {
        return false;
    }

    public function forceDeleteAny(User $user): bool
    {
        return false;
    }
}
