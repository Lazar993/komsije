<?php

declare(strict_types=1);

namespace App\Enums;

enum CompanyRole: string
{
    case Admin = 'admin';
    case Manager = 'manager';

    public function label(): string
    {
        return match ($this) {
            self::Admin => __('Admin'),
            self::Manager => __('Manager'),
        };
    }
}
