<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\CompanyMembershipStatus;
use App\Enums\CompanyRole;
use App\Enums\CompanyStatus;
use App\Models\Building;
use App\Models\Company;
use App\Models\CompanyMembership;
use App\Models\User;
use App\Services\Business\CompanyAccessService;
use Filament\Panel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

final class CompanyAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_policies_and_scoped_queries_isolate_companies(): void
    {
        $company = Company::factory()->create();
        $other = Company::factory()->create();
        $adminMembership = CompanyMembership::factory()->create(['company_id' => $company->id, 'role' => CompanyRole::Admin]);
        $managerMembership = CompanyMembership::factory()->create(['company_id' => $company->id, 'role' => CompanyRole::Manager]);
        $foreignMembership = CompanyMembership::factory()->create(['company_id' => $other->id]);
        $admin = $adminMembership->user;
        $manager = $managerMembership->user;
        $own = Building::factory()->for($company)->create();
        $foreign = Building::factory()->for($other)->create();
        $independent = Building::factory()->create();
        $access = app(CompanyAccessService::class);

        $this->assertTrue(Gate::forUser($admin)->allows('view', $company));
        $this->assertTrue(Gate::forUser($admin)->allows('update', $company));
        $this->assertTrue(Gate::forUser($admin)->allows('manageMembers', $company));
        $this->assertFalse(Gate::forUser($admin)->allows('view', $other));
        $this->assertFalse(Gate::forUser($admin)->allows('create', Company::class));
        $this->assertFalse(Gate::forUser($admin)->allows('delete', $company));
        $this->assertFalse(Gate::forUser($manager)->allows('view', $company));
        $this->assertFalse(Gate::forUser(User::factory()->create())->allows('view', $company));
        $this->assertTrue(Gate::forUser($admin)->allows('view', $managerMembership));
        $this->assertFalse(Gate::forUser($admin)->allows('view', $foreignMembership));
        $this->assertTrue(Gate::forUser($admin)->allows('create', [CompanyMembership::class, $company, CompanyRole::Manager]));
        $this->assertFalse(Gate::forUser($admin)->allows('create', [CompanyMembership::class, $company, CompanyRole::Admin]));
        $this->assertFalse(Gate::forUser($manager)->allows('create', [CompanyMembership::class, $company, CompanyRole::Manager]));
        $this->assertTrue(Gate::forUser($admin)->allows('update', [$managerMembership, CompanyRole::Manager]));
        $this->assertFalse(Gate::forUser($admin)->allows('update', [$managerMembership, CompanyRole::Admin]));
        $this->assertFalse(Gate::forUser($admin)->allows('update', [$adminMembership, CompanyRole::Manager]));
        $this->assertFalse(Gate::forUser($admin)->allows('delete', $managerMembership));
        $this->assertTrue($access->canAccessPortfolioBuilding($admin, $company, $own));
        $this->assertFalse($access->canAccessPortfolioBuilding($admin, $company, $foreign));
        $this->assertFalse($admin->isBuildingAdmin($own->id));
        $this->assertSame([$own->id], $access->buildings($admin, $company)->pluck('id')->all());
        $this->assertEqualsCanonicalizing([$adminMembership->id, $managerMembership->id], $access->memberships($admin, $company)->pluck('id')->all());
        $this->assertSame(0, $access->buildings($admin, null)->count());
        $this->assertSame(0, $access->memberships($admin, $other)->count());
        $this->assertSame(0, $access->buildings($manager, $company)->count());
        $this->assertNotContains($independent->id, $access->buildings($admin, $company)->pluck('id')->all());
        $super = User::factory()->superAdmin()->create();
        $this->assertSame([$own->id], $access->buildings($super, $company)->pluck('id')->all());
        $this->assertSame(0, $access->buildings($super, null)->count());
        $this->assertTrue(Gate::forUser($super)->allows('create', Company::class));
    }

    public function test_business_panel_and_effective_membership_require_active_account_membership_and_company(): void
    {
        $company = Company::factory()->create();
        $membership = CompanyMembership::factory()->create(['company_id' => $company->id, 'role' => CompanyRole::Admin]);
        $admin = $membership->user;
        $manager = CompanyMembership::factory()->create(['company_id' => $company->id, 'role' => CompanyRole::Manager])->user;
        $super = User::factory()->superAdmin()->create();
        $business = Panel::make()->id('business');
        $unknown = Panel::make()->id('unknown');

        $this->assertTrue($admin->canAccessPanel($business));
        $this->assertFalse($manager->canAccessPanel($business));
        $this->assertFalse(User::factory()->create()->canAccessPanel($business));
        $this->assertTrue($super->canAccessPanel($business));
        $this->assertFalse($super->canAccessPanel($unknown));
        $membership->update(['status' => CompanyMembershipStatus::Inactive]);
        $this->assertFalse($admin->canAccessPanel($business));
        $this->assertFalse(Gate::forUser($admin)->allows('view', $company));
        $membership->update(['status' => CompanyMembershipStatus::Active]);
        $company->update(['status' => CompanyStatus::Inactive]);
        $this->assertFalse($admin->canAccessPanel($business));
        $this->assertFalse(Gate::forUser($admin)->allows('view', $company));
        $this->assertTrue(Gate::forUser($super)->allows('view', $company));
        $company->update(['status' => CompanyStatus::Active]);
        $admin->update(['is_active' => false]);
        $super->update(['is_active' => false]);
        $this->assertFalse($admin->canAccessPanel($business));
        $this->assertFalse($super->canAccessPanel($business));
        $this->assertFalse(Gate::forUser($super)->allows('view', $company));
    }
}
