<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CompanyMembershipStatus;
use App\Enums\CompanyRole;
use Database\Factories\CompanyMembershipFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['role', 'status'])]
class CompanyMembership extends Model
{
    /** @use HasFactory<CompanyMembershipFactory> */
    use HasFactory;

    protected $table = 'company_user';

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isActive(): bool
    {
        return $this->status === CompanyMembershipStatus::Active;
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'role' => CompanyRole::class,
            'status' => CompanyMembershipStatus::class,
        ];
    }
}
