<?php

declare(strict_types=1);

namespace App\Notifications\Concerns;

use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

trait AuthorizesTicketDelivery
{
    public function shouldSend(object $notifiable, string $channel): bool
    {
        $ticket = Ticket::query()->with('building')->find($this->ticket->getKey());
        $user = $notifiable instanceof User ? $notifiable->fresh() : null;

        if ($ticket === null || $ticket->building === null || $user === null) {
            return false;
        }

        return $ticket->building?->company_id === null
            || ($user->isActive() && Gate::forUser($user)->allows('view', $ticket));
    }
}
