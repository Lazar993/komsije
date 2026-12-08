<?php

declare(strict_types=1);

namespace App\Notifications\Concerns;

use App\Models\Building;
use App\Models\User;

trait AuthorizesManagerDelivery
{
    public function shouldSend(object $notifiable, string $channel): bool
    {
        $building = Building::query()->find($this->managerNotificationBuildingId());
        $user = $notifiable instanceof User ? $notifiable->fresh() : null;

        if ($building === null || $user === null) {
            return false;
        }

        return $building->company_id === null || ($user->isActive() && $user->isBuildingAdmin($building->getKey()));
    }

    abstract protected function managerNotificationBuildingId(): int;
}
