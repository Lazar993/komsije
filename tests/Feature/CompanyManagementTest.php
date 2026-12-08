<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\BuildingRole;
use App\Enums\BuildingStatus;
use App\Enums\CompanyMembershipStatus;
use App\Enums\CompanyRole;
use App\Enums\CompanyStatus;
use App\Filament\Resources\Buildings\BuildingResource;
use App\Filament\Resources\Companies\CompanyResource;
use App\Filament\Resources\Companies\Pages\CreateCompany;
use App\Filament\Resources\Companies\Pages\EditCompany;
use App\Filament\Resources\Companies\Pages\ListCompanies;
use App\Filament\Resources\Companies\Pages\ViewCompany;
use App\Filament\Resources\Companies\RelationManagers\BuildingsRelationManager;
use App\Filament\Resources\Companies\RelationManagers\MembershipsRelationManager;
use App\Filament\Resources\Users\UserResource;
use App\Models\Announcement;
use App\Models\Apartment;
use App\Models\Building;
use App\Models\BuildingIncome;
use App\Models\Company;
use App\Models\CompanyMembership;
use App\Models\FinancialDocument;
use App\Models\Poll;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Business\CompanyAdministration;
use App\Services\Business\CompanyBuildingService;
use App\Services\Business\CompanyManagementService;
use App\Services\Business\CompanyMembershipService;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

