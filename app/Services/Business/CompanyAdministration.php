<?php

declare(strict_types=1);

namespace App\Services\Business;

use App\Models\Company;
use App\Models\CompanyAuditLog;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

final class CompanyAdministration
{
    public function authorize(User $actor): void
    {
        if (! User::query()->whereKey($actor->getKey())->where('is_active', true)->where('is_super_admin', true)->exists()) {
            throw new AuthorizationException;
        }
    }

    /** @param array<string, mixed> $meta */
    public function audit(Company $company, User $actor, string $action, array $meta = []): void
    {
        $this->authorize($actor);

        CompanyAuditLog::query()->create([
            'company_id' => $company->getKey(),
            'actor_id' => $actor->getKey(),
            'action' => $action,
            'meta' => $meta === [] ? null : $meta,
        ]);
    }
}
