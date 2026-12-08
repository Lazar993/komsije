<?php

declare(strict_types=1);

namespace App\Repositories\Eloquent;

use App\Enums\TicketVisibility;
use App\Models\Ticket;
use App\Models\TicketComment;
use App\Models\User;
use App\Repositories\Contracts\TicketRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

final class TicketRepository implements TicketRepositoryInterface
{
    public function paginateForBuilding(int $buildingId, User $user, array $filters, int $perPage = 15): LengthAwarePaginator
    {
        return Ticket::query()
            ->where('building_id', $buildingId)
            ->with(['apartment', 'reporter', 'assignee', 'attachments'])
            ->when(! $user->isBuildingAdmin($buildingId), fn (Builder $query): Builder => $query->where(function (Builder $visible) use ($user): void {
                $visible->where('visibility', TicketVisibility::Public->value)
                    ->orWhere('reported_by', $user->getKey())
                    ->orWhereHas('apartment.tenants', fn (Builder $tenant): Builder => $tenant->whereKey($user->getKey()))
                    ->orWhere(fn (Builder $assigned): Builder => $assigned->where('assigned_to', $user->getKey())->whereHas('building', fn (Builder $building): Builder => $building->whereNull('company_id')));
            }))
            ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
            ->when($filters['priority'] ?? null, fn ($query, string $priority) => $query->where('priority', $priority))
            ->when($filters['assigned_to'] ?? null, fn ($query, int $assigneeId) => $query->where('assigned_to', $assigneeId))
            ->latest()
            ->paginate($perPage);
    }

    public function paginateForBuildingAndUser(int $buildingId, User $user, array $filters, int $perPage = 10): LengthAwarePaginator
    {
        return Ticket::query()
            ->where('building_id', $buildingId)
            ->with(['apartment', 'reporter', 'assignee'])
            ->when($filters['status'] ?? null, fn (Builder $query, string $status): Builder => $query->where('status', $status))
            ->when($filters['priority'] ?? null, fn (Builder $query, string $priority): Builder => $query->where('priority', $priority))
            ->when($filters['assigned_to'] ?? null, fn (Builder $query, int $assigneeId): Builder => $query->where('assigned_to', $assigneeId))
            ->when(
                ! $user->isBuildingAdmin($buildingId),
                // Tenant "My tickets" must remain reporter-owned only.
                fn (Builder $query): Builder => $query->where('reported_by', $user->getKey()),
            )
            ->latest()
            ->paginate($perPage);
    }

    public function paginatePublicForBuilding(int $buildingId, array $filters, int $perPage = 10): LengthAwarePaginator
    {
        return Ticket::query()
            ->where('building_id', $buildingId)
            ->publicOnly()
            ->with(['assignee'])
            ->withCount('affectedUsers')
            ->when($filters['status'] ?? null, fn (Builder $query, string $status): Builder => $query->where('status', $status))
            ->when($filters['priority'] ?? null, fn (Builder $query, string $priority): Builder => $query->where('priority', $priority))
            ->latest()
            ->paginate($perPage);
    }

    public function create(array $data): Ticket
    {
        return Ticket::query()->create($data);
    }

    public function update(Ticket $ticket, array $data): Ticket
    {
        $ticket->fill($data)->save();

        return $ticket->refresh();
    }

    public function addComment(Ticket $ticket, array $data): TicketComment
    {
        return $ticket->comments()->create($data);
    }
}
