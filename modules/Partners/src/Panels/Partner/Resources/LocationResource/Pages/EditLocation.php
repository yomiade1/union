<?php

declare(strict_types=1);

namespace Modules\Partners\Panels\Partner\Resources\LocationResource\Pages;

use App\Support\Filament\KeepsRecordOutOfSnapshot;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TimePicker;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use LogicException;
use Modules\Partners\Actions\AddHolidayHours;
use Modules\Partners\Actions\RemoveHolidayHours;
use Modules\Partners\Locations\HolidayHours;
use Modules\Partners\Locations\InvalidHours;
use Modules\Partners\Locations\OpeningHours;
use Modules\Partners\Models\PartnerLocation;
use Modules\Partners\Panels\Partner\Resources\LocationResource;

/**
 * One location: the form (where it is, opening hours), then its holiday
 * hours with "Add holiday hours" (a modal: date, closed, or open and close)
 * and Remove on each date.
 */
final class EditLocation extends EditRecord
{
    use KeepsRecordOutOfSnapshot;

    /** Marks the screen for the help system (rendered by SharedPanelSetup). */
    public const string HELP_KEY = 'partners.portal.location_edit';

    protected static string $resource = LocationResource::class;

    public function getTitle(): string
    {
        return $this->location()->name;
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            $this->getFormContentComponent(),
            Section::make(__('partners.locations.holiday_title'))->key('holiday_hours')
                ->description(__('partners.locations.holiday_hint'))
                ->headerActions([$this->addHolidayAction()])
                ->schema([
                    View::make('partners::panels.partner.location-holidays')->viewData(fn (): array => ['entries' => $this->holidays()]),
                ]),
        ]);
    }

    public function addHolidayAction(): Action
    {
        $today = Carbon::now(OpeningHours::TIMEZONE)->startOfDay();

        return Action::make('addHoliday')->label(__('partners.locations.holiday_add'))->color('gray')
            ->modalHeading(__('partners.locations.holiday_add'))
            ->modalSubmitActionLabel(__('partners.locations.holiday_save'))
            ->schema([
                DatePicker::make('date')->label(__('partners.locations.holiday_date'))->native()->required()
                    ->format('Y-m-d')->minDate($today)->maxDate($today->copy()->addYearNoOverflow()),
                Checkbox::make('closed')->label(__('partners.locations.holiday_closed'))->default(true)->live(),
                TimePicker::make('open')->label(__('partners.locations.opens'))->seconds(false)->format('H:i')
                    ->disabled(fn (Get $get): bool => (bool) $get('closed')),
                TimePicker::make('close')->label(__('partners.locations.closes'))->seconds(false)->format('H:i')
                    ->disabled(fn (Get $get): bool => (bool) $get('closed')),
            ])
            ->action(function (array $data, Action $action): void {
                try {
                    app(AddHolidayHours::class)->handle(
                        LocationResource::actor(),
                        $this->location(),
                        is_string($data['date'] ?? null) ? $data['date'] : '',
                        (bool) ($data['closed'] ?? false),
                        is_string($data['open'] ?? null) ? substr($data['open'], 0, 5) : null,
                        is_string($data['close'] ?? null) ? substr($data['close'], 0, 5) : null,
                    );
                } catch (ValidationException $e) {
                    $messages = [];
                    foreach ($e->errors() as $key => $errors) {
                        $messages['mountedActions.0.data.'.($key === 'locations' ? 'date' : $key)] = $errors;
                    }

                    throw ValidationException::withMessages($messages);
                }
                Notification::make()->success()->title(__('partners.locations.holiday_saved'))->send();
            });
    }

    /**
     * Removes the holiday hours for one date (the Remove button beside it).
     */
    public function removeHoliday(string $date): void
    {
        try {
            app(RemoveHolidayHours::class)->handle(LocationResource::actor(), $this->location(), $date);
        } catch (ValidationException $e) {
            Notification::make()->danger()->title((string) collect($e->errors())->flatten()->first())->send();

            return;
        }
        Notification::make()->success()->title(__('partners.locations.holiday_removed'))->send();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        return LocationResource::formState($this->location());
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        if (! $record instanceof PartnerLocation) {
            throw new LogicException('Expected a location.');
        }

        return LocationResource::save($record, $data);
    }

    /**
     * The holiday entries as the section lists them: date, the line to show, and the date to remove.
     *
     * @return list<array{date: string, label: string, hours: string}>
     */
    private function holidays(): array
    {
        try {
            $entries = HolidayHours::fromArray($this->location()->holiday_hours)->toArray();
        } catch (InvalidHours) {
            return [];
        }

        return array_map(fn (array $entry): array => [
            'date' => $entry['date'],
            'label' => Carbon::createFromFormat('!Y-m-d', $entry['date'], OpeningHours::TIMEZONE)?->format('D j M Y') ?? $entry['date'],
            'hours' => $entry['closed']
                ? (string) __('partners.locations.closed')
                : OpeningHours::range([(string) ($entry['open'] ?? ''), (string) ($entry['close'] ?? '')]),
        ], $entries);
    }

    private function location(): PartnerLocation
    {
        $record = $this->getRecord();
        if (! $record instanceof PartnerLocation) {
            throw new LogicException('Expected a location.');
        }

        return $record;
    }
}
