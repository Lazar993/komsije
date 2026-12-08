<?php

declare(strict_types=1);

namespace App\Services\Business;

use App\Enums\CompanyStatus;
use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

final class CompanyManagementService
{
    public function __construct(private readonly CompanyAdministration $administration) {}

    /** @param array<string, mixed> $data */
    public function create(User $actor, array $data): Company
    {
        $this->administration->authorize($actor);
        $validated = $this->validateMetadata($data);

        return DB::transaction(function () use ($actor, $validated): Company {
            $company = Company::query()->create($validated + ['status' => CompanyStatus::Active]);
            $this->administration->audit($company, $actor, 'created');

            return $company;
        });
    }

    /** @param array<string, mixed> $data */
    public function update(User $actor, Company $company, array $data): Company
    {
        $this->administration->authorize($actor);
        $validated = $this->validateMetadata($data);

        return DB::transaction(function () use ($actor, $company, $validated): Company {
            $company = Company::query()->lockForUpdate()->findOrFail($company->getKey());
            $company->fill($validated)->save();
            $this->administration->audit($company, $actor, 'updated');

            return $company;
        });
    }

    public function setStatus(User $actor, Company $company, CompanyStatus $status): Company
    {
        $this->administration->authorize($actor);

        return DB::transaction(function () use ($actor, $company, $status): Company {
            $company = Company::query()->lockForUpdate()->findOrFail($company->getKey());
            if ($company->status !== $status) {
                $company->update(['status' => $status]);
                $this->administration->audit($company, $actor, $status === CompanyStatus::Active ? 'reactivated' : 'deactivated');
            }

            return $company;
        });
    }

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function validateMetadata(array $data): array
    {
        return Validator::make($data, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'string', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:255'],
            'registration_number' => ['nullable', 'string', 'max:255'],
            'tax_number' => ['nullable', 'string', 'max:255'],
        ])->validate();
    }
}
