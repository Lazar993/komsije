<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Announcement;
use App\Models\Building;
use App\Models\Ticket;
use App\Models\User;
use App\Support\Notifications\NotificationPresenter;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

final class NotificationFeedService
{
    public function __construct(private readonly NotificationPresenter $presenter) {}

    /**
     * Build a page of recent, building-scoped notifications for the header bell.
     *
     * @return array{items: Collection<int, array<string, mixed>>, has_more: bool, next_page: int|null}
     */
    public function feed(User $user, Building $building, int $page = 1): array
    {
        $days = max(1, (int) config('notifications.recent_days', 14));
        $perPage = max(1, (int) config('notifications.per_page', 8));

        $paginator = $user->notifications()
            ->where('created_at', '>=', now()->subDays($days))
            ->where('data->building_id', $building->getKey())
            ->paginate($perPage, ['*'], 'page', max(1, $page));

        return [
            'items' => $paginator->getCollection()
                ->filter(fn (DatabaseNotification $notification): bool => $this->canView($user, $building, $notification))
                ->map(fn (DatabaseNotification $notification): array => $this->presenter->present($notification))
                ->values(),
            'has_more' => $paginator->hasMorePages(),
            'next_page' => $paginator->hasMorePages() ? $paginator->currentPage() + 1 : null,
        ];
    }

    private function canView(User $user, Building $building, DatabaseNotification $notification): bool
    {
        if ($building->company_id === null || $user->isBuildingAdmin((int) $building->getKey())) {
            return true;
        }

        $data = $notification->data ?? [];
        $type = (string) ($data['type'] ?? '');
        if (str_starts_with($type, 'building_')) {
            return false;
        }

        if (isset($data['ticket_id'])) {
            $ticket = Ticket::query()->where('building_id', $building->getKey())->find($data['ticket_id']);

            return $ticket !== null && Gate::forUser($user)->allows('view', $ticket);
        }

        if (isset($data['announcement_id'])) {
            $announcement = Announcement::query()->where('building_id', $building->getKey())->find($data['announcement_id']);

            return $announcement !== null && Gate::forUser($user)->allows('view', $announcement);
        }

        return true;
    }
}
