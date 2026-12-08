<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Announcement;
use App\Models\Building;
use App\Models\NeighborBoardPost;
use App\Models\Poll;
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
        if ($building->company_id === null) {
            return true;
        }

        $data = $notification->data ?? [];
        $type = (string) ($data['type'] ?? '');
        if (in_array($type, ['building_trial_reminder', 'building_suspended', 'building_activated', 'building_join_request_created'], true)) {
            return $user->isBuildingAdmin((int) $building->getKey());
        }

        if (in_array($type, ['ticket_created', 'ticket_assigned', 'ticket_commented', 'ticket_resolved', 'ticket_status_changed', 'public_ticket_created'], true)) {
            $ticket = Ticket::query()->where('building_id', $building->getKey())->find($data['ticket_id'] ?? null);

            return $ticket !== null
                && ($type !== 'ticket_created' || $user->isBuildingAdmin((int) $building->getKey()))
                && Gate::forUser($user)->allows('view', $ticket);
        }

        if (in_array($type, ['announcement_created', 'announcement_published', 'announcement_important_updated'], true)) {
            $announcement = Announcement::query()->where('building_id', $building->getKey())->find($data['announcement_id'] ?? null);

            return $announcement !== null
                && ($type !== 'announcement_created' || $user->isBuildingAdmin((int) $building->getKey()))
                && Gate::forUser($user)->allows('view', $announcement);
        }

        if (in_array($type, ['poll_created', 'poll_closed', 'poll_ending_soon'], true)) {
            $poll = Poll::query()->where('building_id', $building->getKey())->find($data['poll_id'] ?? null);

            return $poll !== null && Gate::forUser($user)->allows('view', $poll);
        }

        if ($type === 'neighbor_board_post_created') {
            $post = NeighborBoardPost::query()->where('building_id', $building->getKey())->find($data['post_id'] ?? null);

            return $post !== null && Gate::forUser($user)->allows('view', $post);
        }

        return false;
    }
}
