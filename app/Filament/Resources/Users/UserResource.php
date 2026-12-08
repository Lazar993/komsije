<?php

declare(strict_types=1);

namespace App\Filament\Resources\Users;

use App\Enums\BuildingRole;
use App\Filament\Concerns\TranslatesFilamentLabels;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\Pages\ViewUser;
use App\Models\Apartment;
use App\Models\Building;
use App\Models\User;
use App\Services\Business\BuildingAccessService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use UnitEnum;

class UserResource extends Resource
{
    use TranslatesFilamentLabels;

    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::Users;

    protected static string|UnitEnum|null $navigationGroup = 'Administration';

    protected static ?string $navigationLabel = 'Users';

    protected static ?string $pluralModelLabel = 'Users';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('User'))->schema([
                TextInput::make('name')
                    ->label(__('Name'))
                    ->required()
                    ->maxLength(255),
                TextInput::make('email')
                    ->label(__('Email'))
                    ->email()
                    ->required()
                    ->maxLength(255),
                TextInput::make('password')
                    ->label(__('Password'))
                    ->password()
                    ->dehydrateStateUsing(fn (?string $state): ?string => filled($state) ? Hash::make($state) : null)
                    ->dehydrated(fn (?string $state): bool => filled($state))
                    ->required(fn (string $operation): bool => $operation === 'create'),
                Toggle::make('is_super_admin')
                    ->label(__('Super Admin'))
                    ->visible(fn (): bool => Auth::user()?->isSuperAdmin() ?? false)
                    ->helperText(__('Only one super admin is allowed.'))
                    ->rules([
                        function (?User $record): \Closure {
                            return function (string $attribute, mixed $value, \Closure $fail) use ($record): void {
                                if (! $value) {
                                    return;
                                }

                                $exists = User::query()
                                    ->where('is_super_admin', true)
                                    ->when($record !== null, fn ($query) => $query->where('id', '!=', $record->getKey()))
                                    ->exists();

                                if ($exists) {
                                    $fail('Only one super admin is allowed.');
                                }
                            };
                        },
                    ]),
                Toggle::make('is_active')
                    ->label(__('Active'))
                    ->default(true)
                    ->helperText(__('Deactivated users cannot sign in to the portal or admin panel.'))
                    ->visible(fn (?User $record, Get $get): bool => ! (bool) ($get('is_super_admin') ?? $record?->is_super_admin ?? false))
                    ->disabled(fn (?User $record): bool => $record !== null && Auth::id() === $record->getKey()),
                Select::make('manager_building_ids')
                    ->label(__('Admin buildings'))
                    ->multiple()
                    ->preload()
                    ->searchable()
                    ->visible(fn (?User $record, Get $get): bool => (Auth::user()?->isSuperAdmin() ?? false)
                        && ! (bool) ($get('is_super_admin') ?? $record?->is_super_admin ?? false))
                    ->options(fn (): array => self::accessibleBuildingOptions()),
                Select::make('tenant_building_ids')
                    ->label(__('Tenant buildings'))
                    ->multiple()
                    ->preload()
                    ->searchable()
                    ->visible(fn (?User $record, Get $get): bool => ! (bool) ($get('is_super_admin') ?? $record?->is_super_admin ?? false))
                    ->options(fn (): array => self::accessibleBuildingOptions()),
                Select::make('apartment_ids')
                    ->label(__('Apartments'))
                    ->multiple()
                    ->preload()
                    ->searchable()
                    ->visible(fn (?User $record, Get $get): bool => ! (bool) ($get('is_super_admin') ?? $record?->is_super_admin ?? false))
                    ->options(fn (): array => self::accessibleApartmentOptions()),
            ]),
            Section::make(__('Notification preferences'))->schema([
                Toggle::make('notify_push')
                    ->label(__('Push notifications'))
                    ->helperText(__('Real-time alerts on the user\'s devices.'))
                    ->default(true),
                Toggle::make('notify_email')
                    ->label(__('Email (all events)'))
                    ->helperText(__('Master email opt-in. When off, the per-category toggles below apply.'))
                    ->default(false),
                Toggle::make('notify_email_announcements')
                    ->label(__('Email for announcements'))
                    ->default(false),
                Toggle::make('notify_email_tickets')
                    ->label(__('Email for ticket activity'))
                    ->default(false),
                Select::make('notify_digest')
                    ->label(__('Email digest'))
                    ->options([
                        'none' => 'Off',
                        'daily' => 'Daily',
                        'weekly' => 'Weekly',
                    ])
                    ->default('none')
                    ->native(false),
            ]),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            TextEntry::make('name')
                ->label(__('Name')),
            TextEntry::make('email')
                ->label(__('Email')),
            TextEntry::make('companyMembership.company.name')
                ->label(__('Company'))
                ->placeholder('-')
                ->visible(fn (): bool => Auth::user()?->isSuperAdmin() ?? false),
            TextEntry::make('companyMembership.role')
                ->label(__('Company role'))
                ->formatStateUsing(fn ($state): string => $state?->label() ?? '-')
                ->visible(fn (): bool => Auth::user()?->isSuperAdmin() ?? false),
            TextEntry::make('companyMembership.status')
                ->label(__('Membership status'))
                ->formatStateUsing(fn ($state): string => $state?->label() ?? '-')
                ->visible(fn (): bool => Auth::user()?->isSuperAdmin() ?? false),
            IconEntry::make('is_super_admin')
                ->label(__('Super Admin'))
                ->boolean(),
            IconEntry::make('is_active')
                ->label(__('Active'))
                ->boolean(),
            TextEntry::make('buildings.role')
                ->label(__('Building roles'))
                ->state(function (User $record): string {
                    if ($record->isSuperAdmin()) {
                        return 'Super Admin';
                    }

                    return $record->buildings
                        ->map(function (Building $building) use ($record): string {
                            $role = $record->buildingRole($building->getKey());

                            return sprintf('%s: %s', $building->name, $role?->label() ?? 'Unknown');
                        })
                        ->join(', ');
                }),
            TextEntry::make('buildings.name')
                ->label(__('Buildings'))
                ->listWithLineBreaks(),
            TextEntry::make('apartments.number')
                ->label(__('Apartments'))
                ->listWithLineBreaks(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->with(['buildings', 'apartments'])
                ->when(Auth::user()?->isSuperAdmin(), fn (Builder $users): Builder => $users->with('companyMembership.company'))
                ->withExists(['buildings as has_effective_building_management' => fn (Builder $buildings): Builder => app(BuildingAccessService::class)
                    ->constrainCompanyManagement($buildings)
                    ->where('building_user.role', BuildingRole::PropertyManager->value)]))
            ->columns([
                TextColumn::make('name')
                    ->label(__('Name'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('email')
                    ->label(__('Email'))
                    ->searchable(),
                TextColumn::make('companyMembership.company.name')
                    ->label(__('Company'))
                    ->placeholder('-')
                    ->visible(fn (): bool => Auth::user()?->isSuperAdmin() ?? false),
                TextColumn::make('access_role')
                    ->label(__('Role'))
                    ->state(function (User $record): string {
                        if ($record->isSuperAdmin()) {
                            return 'Super Admin';
                        }

                        return $record->has_effective_building_management ? 'Admin' : 'Tenant';
                    })
                    ->badge(),
                TextColumn::make('buildings.name')
                    ->label(__('Buildings'))
                    ->badge()
                    ->separator(','),
                IconColumn::make('is_super_admin')
                    ->label(__('Super Admin'))
                    ->boolean(),
                IconColumn::make('is_active')
                    ->label(__('Active'))
                    ->boolean(),
            ])
            ->recordActions([
                Action::make('toggleActive')
                    ->label(fn (User $record): string => $record->is_active ? __('Deactivate') : __('Activate'))
                    ->icon(fn (User $record): Heroicon => $record->is_active ? Heroicon::LockClosed : Heroicon::LockOpen)
                    ->color(fn (User $record): string => $record->is_active ? 'danger' : 'success')
                    ->requiresConfirmation()
                    ->visible(fn (User $record): bool => ! $record->is_super_admin && Auth::id() !== $record->getKey())
                    ->action(function (User $record): void {
                        $record->forceFill(['is_active' => ! $record->is_active])->save();

                        if (! $record->is_active) {
                            $record->tokens()->delete();
                        }
                    }),
                ViewAction::make(),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $user = Auth::user();

        if ($user === null || $user->isSuperAdmin()) {
            return $query;
        }

        $buildingIds = $user->managedBuildingIds();

        return $query->where(function (Builder $builder) use ($buildingIds, $user): void {
            $builder
                ->whereKey($user->getKey())
                ->orWhereHas('buildings', fn (Builder $buildingQuery): Builder => $buildingQuery->whereIn('buildings.id', $buildingIds));
        });
    }

    /**
     * @return array<int, string>
     */
    public static function accessibleBuildingOptions(): array
    {
        $user = Auth::user();
        $query = Building::query()->orderBy('name');

        if ($user !== null && ! $user->isSuperAdmin()) {
            $query->whereIn('id', $user->managedBuildingIds());
        }

        return $query->pluck('name', 'id')->all();
    }

    /**
     * @return array<int, string>
     */
    public static function accessibleApartmentOptions(): array
    {
        $user = Auth::user();
        $query = Apartment::query()->with('building')->orderBy('number');

        if ($user !== null && ! $user->isSuperAdmin()) {
            $query->whereIn('building_id', $user->managedBuildingIds());
        }

        return $query->get()->mapWithKeys(fn (Apartment $apartment): array => [
            $apartment->getKey() => sprintf('%s • %s', $apartment->building->name, $apartment->number),
        ])->all();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function syncRelationships(User $user, array $data): void
    {
        $actor = Auth::user();

        // Super admins are global by Gate::before. They must never appear in
        // building_user / apartment_user. Detach anything that may exist from
        // before this rule was enforced and skip the rest.
        if ($user->is_super_admin) {
            $existingBuildingIds = $user->buildings()
                ->pluck('buildings.id')
                ->map(fn ($id): int => (int) $id)
                ->all();

            $user->buildings()->detach();
            $user->apartments()->detach();

            foreach ($existingBuildingIds as $buildingId) {
                $user->syncBuildingRole($buildingId);
            }

            $user->syncGlobalRoles(['super_admin']);

            return;
        }

        $managerBuildingIds = collect($data['manager_building_ids'] ?? [])->map(fn (mixed $id): int => (int) $id)->unique();
        $tenantBuildingIds = collect($data['tenant_building_ids'] ?? [])->map(fn (mixed $id): int => (int) $id)->unique();
        $apartmentIds = collect($data['apartment_ids'] ?? [])->map(fn (mixed $id): int => (int) $id)->unique()->values();

        if ($actor !== null && ! $actor->isSuperAdmin()) {
            $allowedBuildingIds = collect($actor->managedBuildingIds());

            $managerBuildingIds = collect();
            $tenantBuildingIds = $tenantBuildingIds->intersect($allowedBuildingIds);
            $apartmentIds = $apartmentIds->intersect(
                Apartment::query()->whereIn('building_id', $allowedBuildingIds)->pluck('id')->map(fn ($id): int => (int) $id),
            )->values();
        }

        $tenantBuildingIds = $tenantBuildingIds->merge(
            Apartment::query()->whereIn('id', $apartmentIds)->pluck('building_id')->map(fn ($id): int => (int) $id),
        )->unique();

        // Build the desired set of (building_id, role) pairs. A user may hold
        // both the manager and tenant role in the same building.
        $desired = collect();

        foreach ($tenantBuildingIds as $buildingId) {
            $desired->push([(int) $buildingId, BuildingRole::Tenant->value]);
        }

        foreach ($managerBuildingIds as $buildingId) {
            $desired->push([(int) $buildingId, BuildingRole::PropertyManager->value]);
        }

        $existing = $user->buildings()
            ->get()
            ->map(function (Building $building): array {
                $role = $building->pivot?->role;
                $value = $role instanceof BuildingRole ? $role->value : $role;

                return [(int) $building->getKey(), $value];
            });

        $existingKeys = $existing->map(fn (array $pair): string => $pair[0].'|'.$pair[1])->all();
        $desiredKeys = $desired->map(fn (array $pair): string => $pair[0].'|'.$pair[1])->all();

        $toAttach = array_values(array_diff($desiredKeys, $existingKeys));
        $toDetach = array_values(array_diff($existingKeys, $desiredKeys));

        foreach ($toAttach as $key) {
            [$buildingId, $role] = explode('|', $key, 2);
            $user->buildings()->attach((int) $buildingId, ['role' => $role]);
        }

        foreach ($toDetach as $key) {
            [$buildingId, $role] = explode('|', $key, 2);
            $user->buildings()->newPivotStatement()
                ->where('user_id', $user->getKey())
                ->where('building_id', (int) $buildingId)
                ->where('role', $role)
                ->delete();
        }

        $user->apartments()->sync($apartmentIds->all());

        $affectedBuildingIds = collect($toAttach)->merge($toDetach)
            ->map(fn (string $key): int => (int) explode('|', $key, 2)[0])
            ->unique();

        foreach ($affectedBuildingIds as $buildingId) {
            $user->syncBuildingRole($buildingId);
        }

        $user->syncGlobalRoles($user->is_super_admin ? ['super_admin'] : []);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
            'create' => CreateUser::route('/create'),
            'view' => ViewUser::route('/{record}'),
            'edit' => EditUser::route('/{record}/edit'),
        ];
    }
}
