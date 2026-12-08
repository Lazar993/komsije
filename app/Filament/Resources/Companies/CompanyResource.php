<?php

declare(strict_types=1);

namespace App\Filament\Resources\Companies;

use App\Enums\CompanyMembershipStatus;
use App\Enums\CompanyRole;
use App\Enums\CompanyStatus;
use App\Filament\Concerns\TranslatesFilamentLabels;
use App\Filament\Resources\Companies\Pages\CreateCompany;
use App\Filament\Resources\Companies\Pages\EditCompany;
use App\Filament\Resources\Companies\Pages\ListCompanies;
use App\Filament\Resources\Companies\Pages\ViewCompany;
use App\Filament\Resources\Companies\RelationManagers\BuildingsRelationManager;
use App\Filament\Resources\Companies\RelationManagers\MembershipsRelationManager;
use App\Models\Company;
use App\Models\User;
use App\Services\Business\CompanyManagementService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

class CompanyResource extends Resource
{
    use TranslatesFilamentLabels;

    protected static ?string $model = Company::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::BuildingOffice;

    protected static string|UnitEnum|null $navigationGroup = 'Portfolio';

    protected static ?string $navigationLabel = 'Companies';

    protected static ?string $modelLabel = 'Company';

    protected static ?string $pluralModelLabel = 'Companies';

    protected static ?string $recordTitleAttribute = 'name';

    public static function canAccess(): bool
    {
        $user = Auth::user();

        return $user instanceof User && $user->isActive() && $user->isSuperAdmin();
    }

    public static function getAuthorizationResponse(string $action, ?Model $record = null): Response
    {
        return static::canAccess() ? parent::getAuthorizationResponse($action, $record) : Response::deny();
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->when(! static::canAccess(), fn (Builder $query): Builder => $query->whereRaw('1 = 0'));
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('Company details'))->schema([
                TextInput::make('name')->label(__('Name'))->required()->maxLength(255),
                TextInput::make('email')->label(__('Email'))->email()->maxLength(255),
                TextInput::make('phone')->label(__('Phone'))->maxLength(255),
                TextInput::make('registration_number')->label(__('Registration number'))->maxLength(255),
                TextInput::make('tax_number')->label(__('Tax number'))->maxLength(255),
            ])->columns(2),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            TextEntry::make('name')->label(__('Name')),
            TextEntry::make('email')->label(__('Email'))->placeholder('-'),
            TextEntry::make('phone')->label(__('Phone'))->placeholder('-'),
            TextEntry::make('registration_number')->label(__('Registration number'))->placeholder('-'),
            TextEntry::make('tax_number')->label(__('Tax number'))->placeholder('-'),
            TextEntry::make('status')->label(__('Status'))->badge()
                ->formatStateUsing(fn (CompanyStatus $state): string => $state->label())
                ->color(fn (CompanyStatus $state): string => $state === CompanyStatus::Active ? 'success' : 'gray'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->withCount([
                'buildings',
                'memberships as active_managers_count' => fn (Builder $members): Builder => $members
                    ->where('role', CompanyRole::Manager->value)
                    ->where('status', CompanyMembershipStatus::Active->value)
                    ->whereHas('user', fn (Builder $user): Builder => $user->where('is_active', true)),
                'memberships as active_admins_count' => fn (Builder $members): Builder => $members
                    ->where('role', CompanyRole::Admin->value)
                    ->where('status', CompanyMembershipStatus::Active->value)
                    ->whereHas('user', fn (Builder $user): Builder => $user->where('is_active', true)),
            ]))
            ->columns([
                TextColumn::make('name')->label(__('Name'))->searchable()->sortable(),
                TextColumn::make('registration_number')->label(__('Registration number'))->searchable()->placeholder('-'),
                TextColumn::make('tax_number')->label(__('Tax number'))->searchable()->placeholder('-'),
                TextColumn::make('email')->label(__('Email'))->placeholder('-'),
                TextColumn::make('status')->label(__('Status'))->badge()
                    ->formatStateUsing(fn (CompanyStatus $state): string => $state->label())
                    ->color(fn (CompanyStatus $state): string => $state === CompanyStatus::Active ? 'success' : 'gray'),
                TextColumn::make('active_managers_count')->label(__('Active managers')),
                TextColumn::make('active_admins_count')->label(__('Active company admins')),
                TextColumn::make('buildings_count')->label(__('Buildings')),
                TextColumn::make('created_at')->label(__('Created'))->dateTime()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('Status'))->options([
                    CompanyStatus::Active->value => CompanyStatus::Active->label(),
                    CompanyStatus::Inactive->value => CompanyStatus::Inactive->label(),
                ]),
            ])
            ->recordActions([ViewAction::make(), EditAction::make(), ...static::lifecycleActions()]);
    }

    /** @return array<Action> */
    public static function lifecycleActions(): array
    {
        return [
            Action::make('deactivateCompany')->label(__('Deactivate company'))->color('danger')
                ->authorize(fn (): bool => static::canAccess())
                ->visible(fn (Company $record): bool => $record->isActive())
                ->requiresConfirmation()
                ->modalDescription(__('Company management access will be suspended. Users, assignments and building subscriptions remain unchanged.'))
                ->action(fn (Company $record) => app(CompanyManagementService::class)->setStatus(Auth::user(), $record, CompanyStatus::Inactive)),
            Action::make('reactivateCompany')->label(__('Reactivate company'))->color('success')
                ->authorize(fn (): bool => static::canAccess())
                ->visible(fn (Company $record): bool => ! $record->isActive())
                ->requiresConfirmation()
                ->modalDescription(__('Eligible active members regain access to their existing assignments.'))
                ->action(fn (Company $record) => app(CompanyManagementService::class)->setStatus(Auth::user(), $record, CompanyStatus::Active)),
        ];
    }

    public static function getRelations(): array
    {
        return [MembershipsRelationManager::class, BuildingsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCompanies::route('/'),
            'create' => CreateCompany::route('/create'),
            'view' => ViewCompany::route('/{record}'),
            'edit' => EditCompany::route('/{record}/edit'),
        ];
    }
}
