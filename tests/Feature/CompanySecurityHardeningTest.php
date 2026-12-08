<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\BuildingRole;
use App\Enums\CompanyMembershipStatus;
use App\Enums\TicketVisibility;
use App\Models\Announcement;
use App\Models\Building;
use App\Models\Company;
use App\Models\CompanyMembership;
use App\Models\NeighborBoardPost;
use App\Models\Poll;
use App\Models\Ticket;
use App\Models\TicketAttachment;
use App\Models\User;
use App\Notifications\AnnouncementPublishedNotification;
use App\Notifications\NeighborBoardPostCreatedNotification;
use App\Notifications\PollCreatedNotification;
use App\Notifications\TicketCreatedNotification;
use App\Services\Business\BuildingAccessService;
use App\Services\NotificationFeedService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

final class CompanySecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_management_restrictions_and_actual_assignments_are_distinct(): void
    {
        $membership = CompanyMembership::factory()->create();
        $user = $membership->user;
        $companyBuilding = Building::factory()->for($membership->company)->create();
        $standalone = Building::factory()->create();
        $foreign = Building::factory()->for(Company::factory())->create();
        $standalone->users()->attach($user, ['role' => BuildingRole::Tenant->value]);
        $access = app(BuildingAccessService::class);

        $this->assertTrue($access->passesCompanyManagementRestriction($user, $standalone->id));
        $this->assertTrue($access->passesCompanyManagementRestriction($user, $companyBuilding->id));
        $this->assertFalse($access->passesCompanyManagementRestriction($user, $foreign->id));
        $this->assertFalse($access->canManageBuilding($user, $standalone->id));
        $this->assertFalse($access->canManageBuilding($user, $companyBuilding->id));
        $this->assertSame([], $access->managedBuildingsQuery($user)->pluck('id')->all());

        $companyBuilding->users()->attach($user, ['role' => BuildingRole::PropertyManager->value]);
        $standalone->users()->attach($user, ['role' => BuildingRole::PropertyManager->value]);
        $foreign->users()->attach($user, ['role' => BuildingRole::PropertyManager->value]);
        $this->assertEqualsCanonicalizing([$standalone->id, $companyBuilding->id], $user->managedBuildingIds());
        $membership->update(['status' => CompanyMembershipStatus::Inactive]);
        $this->assertFalse($access->canManageBuilding($user, $companyBuilding->id));
        $this->assertTrue($access->canManageBuilding($user, $standalone->id));
        $this->assertTrue($user->belongsToBuilding($standalone->id));
        $super = User::factory()->superAdmin()->create();
        $this->assertTrue($access->canManageBuilding($super, $foreign->id));
        $this->assertEqualsCanonicalizing([$standalone->id, $companyBuilding->id, $foreign->id], $access->managedBuildingsQuery($super)->pluck('id')->all());
    }

    public function test_stale_standalone_spatie_role_does_not_replace_manager_assignment(): void
    {
        $user = User::factory()->create();
        $building = Building::factory()->create();
        $building->users()->attach($user, ['role' => BuildingRole::PropertyManager->value]);
        $user->syncBuildingRole($building->id);
        $building->users()->detach($user);

        $this->assertDatabaseHas('model_has_roles', ['building_id' => $building->id, 'model_id' => $user->id]);
        $this->assertFalse($user->isBuildingAdmin($building->id));
        $this->assertFalse($user->hasRoleInBuilding('admin', $building->id));
    }

    public function test_company_and_membership_deletion_is_denied_before_super_admin_and_spatie_bypasses(): void
    {
        $membership = CompanyMembership::factory()->create();
        $company = $membership->company;
        $super = User::factory()->superAdmin()->create();
        $user = $membership->user;
        $building = Building::factory()->create();
        setPermissionsTeamId($building->id);
        Permission::findOrCreate('delete', 'web');
        $user->givePermissionTo('delete');
        $this->assertTrue($user->checkPermissionTo('delete'));

        foreach ([$super, $user] as $actor) {
            foreach ([$company, $membership, Company::class, CompanyMembership::class] as $subject) {
                foreach (['delete', 'forceDelete', 'deleteAny', 'forceDeleteAny'] as $ability) {
                    $this->assertFalse(Gate::forUser($actor)->allows($ability, $subject), $ability.' '.(is_string($subject) ? $subject : $subject::class));
                }
            }
        }

        $this->assertTrue(Gate::forUser($super)->allows('delete', $building));
    }

    public function test_company_feed_fails_closed_for_manager_only_and_unknown_types_but_preserves_tenant_notifications(): void
    {
        $membership = CompanyMembership::factory()->create();
        $user = $membership->user;
        $building = Building::factory()->for($membership->company)->create();
        $building->users()->attach($user, ['role' => BuildingRole::Tenant->value]);
        $announcement = Announcement::factory()->create(['building_id' => $building->id, 'author_id' => $user->id, 'published_at' => now()]);
        $ticket = Ticket::factory()->create(['building_id' => $building->id, 'visibility' => TicketVisibility::Public]);
        $post = NeighborBoardPost::factory()->create(['building_id' => $building->id]);
        $poll = Poll::query()->create(['building_id' => $building->id, 'title' => 'Poll']);
        $entries = [
            ['type' => 'announcement_created', 'announcement_id' => $announcement->id],
            ['type' => 'ticket_created', 'ticket_id' => $ticket->id],
            ['type' => 'ticket_created', 'ticket_id' => 999999],
            ['type' => 'unknown_company_type'],
            ['type' => 'announcement_published', 'announcement_id' => $announcement->id],
            ['type' => 'public_ticket_created', 'ticket_id' => $ticket->id],
            ['type' => 'neighbor_board_post_created', 'post_id' => $post->id],
            ['type' => 'poll_created', 'poll_id' => $poll->id],
        ];
        foreach ($entries as $entry) {
            $user->notifications()->create([
                'id' => (string) Str::uuid(),
                'type' => 'test',
                'data' => $entry + ['building_id' => $building->id, 'title' => $entry['type']],
            ]);
        }

        config()->set('notifications.per_page', 20);
        $feed = app(NotificationFeedService::class)->feed($user, $building);
        $this->assertEqualsCanonicalizing(
            ['announcement_published', 'public_ticket_created', 'neighbor_board_post_created', 'poll_created'],
            $feed['items']->pluck('type')->all(),
        );

        $building->users()->attach($user, ['role' => BuildingRole::PropertyManager->value]);
        $feed = app(NotificationFeedService::class)->feed($user, $building);
        $this->assertCount(6, $feed['items']);
        $this->assertNotContains('unknown_company_type', $feed['items']->pluck('type')->all());
    }

    public function test_standalone_notification_fallback_remains_unchanged(): void
    {
        $user = User::factory()->create();
        $building = Building::factory()->create();
        $building->users()->attach($user, ['role' => BuildingRole::Tenant->value]);
        $user->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => 'test',
            'data' => ['type' => 'legacy_type', 'building_id' => $building->id],
        ]);

        $this->assertSame(['legacy_type'], app(NotificationFeedService::class)->feed($user, $building)['items']->pluck('type')->all());
    }

    public function test_queued_company_content_and_manager_only_ticket_are_rechecked_after_revocation(): void
    {
        $membership = CompanyMembership::factory()->create();
        $user = $membership->user;
        $building = Building::factory()->for($membership->company)->create();
        $building->users()->attach($user, ['role' => BuildingRole::PropertyManager->value]);
        $building->users()->attach($user, ['role' => BuildingRole::Tenant->value]);
        $ticket = Ticket::factory()->create(['building_id' => $building->id, 'visibility' => TicketVisibility::Public]);
        $announcement = Announcement::factory()->create(['building_id' => $building->id, 'published_at' => now()]);
        $poll = Poll::query()->create(['building_id' => $building->id, 'title' => 'Poll']);
        $post = NeighborBoardPost::factory()->create(['building_id' => $building->id]);
        $managerNotification = new TicketCreatedNotification($ticket);
        $notifications = [new AnnouncementPublishedNotification($announcement), new PollCreatedNotification($poll), new NeighborBoardPostCreatedNotification($post)];

        $membership->update(['status' => CompanyMembershipStatus::Inactive]);
        $this->assertFalse($managerNotification->shouldSend($user, 'database'));
        foreach ($notifications as $notification) {
            $this->assertTrue($notification->shouldSend($user, 'database'));
        }
        $building->users()->detach($user);
        foreach ($notifications as $notification) {
            $this->assertFalse($notification->shouldSend($user, 'database'));
            Notification::sendNow($user, $notification, ['database']);
        }
        $this->assertSame(0, $user->notifications()->count());
    }

    public function test_scoped_user_list_management_exists_is_consistent_and_uses_one_query(): void
    {
        $membership = CompanyMembership::factory()->create();
        $manager = $membership->user;
        $building = Building::factory()->for($membership->company)->create();
        $building->users()->attach($manager, ['role' => BuildingRole::PropertyManager->value]);
        $tenant = User::factory()->create();
        $building->users()->attach($tenant, ['role' => BuildingRole::Tenant->value]);
        $access = app(BuildingAccessService::class);
        DB::flushQueryLog();
        DB::enableQueryLog();
        $users = User::query()->whereKey([$manager->id, $tenant->id])
            ->withExists(['buildings as has_effective_building_management' => fn (Builder $query): Builder => $access
                ->constrainCompanyManagement($query)
                ->where('building_user.role', BuildingRole::PropertyManager->value)])
            ->get()->keyBy('id');
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();
        $this->assertSame(1, $count);
        $this->assertTrue((bool) $users[$manager->id]->has_effective_building_management);
        $this->assertFalse((bool) $users[$tenant->id]->has_effective_building_management);
        $membership->update(['status' => CompanyMembershipStatus::Inactive]);
        $this->assertFalse((bool) User::query()->whereKey($manager->id)
            ->withExists(['buildings as has_effective_building_management' => fn (Builder $query): Builder => $access
                ->constrainCompanyManagement($query)
                ->where('building_user.role', BuildingRole::PropertyManager->value)])
            ->firstOrFail()->has_effective_building_management);
    }

    public function test_attachment_migration_is_rerunnable_and_reports_missing_files_without_removing_public_copies(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $ticket = Ticket::factory()->create();
        $path = 'tickets/'.$ticket->id.'/file.pdf';
        $attachment = TicketAttachment::query()->create(['ticket_id' => $ticket->id, 'disk' => 'public', 'path' => $path, 'original_name' => 'file.pdf']);

        try {
            $this->artisan('tickets:secure-attachments')->run();
            $this->fail('A missing public file must be reported.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('Cannot read attachment', $exception->getMessage());
        }
        $this->assertSame('public', $attachment->fresh()->disk);
        Storage::disk('public')->put($path, 'original');
        $this->artisan('tickets:secure-attachments')->assertSuccessful();
        $this->artisan('tickets:secure-attachments')->assertSuccessful();
        Storage::disk('local')->delete($path);
        try {
            $this->artisan('tickets:secure-attachments --remove-public')->run();
            $this->fail('A missing private file must be reported.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('Cannot read attachment', $exception->getMessage());
        }
        Storage::disk('public')->assertExists($path);
        Storage::disk('local')->put($path, 'original');
        $this->artisan('tickets:secure-attachments --remove-public')->assertSuccessful();
        $this->artisan('tickets:secure-attachments --remove-public')->assertSuccessful();
        Storage::disk('public')->assertMissing($path);
        Storage::disk('local')->delete($path);
        try {
            $this->artisan('tickets:secure-attachments')->run();
            $this->fail('A missing private file must be reported even without a public copy.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('Cannot read attachment', $exception->getMessage());
        }
    }
}
