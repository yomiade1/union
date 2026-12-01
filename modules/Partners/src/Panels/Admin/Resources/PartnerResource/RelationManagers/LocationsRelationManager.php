<?php

declare(strict_types=1);

namespace Modules\Partners\Panels\Admin\Resources\PartnerResource\RelationManagers;

use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use LogicException;
use Modules\Identity\Models\User;
use Modules\Orgs\Support\NigerianStates;
use Modules\Partners\Actions\SaveBusinessField;
use Modules\Partners\Enums\LocationStatus;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerLocation;
use Modules\Partners\Panels\Admin\Resources\PartnerResource;
use Modules\Partners\Panels\Partner\Resources\LocationResource;

/**
 * A partner's locations on its staff page (S4.24): listed for everyone who
 * sees the partner; added and changed by staff with partners.partners.manage
 * while a partner our team set up is still a draft, with the partner portal's
 * form and SaveLocation (the locations task then shows "Our team filled this
 * in").
 */
final class LocationsRelationManager extends RelationManager
{
    protected static string $relationship = 'locations';

    protected static bool $isLazy = false;

    /**
     * Who may add or change locations is decided here (mayChange()), not by the model policy, whose create() needs
     * the partner. Seeing the list needs the partner page, which needs partners.partners.view.
     */
    protected static bool $shouldSkipAuthorization = true;

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('partners.locations.title');
    }

    public function form(Schema $schema): Schema
    {
        return LocationResource::form($schema);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->paginated([25])
            ->columns([
                TextColumn::make('name')->label(__('partners.locations.name'))->weight('semibold')->wrap(),
                TextColumn::make('state')->label(__('partners.locations.state'))
                    ->formatStateUsing(fn (string $state): string => NigerianStates::name($state)),
                TextColumn::make('address')->label(__('partners.locations.address'))->wrap(),
                TextColumn::make('status')->label(__('partners.locations.status'))->badge()
                    ->formatStateUsing(fn (LocationStatus $state): string => $state->label()),
            ])
            ->headerActions([
                CreateAction::make()->label(__('partners.locations.add'))->modalHeading(__('partners.locations.add'))
                    ->visible(fn (): bool => $this->mayChange())
                    ->fillForm(fn (): array => LocationResource::blankState())
                    ->using(fn (array $data): PartnerLocation => LocationResource::saveFor(PartnerResource::actor(), $this->partner(), null, $data)),
            ])
            ->recordActions([
                EditAction::make()
                    ->modalHeading(fn (PartnerLocation $record): string => $record->name)
                    ->visible(fn (): bool => $this->mayChange())
                    ->fillForm(fn (PartnerLocation $record): array => LocationResource::formState($record))
                    ->using(fn (PartnerLocation $record, array $data): PartnerLocation => LocationResource::saveFor(PartnerResource::actor(), $this->partner(), $record, $data)),
            ])
            ->emptyStateHeading(__('partners.admin.partners.no_locations'))
            ->emptyStateDescription(null);
    }

    public function isReadOnly(): bool
    {
        return ! $this->mayChange();
    }

    private function mayChange(): bool
    {
        $user = auth()->user();

        return $user instanceof User && SaveBusinessField::staffMay($user, $this->partner());
    }

    private function partner(): Partner
    {
        $owner = $this->getOwnerRecord();
        if (! $owner instanceof Partner) {
            throw new LogicException('Expected a partner.');
        }

        return $owner;
    }
}
