<?php

declare(strict_types=1);

namespace App\Filament\Resources\Companies\RelationManagers;

use App\Enums\BuildingRole;
use App\Enums\CompanyMembershipStatus;
use App\Enums\CompanyRole;
use App\Enums\CompanyStatus;
use App\Filament\Resources\Companies\CompanyResource;
use App\Models\User;
use App\Services\Business\CompanyMembershipService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MembershipsRelationManager extends RelationManager
{
    protected static string $relationship = 'memberships';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return CompanyResource::canAccess();
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('user')->addSelect([
                'effective_managed_buildings_count' => DB::table('building_user')
                    ->join('buildings', 'buildings.id', '=', 'building_user.building_id')
                    ->join('users', 'users.id', '=', 'building_user.user_id')
                    ->join('companies', 'companies.id', '=', 'buildings.company_id')
                    ->whereColumn('building_user.user_id', 'company_user.user_id')
                    ->whereColumn('buildings.company_id', 'company_user.company_id')
                    ->where('building_user.role', BuildingRole::PropertyManager->value)
                    ->where('company_user.status', CompanyMembershipStatus::Active->value)
                    ->where('companies.status', CompanyStatus::Active->value)
                    ->where('users.is_active', true)
                    ->whereNull('buildings.deleted_at')
                    ->selectRaw('count(*)'),
            ]))
            ->columns([
                TextColumn::make('user.name')->label(__('Name'))->searchable(),
                TextColumn::make('user.email')->label(__('Email'))->searchable(),
                TextColumn::make('role')->label(__('Role'))->badge()
                    ->formatStateUsing(fn (CompanyRole $state): string => $state->label()),
                TextColumn::make('status')->label(__('Status'))->badge()
                    ->formatStateUsing(fn (CompanyMembershipStatus $state): string => $state->label())
                    ->color(fn (CompanyMembershipStatus $state): string => $state === CompanyMembershipStatus::Active ? 'success' : 'gray'),
                TextColumn::make('effective_managed_buildings_count')->label(__('Managed company buildings')),
                TextColumn::make('created_at')->label(__('Created'))->dateTime(),
            ])
            ->headerActions([
                Action::make('associateUser')->label(__('Associate user'))
                    ->authorize(fn (): bool => CompanyResource::canAccess())
                    ->schema([
                        Select::make('user_id')->label(__('User'))->required()->searchable()
                            ->options(fn (): array => User::query()->where('is_active', true)
                                ->where('is_super_admin', false)->whereDoesntHave('companyMembership')
                                ->orderBy('name')->pluck('name', 'id')->all()),
                        Select::make('role')->label(__('Role'))->required()->options([
                            CompanyRole::Admin->value => CompanyRole::Admin->label(),
                            CompanyRole::Manager->value => CompanyRole::Manager->label(),
                        ]),
                    ])
                    ->action(function (array $data): void {
                        $role = CompanyRole::tryFrom((string) ($data['role'] ?? ''));
                        if ($role === null) {
                            throw ValidationException::withMessages(['role' => __('Select a valid company role.')]);
                        }

                        app(CompanyMembershipService::class)->attach(Auth::user(), $this->getOwnerRecord(), (int) $data['user_id'], $role);
                    }),
            ]);
    }
}
