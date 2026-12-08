<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\Announcement;
use App\Models\Apartment;
use App\Models\Building;
use App\Models\BuildingExpense;
use App\Models\BuildingIncome;
use App\Models\BuildingJoinRequest;
use App\Models\Company;
use App\Models\CompanyMembership;
use App\Models\NeighborBoardPost;
use App\Models\Poll;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Vendor;
use App\Policies\AnnouncementPolicy;
use App\Policies\ApartmentPolicy;
use App\Policies\BuildingExpensePolicy;
use App\Policies\BuildingIncomePolicy;
use App\Policies\BuildingJoinRequestPolicy;
use App\Policies\BuildingPolicy;
use App\Policies\CompanyMembershipPolicy;
use App\Policies\CompanyPolicy;
use App\Policies\NeighborBoardPostPolicy;
use App\Policies\PollPolicy;
use App\Policies\TicketPolicy;
use App\Policies\UserPolicy;
use App\Policies\VendorPolicy;
use Illuminate\Contracts\Auth\Access\Gate as GateContract;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

final class AuthServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->callAfterResolving(GateContract::class, static function (GateContract $gate): void {
            $gate->before(static function ($user, string $ability, array $arguments): ?bool {
                $subject = $arguments[0] ?? null;
                $companySubject = $subject instanceof Company || $subject instanceof CompanyMembership
                    || in_array($subject, [Company::class, CompanyMembership::class], true);

                if ($companySubject && (! $user->isActive() || in_array($ability, ['delete', 'deleteAny', 'forceDelete', 'forceDeleteAny'], true))) {
                    return false;
                }

                return $user->isSuperAdmin() ? true : null;
            });
        });
    }

    public function boot(): void
    {
        Gate::policy(Building::class, BuildingPolicy::class);
        Gate::policy(Company::class, CompanyPolicy::class);
        Gate::policy(CompanyMembership::class, CompanyMembershipPolicy::class);
        Gate::policy(BuildingJoinRequest::class, BuildingJoinRequestPolicy::class);
        Gate::policy(Apartment::class, ApartmentPolicy::class);
        Gate::policy(Ticket::class, TicketPolicy::class);
        Gate::policy(Announcement::class, AnnouncementPolicy::class);
        Gate::policy(NeighborBoardPost::class, NeighborBoardPostPolicy::class);
        Gate::policy(Poll::class, PollPolicy::class);
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(Vendor::class, VendorPolicy::class);
        Gate::policy(BuildingIncome::class, BuildingIncomePolicy::class);
        Gate::policy(BuildingExpense::class, BuildingExpensePolicy::class);
    }
}
