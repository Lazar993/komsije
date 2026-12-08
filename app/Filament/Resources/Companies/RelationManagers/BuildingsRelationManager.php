<?php

declare(strict_types=1);

namespace App\Filament\Resources\Companies\RelationManagers;

use App\Enums\BuildingStatus;
use App\Filament\Resources\Companies\CompanyResource;
use App\Models\Building;
use App\Services\Business\CompanyBuildingService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class BuildingsRelationManager extends RelationManager
{
    protected static string $relationship = 'buildings';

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
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('managers')->withCount(['apartments', 'tenants']))
            ->columns([
                TextColumn::make('name')->label(__('Name'))->searchable(),
                TextColumn::make('address')->label(__('Address')),
                TextColumn::make('status')->label(__('Status'))->badge()
                    ->formatStateUsing(fn (BuildingStatus $state): string => $state->label())
                    ->color(fn (BuildingStatus $state): string => $state->color()),
                TextColumn::make('managers.name')->label(__('Assigned managers'))->badge()->separator(','),
                TextColumn::make('apartments_count')->label(__('Apartments')),
                TextColumn::make('tenants_count')->label(__('Registered tenants')),
            ])
            ->headerActions([
                Action::make('associateBuilding')->label(__('Associate building'))
                    ->authorize(fn (): bool => CompanyResource::canAccess())
                    ->visible(fn (): bool => $this->getOwnerRecord()->isActive())
                    ->schema([
                        Select::make('building_id')->label(__('Building'))->required()->searchable()
                            ->options(fn (): array => Building::query()->whereNull('company_id')
                                ->where('status', '!=', BuildingStatus::Archived->value)
                                ->orderBy('name')->pluck('name', 'id')->all()),
                    ])
                    ->requiresConfirmation()
                    ->modalDescription(__('Existing managers must be active members of this company. Tenant and building records are preserved.'))
                    ->action(fn (array $data) => app(CompanyBuildingService::class)->attach(Auth::user(), $this->getOwnerRecord(), (int) $data['building_id'])),
            ]);
    }
}