final class CompanyManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_only_active_platform_super_admins_can_access_company_pages_and_queries(): void
    {
        $company = Company::factory()->create();
        $super = User::factory()->superAdmin()->create();
        $inactiveSuper = User::factory()->superAdmin()->create(['is_active' => false]);
        $admin = CompanyMembership::factory()->create(['company_id' => $company->id, 'role' => CompanyRole::Admin])->user;
        $manager = CompanyMembership::factory()->create(['company_id' => $company->id, 'role' => CompanyRole::Manager])->user;
        $independentManager = User::factory()->create();
        $tenant = User::factory()->create();
        $standalone = Building::factory()->create();
        $standalone->users()->attach($independentManager, ['role' => BuildingRole::PropertyManager->value]);
        $standalone->users()->attach($admin, ['role' => BuildingRole::PropertyManager->value]);
        $standalone->users()->attach($manager, ['role' => BuildingRole::PropertyManager->value]);
        $standalone->users()->attach($tenant, ['role' => BuildingRole::Tenant->value]);

        $this->actingAs($super);
        $this->assertTrue(CompanyResource::canAccess());
        $this->get(CompanyResource::getUrl('index'))->assertOk();
        $this->get(CompanyResource::getUrl('create'))->assertOk();
        $this->get(CompanyResource::getUrl('view', ['record' => $company]))->assertOk();
        $this->get(CompanyResource::getUrl('edit', ['record' => $company]))->assertOk();

        foreach ([$inactiveSuper, $admin, $manager, $independentManager, $tenant] as $user) {
            $this->actingAs($user);
            $this->assertFalse(CompanyResource::canAccess());
            $this->assertFalse(CompanyResource::canCreate());
            $this->assertFalse(CompanyResource::canView($company));
            $this->assertFalse(CompanyResource::canEdit($company));
            $this->assertSame(0, CompanyResource::getEloquentQuery()->count());
        }

        $this->actingAs($admin);
        $this->get(CompanyResource::getUrl('index'))->assertForbidden();
        $this->get(CompanyResource::getUrl('create'))->assertForbidden();
        $this->get(CompanyResource::getUrl('edit', ['record' => $company]))->assertNotFound();
        $this->assertFalse(MembershipsRelationManager::canViewForRecord($company, ViewCompany::class));
        $this->assertFalse(BuildingsRelationManager::canViewForRecord($company, ViewCompany::class));
        Livewire::test(MembershipsRelationManager::class, ['ownerRecord' => $company, 'pageClass' => ViewCompany::class])->assertForbidden();
        Livewire::test(BuildingsRelationManager::class, ['ownerRecord' => $company, 'pageClass' => ViewCompany::class])->assertForbidden();
    }

    public function test_super_admin_creates_and_edits_company_with_filament_and_validates_input(): void
    {
        $super = User::factory()->superAdmin()->create();
        $building = Building::factory()->create();
        $this->actingAs($super);

        Livewire::test(CreateCompany::class)->fillForm([
            'name' => '',
            'email' => 'invalid',
        ])->call('create')->assertHasFormErrors(['name', 'email']);
        Livewire::test(CreateCompany::class)->fillForm([
            'name' => 'Portfolio One',
            'email' => 'office@example.test',
            'phone' => '123',
            'registration_number' => '00123',
            'tax_number' => '00456',
            'status' => 'inactive',
        ])->call('create')->assertHasNoFormErrors();
        $company = Company::query()->where('name', 'Portfolio One')->firstOrFail();
        $this->assertSame(CompanyStatus::Active, $company->status);
        $this->assertSame('00123', $company->registration_number);
        $this->assertNull($building->fresh()->company_id);
        $this->assertDatabaseHas('company_audit_logs', ['company_id' => $company->id, 'actor_id' => $super->id, 'action' => 'created']);

        Livewire::test(EditCompany::class, ['record' => $company->getRouteKey()])->fillForm([
            'name' => 'Portfolio Updated',
            'email' => 'updated@example.test',
            'registration_number' => '00999',
            'status' => 'inactive',
        ])->call('save')->assertHasNoFormErrors();
        $this->assertSame('Portfolio Updated', $company->fresh()->name);
        $this->assertSame('00999', $company->fresh()->registration_number);
        $this->assertSame(CompanyStatus::Active, $company->fresh()->status);
        $this->assertDatabaseHas('company_audit_logs', ['company_id' => $company->id, 'actor_id' => $super->id, 'action' => 'updated']);
        Livewire::test(ListCompanies::class)->assertCanSeeTableRecords([$company]);
    }

    public function test_membership_relation_action_creates_both_roles_without_building_assignment(): void
    {
        $super = User::factory()->superAdmin()->create();
        $company = Company::factory()->create();
        $admin = User::factory()->create();
        $manager = User::factory()->create();
        $this->actingAs($super);

        foreach ([[$admin, CompanyRole::Admin], [$manager, CompanyRole::Manager]] as [$user, $role]) {
            Livewire::test(MembershipsRelationManager::class, ['ownerRecord' => $company, 'pageClass' => ViewCompany::class])
                ->callTableAction('associateUser', data: ['user_id' => $user->id, 'role' => $role->value])
                ->assertHasNoTableActionErrors();
            $this->assertDatabaseHas('company_user', ['company_id' => $company->id, 'user_id' => $user->id, 'role' => $role->value, 'status' => 'active']);
            $this->assertDatabaseHas('company_audit_logs', ['company_id' => $company->id, 'actor_id' => $super->id, 'action' => 'membership_attached']);
            $this->assertSame([], $user->managedBuildingIds());
        }
    }

    public function test_company_and_membership_lists_show_scoped_effective_counts(): void
    {
        $super = User::factory()->superAdmin()->create();
        $company = Company::factory()->create();
        $manager = CompanyMembership::factory()->for($company)->create(['role' => CompanyRole::Manager]);
        CompanyMembership::factory()->for($company)->create(['role' => CompanyRole::Admin]);
        CompanyMembership::factory()->for($company)->create(['role' => CompanyRole::Manager, 'status' => CompanyMembershipStatus::Inactive]);
        $building = Building::factory()->for($company)->create();
        $building->users()->attach($manager->user, ['role' => BuildingRole::PropertyManager->value]);
        $deleted = Building::factory()->for($company)->create();
        $deleted->delete();
        $this->actingAs($super);

        Livewire::test(ListCompanies::class)
            ->assertTableColumnStateSet('active_managers_count', 1, $company)
            ->assertTableColumnStateSet('active_admins_count', 1, $company)
            ->assertTableColumnStateSet('buildings_count', 1, $company);
        Livewire::test(MembershipsRelationManager::class, ['ownerRecord' => $company, 'pageClass' => ViewCompany::class])
            ->assertTableColumnStateSet('effective_managed_buildings_count', 1, $manager);
        $company->update(['status' => CompanyStatus::Inactive]);
        Livewire::test(MembershipsRelationManager::class, ['ownerRecord' => $company->fresh(), 'pageClass' => ViewCompany::class])
            ->assertTableColumnStateSet('effective_managed_buildings_count', 0, $manager);
    }

    public function test_existing_resource_company_fields_are_visible_only_to_super_admins(): void
    {
        $company = Company::factory()->create(['name' => 'Distinct Company Name']);
        $membership = CompanyMembership::factory()->for($company)->create();
        $manager = $membership->user;
        $building = Building::factory()->for($company)->create();
        $building->users()->attach($manager, ['role' => BuildingRole::PropertyManager->value]);
        $tenant = User::factory()->create();
        $building->users()->attach($tenant, ['role' => BuildingRole::Tenant->value]);
        CompanyMembership::factory()->for(Company::factory()->create(['name' => 'Other Private Company']))->create(['user_id' => $tenant->id]);
        $super = User::factory()->superAdmin()->create();

        $this->actingAs($super);
        $this->get(BuildingResource::getUrl('view', ['record' => $building]))->assertOk()->assertSee('Distinct Company Name');
        $this->get(UserResource::getUrl('view', ['record' => $tenant]))->assertOk()->assertSee('Other Private Company');
        $this->actingAs($manager);
        $this->get(BuildingResource::getUrl('view', ['record' => $building]))->assertOk()->assertDontSee('Distinct Company Name');
        $this->get(UserResource::getUrl('view', ['record' => $tenant]))->assertOk()->assertDontSee('Other Private Company');
    }

    public function test_membership_revalidates_eligibility_and_foreign_building_assignments(): void
    {
        $super = User::factory()->superAdmin()->create();
        $company = Company::factory()->create();
        $other = Company::factory()->create();
        $existing = CompanyMembership::factory()->for($other)->create()->user;
        $inactive = User::factory()->create(['is_active' => false]);
        $foreignManager = User::factory()->create();
        $foreignBuilding = Building::factory()->for($other)->create();
        $foreignBuilding->users()->attach($foreignManager, ['role' => BuildingRole::PropertyManager->value]);
        $service = app(CompanyMembershipService::class);

        foreach ([$existing, $inactive, $super, $foreignManager] as $user) {
            $this->assertValidation(fn () => $service->attach($super, $company, $user->id, CompanyRole::Manager), 'user_id');
        }
        $this->assertSame(0, $company->memberships()->count());
        $this->assertSame($other->id, $existing->companyMembership()->firstOrFail()->company_id);

        $independent = Building::factory()->create();
        $user = User::factory()->create();
        $independent->users()->attach($user, ['role' => BuildingRole::PropertyManager->value]);
        $service->attach($super, $company, $user->id, CompanyRole::Admin);
        $this->assertTrue($user->isBuildingAdmin($independent->id));
    }

    public function test_forged_relation_actions_cannot_attach_ineligible_users_or_buildings(): void
    {
        $super = User::factory()->superAdmin()->create();
        $company = Company::factory()->create();
        $other = Company::factory()->create();
        $member = CompanyMembership::factory()->for($other)->create()->user;
        $foreign = Building::factory()->for($other)->create();
        $this->actingAs($super);

        Livewire::test(MembershipsRelationManager::class, ['ownerRecord' => $company, 'pageClass' => ViewCompany::class])
            ->callTableAction('associateUser', data: ['user_id' => $member->id, 'role' => 'manager'])
            ->assertHasTableActionErrors(['user_id']);
        Livewire::test(MembershipsRelationManager::class, ['ownerRecord' => $company, 'pageClass' => ViewCompany::class])
            ->callTableAction('associateUser', data: ['user_id' => $super->id, 'role' => 'admin'])
            ->assertHasTableActionErrors(['user_id']);
        $candidate = User::factory()->create();
        Livewire::test(MembershipsRelationManager::class, ['ownerRecord' => $company, 'pageClass' => ViewCompany::class])
            ->callTableAction('associateUser', data: ['user_id' => $candidate->id, 'role' => 'super_admin'])
            ->assertHasTableActionErrors(['role']);
        Livewire::test(BuildingsRelationManager::class, ['ownerRecord' => $company, 'pageClass' => ViewCompany::class])
            ->callTableAction('associateBuilding', data: ['building_id' => $foreign->id])
            ->assertHasTableActionErrors(['building_id']);
        $this->assertSame($other->id, $foreign->fresh()->company_id);
        $this->assertSame($other->id, $member->companyMembership()->firstOrFail()->company_id);
    }

    public function test_building_relation_action_preserves_assignments_data_and_writes_audit_logs(): void
    {
        $super = User::factory()->superAdmin()->create();
        $company = Company::factory()->create();
        $manager = CompanyMembership::factory()->for($company)->create()->user;
        $tenant = User::factory()->create();
        $building = Building::factory()->trial()->create();
        $building->users()->attach($manager, ['role' => BuildingRole::PropertyManager->value]);
        $building->users()->attach($tenant, ['role' => BuildingRole::Tenant->value]);
        $apartment = Apartment::factory()->create(['building_id' => $building->id]);
        $apartment->tenants()->attach($tenant);
        $ticket = Ticket::factory()->create(['building_id' => $building->id]);
        $announcement = Announcement::factory()->create(['building_id' => $building->id]);
        $poll = Poll::query()->create(['building_id' => $building->id, 'title' => 'Existing poll']);
        $income = BuildingIncome::factory()->create(['building_id' => $building->id]);
        $document = FinancialDocument::query()->create([
            'building_id' => $building->id,
            'documentable_type' => $income->getMorphClass(),
            'documentable_id' => $income->id,
            'disk' => 'local',
            'path' => 'test.pdf',
            'original_name' => 'test.pdf',
        ]);
        $snapshot = $building->only(['status', 'trial_started_at', 'trial_ends_at', 'subscription_started_at', 'subscription_ends_at']);
        $this->actingAs($super);

        Livewire::test(BuildingsRelationManager::class, ['ownerRecord' => $company, 'pageClass' => ViewCompany::class])
            ->callTableAction('associateBuilding', data: ['building_id' => $building->id])
            ->assertHasNoTableActionErrors();
        $this->assertSame($company->id, $building->fresh()->company_id);
        $this->assertEquals($snapshot, $building->fresh()->only(array_keys($snapshot)));
        $this->assertTrue($manager->isBuildingAdmin($building->id));
        $this->assertTrue($tenant->belongsToBuilding($building->id));
        $this->assertTrue($apartment->tenants()->whereKey($tenant->id)->exists());
        $this->assertDatabaseHas('tickets', ['id' => $ticket->id, 'building_id' => $building->id]);
        $this->assertDatabaseHas('announcements', ['id' => $announcement->id, 'building_id' => $building->id]);
        $this->assertDatabaseHas('polls', ['id' => $poll->id, 'building_id' => $building->id]);
        $this->assertDatabaseHas('building_incomes', ['id' => $income->id, 'building_id' => $building->id]);
        $this->assertDatabaseHas('financial_documents', ['id' => $document->id, 'building_id' => $building->id, 'documentable_id' => $income->id]);
        $log = $building->auditLogs()->where('action', 'company_associated')->firstOrFail();
        $this->assertSame($super->id, $log->actor_id);
        $this->assertEquals(['previous_company_id' => null, 'new_company_id' => $company->id], $log->meta);
        $this->assertNotNull($log->created_at);
        $this->assertDatabaseHas('company_audit_logs', ['company_id' => $company->id, 'actor_id' => $super->id, 'action' => 'building_attached']);
    }

    public function test_building_association_rejects_conflicts_without_partial_changes(): void
    {
        $super = User::factory()->superAdmin()->create();
        $company = Company::factory()->create();
        $other = Company::factory()->create();
        $foreign = Building::factory()->for($other)->create();
        $archived = Building::factory()->create(['status' => BuildingStatus::Archived]);
        $deleted = Building::factory()->create();
        $deleted->delete();
        $incompatible = Building::factory()->create();
        $manager = User::factory()->create();
        $incompatible->users()->attach($manager, ['role' => BuildingRole::PropertyManager->value]);
        $inactiveMember = CompanyMembership::factory()->for($company)->create(['status' => CompanyMembershipStatus::Inactive]);
        $inactiveManaged = Building::factory()->create();
        $inactiveManaged->users()->attach($inactiveMember->user, ['role' => BuildingRole::PropertyManager->value]);
        $service = app(CompanyBuildingService::class);
        foreach ([$foreign, $archived, $deleted, $incompatible, $inactiveManaged] as $building) {
            $this->assertValidation(fn () => $service->attach($super, $company, $building->id), 'building_id');
        }
        $this->assertNull($incompatible->fresh()->company_id);
        $this->assertDatabaseHas('building_user', ['building_id' => $incompatible->id, 'user_id' => $manager->id, 'role' => 'admin']);
        $this->assertDatabaseMissing('building_audit_logs', ['building_id' => $incompatible->id, 'action' => 'company_associated']);
        $this->assertDatabaseMissing('company_audit_logs', ['company_id' => $company->id, 'action' => 'building_attached']);
        $empty = Building::factory()->create();
        $service->attach($super, $company, $empty->id);
        $this->assertSame($company->id, $empty->fresh()->company_id);
        $company->update(['status' => CompanyStatus::Inactive]);
        $this->assertValidation(fn () => $service->attach($super, $company, Building::factory()->create()->id), 'building_id');
    }

    public function test_company_lifecycle_actions_suspend_and_restore_access_without_changing_assignments(): void
    {
        $super = User::factory()->superAdmin()->create();
        $company = Company::factory()->create();
        $membership = CompanyMembership::factory()->for($company)->create(['role' => CompanyRole::Admin]);
        $user = $membership->user;
        $building = Building::factory()->for($company)->trial()->create();
        $standalone = Building::factory()->create();
        $building->users()->attach($user, ['role' => BuildingRole::PropertyManager->value]);
        $building->users()->attach($user, ['role' => BuildingRole::Tenant->value]);
        $standalone->users()->attach($user, ['role' => BuildingRole::PropertyManager->value]);
        $status = $building->status;
        $trialEnds = $building->trial_ends_at;
        $this->actingAs($super);
        $this->assertTrue($user->isBuildingAdmin($building->id));
        Livewire::test(ViewCompany::class, ['record' => $company->id])->callAction('deactivateCompany');
        $this->assertSame(CompanyStatus::Inactive, $company->fresh()->status);
        $this->assertFalse($user->isCompanyAdmin());
        $this->assertFalse($user->isBuildingAdmin($building->id));
        $this->assertTrue($user->belongsToBuilding($building->id));
        $this->assertTrue($user->isBuildingAdmin($standalone->id));
        $this->assertTrue($user->fresh()->isActive());
        $this->assertSame(CompanyMembershipStatus::Active, $membership->fresh()->status);
        $this->assertSame($status, $building->fresh()->status);
        $this->assertEquals($trialEnds, $building->fresh()->trial_ends_at);
        Livewire::test(ViewCompany::class, ['record' => $company->id])->callAction('reactivateCompany');
        $this->assertTrue($user->isCompanyAdmin());
        $this->assertTrue($user->isBuildingAdmin($building->id));
        $this->assertDatabaseHas('company_audit_logs', ['company_id' => $company->id, 'actor_id' => $super->id, 'action' => 'deactivated']);
        $this->assertDatabaseHas('company_audit_logs', ['company_id' => $company->id, 'actor_id' => $super->id, 'action' => 'reactivated']);
        $this->assertFalse(Gate::forUser($super)->allows('delete', $company));
        $this->assertFalse(Gate::forUser($super)->allows('delete', $membership));
    }

    public function test_direct_service_mutations_reject_non_super_and_inactive_super_admins(): void
    {
        $company = Company::factory()->create();
        $user = User::factory()->create();
        $building = Building::factory()->create();
        $admin = CompanyMembership::factory()->for($company)->create(['role' => CompanyRole::Admin])->user;
        $inactiveSuper = User::factory()->superAdmin()->create(['is_active' => false]);

        foreach ([$admin, $inactiveSuper] as $actor) {
            foreach ([
                fn () => app(CompanyManagementService::class)->create($actor, ['name' => 'forged']),
                fn () => app(CompanyManagementService::class)->update($actor, $company, ['name' => 'forged']),
                fn () => app(CompanyManagementService::class)->setStatus($actor, $company, CompanyStatus::Inactive),
                fn () => app(CompanyMembershipService::class)->attach($actor, $company, $user->id, CompanyRole::Manager),
                fn () => app(CompanyBuildingService::class)->attach($actor, $company, $building->id),
                fn () => app(CompanyAdministration::class)->audit($company, $actor, 'forged'),
            ] as $call) {
                try {
                    $call();
                    $this->fail('Unauthorized company mutation was accepted.');
                } catch (AuthorizationException) {
                    $this->assertTrue(true);
                }
            }
        }
        $this->assertNull($building->fresh()->company_id);
        $this->assertDatabaseMissing('company_audit_logs', ['company_id' => $company->id]);
    }

    public function test_company_audit_preserves_the_company_identifier_if_deleted_outside_application_authorization(): void
    {
        $super = User::factory()->superAdmin()->create();
        $company = app(CompanyManagementService::class)->create($super, ['name' => 'Audit fixture']);
        $companyId = $company->id;

        $company->delete();

        $this->assertDatabaseHas('company_audit_logs', ['company_id' => $companyId, 'actor_id' => $super->id, 'action' => 'created']);
    }

    private function assertValidation(callable $call, string $field): void
    {
        try {
            $call();
            $this->fail('Expected validation failure.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($field, $exception->errors());
        }
    }
}
