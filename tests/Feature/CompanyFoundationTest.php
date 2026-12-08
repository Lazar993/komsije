<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\BuildingRole;
use App\Enums\CompanyMembershipStatus;
use App\Enums\CompanyRole;
use App\Enums\CompanyStatus;
use App\Models\Building;
use App\Models\Company;
use App\Models\CompanyMembership;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CompanyFoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_company_has_multiple_members_with_cast_roles_and_statuses(): void
    {
        $company = Company::factory()->create(['status' => CompanyStatus::Inactive]);
        $admin = CompanyMembership::factory()->create([
            'company_id' => $company->id,
            'role' => CompanyRole::Admin,
            'status' => CompanyMembershipStatus::Inactive,
        ]);
        $manager = CompanyMembership::factory()->create([
            'company_id' => $company->id,
            'role' => CompanyRole::Manager,
            'status' => CompanyMembershipStatus::Active,
        ]);

        $this->assertSame(CompanyStatus::Inactive, $company->fresh()->status);
        $this->assertSame(CompanyRole::Admin, $admin->fresh()->role);
        $this->assertSame(CompanyMembershipStatus::Inactive, $admin->fresh()->status);
        $this->assertSame(CompanyRole::Manager, $manager->fresh()->role);
        $this->assertSame(CompanyMembershipStatus::Active, $manager->fresh()->status);
        $this->assertTrue($admin->user->isActive());
        $this->assertTrue($admin->company->is($company));
        $this->assertTrue($admin->user->companyMembership->is($admin));
        $this->assertCount(2, $company->memberships);
        $this->assertEqualsCanonicalizing([$admin->user_id, $manager->user_id], $company->users->modelKeys());

        $manager->update(['status' => CompanyMembershipStatus::Inactive]);
        $this->assertTrue($manager->user->fresh()->isActive());
    }

    public function test_user_cannot_have_a_second_membership_even_if_inactive(): void
    {
        $membership = CompanyMembership::factory()->create(['status' => CompanyMembershipStatus::Inactive]);

        $this->expectException(QueryException::class);
        CompanyMembership::factory()->create(['user_id' => $membership->user_id]);
    }

    public function test_company_buildings_do_not_change_building_roles_or_independent_buildings(): void
    {
        $company = Company::factory()->create();
        $building = Building::factory()->create();
        $independent = Building::factory()->create();
        $manager = User::factory()->create();
        $tenant = User::factory()->create();
        $building->users()->attach($manager, ['role' => BuildingRole::PropertyManager->value]);
        $building->users()->attach($tenant, ['role' => BuildingRole::Tenant->value]);
        $manager->syncBuildingRole($building->id);
        $tenant->syncBuildingRole($building->id);
        CompanyMembership::factory()->create(['company_id' => $company->id, 'user_id' => $manager->id]);
        $building->company()->associate($company);
        $building->save();

        $this->assertTrue($building->fresh()->company->is($company));
        $this->assertTrue($company->buildings->contains($building));
        $this->assertNull($independent->fresh()->company);
        $this->assertEquals([$manager->id], $building->managers->modelKeys());
        $this->assertEquals([$tenant->id], $building->tenants->modelKeys());
        $this->assertSame([$building->id], $manager->managedBuildingIds());
        $this->assertTrue($manager->hasBuildingRole($building->id, BuildingRole::PropertyManager));
        $this->assertTrue($tenant->hasBuildingRole($building->id, BuildingRole::Tenant));
        $this->assertFalse($tenant->hasBuildingRole($building->id, BuildingRole::PropertyManager));
    }

    public function test_company_deletion_preserves_users_and_buildings(): void
    {
        $membership = CompanyMembership::factory()->create();
        $company = $membership->company;
        $building = Building::factory()->create();
        $building->company()->associate($company)->save();
        $trashedBuilding = Building::factory()->create();
        $trashedBuilding->company()->associate($company)->save();
        $trashedBuilding->delete();

        $company->delete();

        $this->assertDatabaseMissing('company_user', ['id' => $membership->id]);
        $this->assertDatabaseHas('users', ['id' => $membership->user_id]);
        $this->assertDatabaseHas('buildings', ['id' => $building->id, 'company_id' => null]);
        $this->assertDatabaseHas('buildings', ['id' => $trashedBuilding->id, 'company_id' => null]);
    }

    public function test_existing_mass_assignment_does_not_change_building_company(): void
    {
        $company = Company::factory()->create();
        $building = Building::factory()->create();
        $building->update(['company_id' => $company->id]);

        $this->assertNull($building->fresh()->company_id);
    }

    public function test_company_migrations_preserve_existing_records_and_roll_back(): void
    {
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());

        $companies = require database_path('migrations/2026_12_08_120000_create_companies_table.php');
        $memberships = require database_path('migrations/2026_12_08_120100_create_company_user_table.php');
        $buildings = require database_path('migrations/2026_12_08_120200_add_company_id_to_buildings_table.php');
        $buildings->down();
        $memberships->down();
        $companies->down();

        $user = User::factory()->create();
        $building = Building::factory()->create(['created_by' => $user->id]);
        $building->users()->attach($user, ['role' => BuildingRole::Tenant->value]);

        $companies->up();
        $memberships->up();
        $buildings->up();

        $this->assertNull($building->fresh()->company_id);
        $this->assertNull($user->fresh()->companyMembership);
        $this->assertTrue($user->belongsToBuilding($building->id));
        $company = Company::factory()->create();
        CompanyMembership::factory()->create(['company_id' => $company->id, 'user_id' => $user->id]);
        $building->company()->associate($company)->save();

        $buildings->down();
        $memberships->down();
        $companies->down();

        $this->assertFalse(Schema::hasColumn('buildings', 'company_id'));
        $this->assertFalse(Schema::hasTable('company_user'));
        $this->assertFalse(Schema::hasTable('companies'));
        $this->assertDatabaseHas('users', ['id' => $user->id]);
        $this->assertDatabaseHas('buildings', ['id' => $building->id, 'created_by' => $user->id]);
        $this->assertDatabaseHas('building_user', ['building_id' => $building->id, 'user_id' => $user->id]);
    }
}
