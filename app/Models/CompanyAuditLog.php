<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['company_id', 'actor_id', 'action', 'meta'])]
final class CompanyAuditLog extends Model
{
    protected function casts(): array
    {
        return ['meta' => 'array'];
    }
}
