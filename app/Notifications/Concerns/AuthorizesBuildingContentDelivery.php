<?php

declare(strict_types=1);

namespace App\Notifications\Concerns;

use App\Models\Announcement;
use App\Models\NeighborBoardPost;
use App\Models\Poll;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

trait AuthorizesBuildingContentDelivery
{
    public function shouldSend(object $notifiable, string $channel): bool
    {
        $subject = $this->notificationSubject()->newQuery()->with('building')->find($this->notificationSubject()->getKey());
        $user = $notifiable instanceof User ? $notifiable->fresh() : null;

        if ($subject === null || $subject->building === null || $user === null) {
            return false;
        }

        return $subject->building->company_id === null
            || ($user->isActive() && Gate::forUser($user)->allows('view', $subject));
    }

    abstract protected function notificationSubject(): Announcement|NeighborBoardPost|Poll;
}
