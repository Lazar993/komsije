<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\BuildingRole;
use App\Enums\CompanyRole;
use App\Models\Pivots\ApartmentUser;
use App\Models\Pivots\BuildingUser;
use App\Services\Business\BuildingAccessService;
use App\Services\Business\CompanyAccessService;
use App\Support\Localization\SiteLocale;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'password', 'is_super_admin', 'is_active', 'locale', 'profile_image_path', 'notify_push', 'notify_email', 'notify_email_announcements', 'notify_email_tickets', 'notify_digest'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser, HasLocalePreference
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, Notifiable;

    protected string $guard_name = 'web';

    public function companyMembership(): HasOne
    {
        return $this->hasOne(CompanyMembership::class);
    }

    public function buildings(): BelongsToMany
    {
        return $this->belongsToMany(Building::class)
            ->using(BuildingUser::class)
            ->withPivot('role')
            ->withTimestamps();
    }

    public function apartments(): BelongsToMany
    {
        return $this->belongsToMany(Apartment::class)
            ->using(ApartmentUser::class)
            ->withTimestamps();
    }

    public function reportedTickets(): HasMany
    {
        return $this->hasMany(Ticket::class, 'reported_by');
    }

    public function assignedTickets(): HasMany
    {
        return $this->hasMany(Ticket::class, 'assigned_to');
    }

    public function ticketComments(): HasMany
    {
        return $this->hasMany(TicketComment::class);
    }

    public function authoredAnnouncements(): HasMany
    {
        return $this->hasMany(Announcement::class, 'author_id');
    }

    public function authoredNeighborBoardPosts(): HasMany
    {
        return $this->hasMany(NeighborBoardPost::class, 'author_id');
    }

    public function announcementReads(): HasMany
    {
        return $this->hasMany(AnnouncementRead::class);
    }

    public function votes(): HasMany
    {
        return $this->hasMany(Vote::class);
    }

    public function createdInvites(): HasMany
    {
        return $this->hasMany(Invite::class, 'created_by');
    }

    public function approvedJoinRequests(): HasMany
    {
        return $this->hasMany(BuildingJoinRequest::class, 'approved_by');
    }

    public function deviceTokens(): HasMany
    {
        return $this->hasMany(DeviceToken::class);
    }

    /**
     * Route notifications for the FCM channel.
     *
     * Returns at most one token per device (user_agent), preferring the most
     * recently used. FCM rotates tokens over time and pre-cleanup migrations
     * left some users with stale duplicates - dedup here so a single push
     * never goes to the same physical device twice.
     *
     * @return array<int, string>
     */
    public function routeNotificationForFcm(): array
    {
        $tokens = $this->deviceTokens()
            ->orderByDesc('last_used_at')
            ->orderByDesc('id')
            ->get(['token', 'user_agent']);

        $seenUserAgents = [];
        $result = [];

        foreach ($tokens as $row) {
            $ua = (string) ($row->user_agent ?? '');

            if ($ua !== '') {
                if (isset($seenUserAgents[$ua])) {
                    continue;
                }
                $seenUserAgents[$ua] = true;
            }

            $result[] = (string) $row->token;
        }

        return $result;
    }

    /**
     * Whether this user currently has at least one usable push token.
     */
    public function hasActiveDeviceToken(): bool
    {
        return $this->deviceTokens()->exists();
    }

    /**
     * Whether the user wants push for a given event category.
     * Defaults to true when push is enabled and a token exists.
     */
    public function wantsPush(): bool
    {
        return (bool) ($this->notify_push ?? true) && $this->hasActiveDeviceToken();
    }

    /**
     * Whether the user has explicitly opted in to email for a category.
     * Categories: 'announcements', 'tickets'. Master toggle 'notify_email'
     * acts as a global opt-in covering everything when true.
     */
    public function wantsEmailFor(string $category): bool
    {
        if ((bool) ($this->notify_email ?? false)) {
            return true;
        }

        return match ($category) {
            'announcements' => (bool) ($this->notify_email_announcements ?? false),
            'tickets' => (bool) ($this->notify_email_tickets ?? false),
            default => false,
        };
    }

    public function canAccessPanel(Panel $panel): bool
    {
        if (! $this->isActive()) {
            return false;
        }

        return match ($panel->getId()) {
            'admin' => $this->isSuperAdmin() || $this->isBuildingAdmin(),
            'business' => $this->isSuperAdmin() || $this->isCompanyAdmin(),
            default => false,
        };
    }

    public function activeCompanyMembership(): ?CompanyMembership
    {
        return app(CompanyAccessService::class)->effectiveMembership($this);
    }

    public function isCompanyAdmin(): bool
    {
        return $this->activeCompanyMembership()?->role === CompanyRole::Admin;
    }

    public function isCompanyManager(): bool
    {
        return $this->activeCompanyMembership()?->role === CompanyRole::Manager;
    }

    public function belongsToCompany(int $companyId): bool
    {
        return $this->activeCompanyMembership()?->company_id === $companyId;
    }

    public function canManageCompany(int $companyId): bool
    {
        return app(CompanyAccessService::class)->canAdministerCompany($this, Company::query()->find($companyId));
    }

    public function isSuperAdmin(): bool
    {
        return $this->is_super_admin || $this->hasGlobalRole('super_admin');
    }

    public function isActive(): bool
    {
        return (bool) ($this->is_active ?? true);
    }

    public function isBuildingAdmin(?int $buildingId = null): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        if ($buildingId === null) {
            return $this->buildings()
                ->wherePivot('role', BuildingRole::PropertyManager->value)
                ->whereIn('buildings.id', app(BuildingAccessService::class)->managementBuildings($this)->select('id'))
                ->exists();
        }

        if (! app(BuildingAccessService::class)->managementAllowed($this, $buildingId)) {
            return false;
        }

        if ($this->hasRoleInBuilding('admin', $buildingId)) {
            return true;
        }

        return $this->buildings()
            ->whereKey($buildingId)
            ->wherePivot('role', BuildingRole::PropertyManager->value)
            ->exists();
    }

    public function isTenant(?int $buildingId = null): bool
    {
        if ($buildingId === null) {
            return $this->buildings()
                ->wherePivot('role', BuildingRole::Tenant->value)
                ->exists();
        }

        if ($this->hasRoleInBuilding('tenant', $buildingId)) {
            return true;
        }

        return $this->buildings()
            ->whereKey($buildingId)
            ->wherePivot('role', BuildingRole::Tenant->value)
            ->exists();
    }

    /**
     * @return list<int>
     */
    public function managedBuildingIds(): array
    {
        if ($this->isSuperAdmin()) {
            return Building::query()->pluck('id')->map(fn ($id): int => (int) $id)->all();
        }

        return $this->buildings()
            ->wherePivot('role', BuildingRole::PropertyManager->value)
            ->whereIn('buildings.id', app(BuildingAccessService::class)->managementBuildings($this)->select('id'))
            ->pluck('buildings.id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    public function belongsToBuilding(int $buildingId): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        return in_array($buildingId, app(BuildingAccessService::class)->accessibleBuildingIds($this), true);
    }

    public function hasBuildingRole(int $buildingId, BuildingRole $role): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        if ($role === BuildingRole::PropertyManager && ! app(BuildingAccessService::class)->managementAllowed($this, $buildingId)) {
            return false;
        }

        if ($this->hasRoleInBuilding($role->permissionRoleName(), $buildingId)) {
            return true;
        }

        return $this->buildings()
            ->whereKey($buildingId)
            ->wherePivot('role', $role->value)
            ->exists();
    }

    public function buildingRole(int $buildingId): ?BuildingRole
    {
        if ($this->isSuperAdmin()) {
            return null;
        }

        if ($this->hasBuildingRole($buildingId, BuildingRole::PropertyManager)) {
            return BuildingRole::PropertyManager;
        }

        if ($this->hasBuildingRole($buildingId, BuildingRole::Tenant)) {
            return BuildingRole::Tenant;
        }

        return null;
    }

    public function hasGlobalRole(string $role): bool
    {
        if ($role === 'super_admin') {
            return (bool) $this->is_super_admin;
        }

        return $this->usingPermissionTeam(null, fn (): bool => $this->hasRole($role));
    }

    public function hasRoleInBuilding(string $role, int $buildingId): bool
    {
        if ($role === 'admin' && ! app(BuildingAccessService::class)->managementAllowed($this, $buildingId)) {
            return false;
        }

        if ($role === 'admin'
            && Building::query()->whereKey($buildingId)->whereNotNull('company_id')->exists()
            && ! $this->buildings()->whereKey($buildingId)->wherePivot('role', BuildingRole::PropertyManager->value)->exists()) {
            return false;
        }

        return $this->usingPermissionTeam($buildingId, fn (): bool => $this->hasRole($role));
    }

    public function syncGlobalRoles(array $roles): void
    {
        $shouldBeSuperAdmin = in_array('super_admin', $roles, true);

        if ((bool) $this->is_super_admin === $shouldBeSuperAdmin) {
            return;
        }

        $this->forceFill(['is_super_admin' => $shouldBeSuperAdmin])->saveQuietly();
    }

    /**
     * Synchronise the user's Spatie team roles for a building so they mirror
     * every pivot row currently present in `building_user`. The optional
     * `$role` argument is accepted for backward compatibility but ignored –
     * the pivot table is the source of truth, which lets a single user hold
     * multiple roles (e.g. property manager and tenant) in the same building.
     */
    public function syncBuildingRole(int $buildingId, ?string $role = null): void
    {
        $roles = $this->buildings()
            ->whereKey($buildingId)
            ->get()
            ->map(function ($building): ?string {
                $pivotRole = $building->pivot?->role;
                $value = $pivotRole instanceof BuildingRole ? $pivotRole->value : $pivotRole;

                return $value !== null ? BuildingRole::from($value)->permissionRoleName() : null;
            })
            ->filter()
            ->unique()
            ->values()
            ->all();

        $this->usingPermissionTeam($buildingId, function () use ($roles): void {
            $this->syncRoles($roles);
        });
    }

    public function siteLocale(): string
    {
        return SiteLocale::sanitize($this->locale);
    }

    public function preferredLocale(): string
    {
        return SiteLocale::appLocale($this->siteLocale());
    }

    public function profileImageUrl(): ?string
    {
        if (blank($this->profile_image_path)) {
            return null;
        }

        return rtrim((string) config('filesystems.disks.public.url'), '/').'/'.ltrim((string) $this->profile_image_path, '/');
    }

    private function usingPermissionTeam(int|string|Model|null $teamId, callable $callback): mixed
    {
        $originalTeamId = getPermissionsTeamId();

        setPermissionsTeamId($teamId);
        $this->unsetRelation('roles');
        $this->unsetRelation('permissions');

        try {
            return $callback();
        } finally {
            setPermissionsTeamId($originalTeamId);
            $this->unsetRelation('roles');
            $this->unsetRelation('permissions');
        }
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'is_super_admin' => 'boolean',
            'is_active' => 'boolean',
            'password' => 'hashed',
            'notify_push' => 'boolean',
            'notify_email' => 'boolean',
            'notify_email_announcements' => 'boolean',
            'notify_email_tickets' => 'boolean',
            'last_digest_sent_at' => 'datetime',
        ];
    }
}
