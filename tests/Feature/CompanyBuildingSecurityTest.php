<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\BuildingRole;
use App\Enums\CompanyMembershipStatus;
use App\Enums\CompanyStatus;
use App\Enums\IncomeCategory;
use App\Enums\TicketVisibility;
use App\Filament\Resources\Finances\IncomeResource\Pages\CreateIncome;
use App\Filament\Resources\Tickets\TicketResource;
use App\Models\Announcement;
use App\Models\Building;
use App\Models\BuildingIncome;
use App\Models\Company;
use App\Models\CompanyMembership;
use App\Models\FinancialDocument;
use App\Models\Ticket;
use App\Models\TicketAttachment;
use App\Models\User;
use App\Notifications\TicketCreatedNotification;
use App\Services\DashboardService;
use App\Services\NotificationFeedService;
use App\Services\TicketService;
use Filament\Facades\Filament;
use Filament\Panel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

final class CompanyBuildingSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_revoked_manager_keeps_tenant_and_standalone_roles_without_private_management_access(): void
    {
        $company = Company::factory()->create();
        $membership = CompanyMembership::factory()->create(['company_id' => $company->id]);
        $user = $membership->user;
        $building = Building::factory()->for($company)->active()->create();
        $standalone = Building::factory()->active()->create();
        $building->users()->attach($user, ['role' => BuildingRole::PropertyManager->value]);
        $building->users()->attach($user, ['role' => BuildingRole::Tenant->value]);
        $standalone->users()->attach($user, ['role' => BuildingRole::PropertyManager->value]);
        $user->syncBuildingRole($building->id);
        $user->syncBuildingRole($standalone->id);
        $ticket = Ticket::factory()->create([
            'building_id' => $building->id,
            'assigned_to' => $user->id,
            'visibility' => TicketVisibility::Private,
        ]);
        $snapshot = DB::table('building_user')->where('user_id', $user->id)->orderBy('id')->get()->toArray();
        $roles = DB::table('model_has_roles')->where('model_id', $user->id)->orderBy('building_id')->get()->toArray();

        $this->assertTrue($user->isBuildingAdmin($building->id));
        $this->assertTrue(Gate::forUser($user)->allows('view', $ticket));
        $membership->update(['status' => CompanyMembershipStatus::Inactive]);

        $this->assertFalse($user->isBuildingAdmin($building->id));
        $this->assertFalse($user->hasBuildingRole($building->id, BuildingRole::PropertyManager));
        $this->assertFalse($user->hasRoleInBuilding('admin', $building->id));
        $this->assertTrue($user->hasBuildingRole($building->id, BuildingRole::Tenant));
        $this->assertTrue($user->belongsToBuilding($building->id));
        $this->assertTrue($user->isBuildingAdmin($standalone->id));
        $this->assertSame([$standalone->id], $user->managedBuildingIds());
        $this->assertTrue($user->canAccessPanel(Panel::make()->id('admin')));
        $this->assertFalse(Gate::forUser($user)->allows('view', $ticket));
        $this->assertFalse(Gate::forUser($user)->allows('comment', $ticket));
        $this->actingAs($user);
        $this->assertNotContains($ticket->id, TicketResource::getEloquentQuery()->pluck('id')->all());
        $this->assertEquals($snapshot, DB::table('building_user')->where('user_id', $user->id)->orderBy('id')->get()->toArray());
        $this->assertEquals($roles, DB::table('model_has_roles')->where('model_id', $user->id)->orderBy('building_id')->get()->toArray());
        $this->assertDatabaseHas('company_user', ['id' => $membership->id, 'status' => 'inactive']);
    }

    public function test_inactive_company_or_removed_membership_denies_company_building_management(): void
    {
        $membership = CompanyMembership::factory()->create();
        $user = $membership->user;
        $company = $membership->company;
        $building = Building::factory()->for($company)->create();
        $building->users()->attach($user, ['role' => BuildingRole::PropertyManager->value]);
        $this->assertTrue($user->isBuildingAdmin($building->id));
        $company->update(['status' => CompanyStatus::Inactive]);
        $this->assertFalse($user->belongsToBuilding($building->id));
        $this->assertFalse($user->isBuildingAdmin($building->id));
        $company->update(['status' => CompanyStatus::Active]);
        $membership->delete();
        $this->assertFalse($user->isBuildingAdmin($building->id));
        $this->assertFalse($user->belongsToBuilding($building->id));
    }

    public function test_stale_spatie_role_does_not_replace_a_company_building_assignment(): void
    {
        $membership = CompanyMembership::factory()->create();
        $user = $membership->user;
        $building = Building::factory()->for($membership->company)->create();
        $building->users()->attach($user, ['role' => BuildingRole::PropertyManager->value]);
        $user->syncBuildingRole($building->id);
        $building->users()->detach($user);

        $this->assertDatabaseHas('model_has_roles', ['building_id' => $building->id, 'model_id' => $user->id]);
        $this->assertFalse($user->isBuildingAdmin($building->id));
        $this->assertFalse($user->hasRoleInBuilding('admin', $building->id));
    }

    public function test_tenant_api_lists_only_visible_tickets_and_denies_stale_assignee(): void
    {
        $membership = CompanyMembership::factory()->create(['status' => CompanyMembershipStatus::Inactive]);
        $user = $membership->user;
        $building = Building::factory()->for($membership->company)->create();
        $building->users()->attach($user, ['role' => BuildingRole::PropertyManager->value]);
        $building->users()->attach($user, ['role' => BuildingRole::Tenant->value]);
        $private = Ticket::factory()->create(['building_id' => $building->id, 'assigned_to' => $user->id, 'visibility' => TicketVisibility::Private]);
        $public = Ticket::factory()->create(['building_id' => $building->id, 'visibility' => TicketVisibility::Public]);
        $own = Ticket::factory()->create(['building_id' => $building->id, 'reported_by' => $user->id, 'visibility' => TicketVisibility::Private]);
        Sanctum::actingAs($user);

        $response = $this->getJson('/api/tickets?building_id='.$building->id)->assertOk();
        $this->assertEqualsCanonicalizing([$public->id, $own->id], array_column($response->json('data'), 'id'));
        $this->getJson('/api/tickets/'.$private->id.'?building_id='.$building->id)->assertForbidden();
        $this->postJson('/api/tickets/'.$private->id.'/comments?building_id='.$building->id, ['body' => 'No'])->assertForbidden();
    }

    public function test_private_documents_and_cached_dashboard_are_not_exposed_after_revocation(): void
    {
        Storage::fake('local');
        $membership = CompanyMembership::factory()->create();
        $user = $membership->user;
        $building = Building::factory()->for($membership->company)->active()->create();
        $building->users()->attach($user, ['role' => BuildingRole::PropertyManager->value]);
        $building->users()->attach($user, ['role' => BuildingRole::Tenant->value]);
        $ticket = Ticket::factory()->create(['building_id' => $building->id, 'title' => 'Private secret', 'visibility' => TicketVisibility::Private]);
        $income = BuildingIncome::factory()->create(['building_id' => $building->id]);
        $document = FinancialDocument::query()->create([
            'building_id' => $building->id, 'documentable_type' => $income->getMorphClass(), 'documentable_id' => $income->id,
            'disk' => 'local', 'path' => 'private.pdf', 'original_name' => 'private.pdf',
        ]);
        Storage::disk('local')->put('private.pdf', 'private');
        $this->assertTrue(Gate::forUser($user)->allows('view', $ticket));
        $this->assertSame(1, app(DashboardService::class)->getForUser($user, $building)['total_tickets']);
        $membership->update(['status' => CompanyMembershipStatus::Inactive]);
        $this->assertSame(0, app(DashboardService::class)->getForUser($user, $building)['total_tickets']);
        $this->actingAs($user)->get(route('finances.documents.download', $document))->assertForbidden();
    }

    public function test_direct_foreign_building_access_is_denied(): void
    {
        $membership = CompanyMembership::factory()->create();
        $user = $membership->user;
        $own = Building::factory()->for($membership->company)->active()->create();
        $foreign = Building::factory()->for(Company::factory())->active()->create();
        $own->users()->attach($user, ['role' => BuildingRole::PropertyManager->value]);
        $foreign->users()->attach($user, ['role' => BuildingRole::PropertyManager->value]);
        Sanctum::actingAs($user);
        $this->getJson('/api/buildings/'.$foreign->id)->assertForbidden();
        $this->getJson('/api/tickets?building_id='.$foreign->id)->assertForbidden();
    }

    public function test_forged_admin_creation_for_a_foreign_company_is_denied(): void
    {
        $membership = CompanyMembership::factory()->create();
        $user = $membership->user;
        $own = Building::factory()->for($membership->company)->active()->create();
        $foreign = Building::factory()->for(Company::factory())->active()->create();
        $own->users()->attach($user, ['role' => BuildingRole::PropertyManager->value]);
        $foreign->users()->attach($user, ['role' => BuildingRole::PropertyManager->value]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($user);
        Livewire::test(CreateIncome::class)->fillForm([
            'building_id' => $foreign->id, 'date' => '2026-09-01', 'amount' => 100,
            'category' => IncomeCategory::RegularMaintenance->value, 'description' => 'forged',
        ])->call('create')->assertHasFormErrors(['building_id']);
        $this->assertDatabaseMissing('building_incomes', ['building_id' => $foreign->id, 'description' => 'forged']);
    }

    public function test_company_building_lifecycle_still_blocks_manager_writes(): void
    {
        $membership = CompanyMembership::factory()->create();
        $user = $membership->user;
        $building = Building::factory()->for($membership->company)->suspended()->create();
        $building->users()->attach($user, ['role' => BuildingRole::PropertyManager->value]);
        $ticket = Ticket::factory()->create(['building_id' => $building->id]);
        $this->assertTrue($user->isBuildingAdmin($building->id));
        $this->assertTrue(Gate::forUser($user)->allows('view', $ticket));
        $this->assertFalse(Gate::forUser($user)->allows('update', $ticket));
    }

    public function test_ticket_attachment_downloads_and_migration_are_authorized(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $membership = CompanyMembership::factory()->create();
        $manager = $membership->user;
        $building = Building::factory()->for($membership->company)->create();
        $building->users()->attach($manager, ['role' => BuildingRole::PropertyManager->value]);
        $ticket = Ticket::factory()->create(['building_id' => $building->id, 'visibility' => TicketVisibility::Private]);
        $path = 'tickets/'.$ticket->id.'/photo.jpg';
        Storage::disk('public')->put($path, 'photo');
        $attachment = TicketAttachment::query()->create(['ticket_id' => $ticket->id, 'disk' => 'public', 'path' => $path, 'original_name' => 'photo.jpg', 'mime_type' => 'image/jpeg']);

        $this->artisan('tickets:secure-attachments')->assertSuccessful();
        $this->assertSame('local', $attachment->fresh()->disk);
        Storage::disk('local')->assertExists($path);
        Storage::disk('public')->assertExists($path);
        $this->artisan('tickets:secure-attachments --remove-public')->assertSuccessful();
        Storage::disk('public')->assertMissing($path);

        $this->actingAs($manager)->withSession(['current_building_id' => $building->id])
            ->get(route('portal.tickets.attachments.download', [$ticket, $attachment]))->assertOk();
        Sanctum::actingAs($manager);
        $this->getJson(route('api.tickets.attachments.download', [$ticket, $attachment]))->assertOk();
        $response = $this->getJson('/api/tickets/'.$ticket->id.'?building_id='.$building->id)->assertOk();
        $this->assertSame(route('api.tickets.attachments.download', [$ticket, $attachment]), $response->json('data.attachments.0.url'));
        $building->users()->attach($manager, ['role' => BuildingRole::Tenant->value]);
        $membership->update(['status' => CompanyMembershipStatus::Inactive]);
        $this->getJson(route('api.tickets.attachments.download', [$ticket, $attachment]))->assertForbidden();
        $this->actingAs($manager)->withSession(['current_building_id' => $building->id])
            ->get(route('portal.tickets.attachments.download', [$ticket, $attachment]))->assertForbidden();
    }

    public function test_new_ticket_attachments_are_private(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        Notification::fake();
        $building = Building::factory()->create();
        $user = User::factory()->create();
        $building->users()->attach($user, ['role' => BuildingRole::Tenant->value]);
        $ticket = app(TicketService::class)->create($building, $user, [
            'title' => 'Ticket',
            'description' => 'Description',
            'priority' => 'medium',
            'attachments' => [UploadedFile::fake()->create('document.pdf', 1, 'application/pdf')],
        ]);
        $attachment = $ticket->attachments->sole();
        $this->assertSame('local', $attachment->disk);
        Storage::disk('local')->assertExists($attachment->path);
        Storage::disk('public')->assertMissing($attachment->path);
    }

    public function test_queued_ticket_delivery_and_existing_notifications_recheck_access(): void
    {
        $membership = CompanyMembership::factory()->create();
        $user = $membership->user;
        $building = Building::factory()->for($membership->company)->create();
        $building->users()->attach($user, ['role' => BuildingRole::PropertyManager->value]);
        $building->users()->attach($user, ['role' => BuildingRole::Tenant->value]);
        $ticket = Ticket::factory()->create(['building_id' => $building->id, 'visibility' => TicketVisibility::Private]);
        $notification = new TicketCreatedNotification($ticket);
        Notification::sendNow($user, $notification, ['database']);
        $this->assertCount(1, app(NotificationFeedService::class)->feed($user, $building)['items']);
        $membership->update(['status' => CompanyMembershipStatus::Inactive]);
        Notification::sendNow($user, $notification, ['database']);
        $this->assertSame(1, $user->notifications()->count());
        $this->assertCount(0, app(NotificationFeedService::class)->feed($user, $building)['items']);
    }

    public function test_digest_does_not_send_company_building_content_after_revocation(): void
    {
        Notification::fake();
        $membership = CompanyMembership::factory()->create();
        $user = $membership->user;
        $user->update(['notify_digest' => 'daily']);
        $building = Building::factory()->for($membership->company)->create();
        $building->users()->attach($user, ['role' => BuildingRole::PropertyManager->value]);
        Announcement::factory()->create(['building_id' => $building->id, 'published_at' => now()]);

        $membership->update(['status' => CompanyMembershipStatus::Inactive]);
        $this->artisan('notifications:send-digest --frequency=daily')->expectsOutput('Digest (daily) processed. Sent: 0.')->assertSuccessful();
        $membership->update(['status' => CompanyMembershipStatus::Active]);
        $this->artisan('notifications:send-digest --frequency=daily')->expectsOutput('Digest (daily) processed. Sent: 1.')->assertSuccessful();
    }

    public function test_attachment_migration_does_not_remove_mismatched_copies(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $ticket = Ticket::factory()->create();
        $path = 'tickets/'.$ticket->id.'/photo.jpg';
        Storage::disk('public')->put($path, 'original');
        Storage::disk('local')->put($path, 'different');
        $attachment = TicketAttachment::query()->create(['ticket_id' => $ticket->id, 'disk' => 'public', 'path' => $path, 'original_name' => 'photo.jpg']);

        try {
            $this->artisan('tickets:secure-attachments --remove-public')->run();
            $this->fail('A conflicting private copy must not be accepted.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('verification failed', $exception->getMessage());
        }

        $this->assertSame('public', $attachment->fresh()->disk);
        $this->assertSame('original', Storage::disk('public')->get($path));
        $this->assertSame('different', Storage::disk('local')->get($path));
    }
}
