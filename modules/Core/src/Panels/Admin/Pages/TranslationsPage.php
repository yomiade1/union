<?php

declare(strict_types=1);

namespace Modules\Core\Panels\Admin\Pages;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Pagination\LengthAwarePaginator;
use Modules\Core\Actions\ExportTranslations;
use Modules\Core\Actions\ImportTranslations;
use Modules\Core\Actions\SaveTranslation;
use Modules\Core\Http\Middleware\SetLocale;
use Modules\Core\Translation\Catalogue;
use Modules\Core\Translation\ImportFailed;
use Modules\Core\Translation\InvalidTranslation;
use Modules\Identity\Models\User;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Every lang key with English and one locale's wording (core.translations.manage).
 * Saved wording wins over the lang files. CSV export and import for translators.
 */
final class TranslationsPage extends Page implements HasTable
{
    /** Marks the screen for the help system (rendered by AdminPanelProvider). */
    public const string HELP_KEY = 'core.admin.translations';

    use InteractsWithTable;

    protected static ?string $slug = 'translations';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLanguage;

    protected static ?int $navigationSort = 10;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->can('core.translations.manage');
    }

    public function getTitle(): string
    {
        return __('core.panels.translations.title');
    }

    public static function getNavigationLabel(): string
    {
        return __('core.panels.translations.nav');
    }

    public static function getNavigationGroup(): string
    {
        return __('core.panels.nav.content');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(/** @param array<string, mixed>|null $filters */ fn (?string $search, ?array $filters, int|string $page, int|string $recordsPerPage): LengthAwarePaginator => $this->records($search, $filters ?? [], (int) $page, $recordsPerPage))
            ->emptyStateHeading(__('core.panels.translations.empty'))
            ->columns([
                TextColumn::make('key')->label(__('core.panels.translations.key'))->searchable()
                    ->description(fn (array $record): string => $record['module']),
                TextColumn::make('english')->label(__('core.panels.translations.english'))->wrap(),
                TextColumn::make('value')->label(__('core.panels.translations.value'))->wrap(),
                TextColumn::make('status')->label(__('core.panels.translations.status'))->badge()
                    ->formatStateUsing(fn (string $state): string => (string) __('core.panels.translations.statuses.'.$state))
                    ->color(fn (string $state): string => match ($state) {
                        'reviewed' => 'success',
                        'draft' => 'warning',
                        default => 'danger',
                    }),
            ])
            ->filters([
                SelectFilter::make('locale')->label(__('core.panels.translations.locale'))->native()
                    ->options(self::localeOptions())->default($this->defaultLocale())->selectablePlaceholder(false),
                SelectFilter::make('module')->label(__('core.panels.translations.module'))->native()
                    ->options(fn (): array => $this->moduleOptions()),
                SelectFilter::make('status')->label(__('core.panels.translations.status'))->native()
                    ->options(self::statusOptions()),
            ])
            ->headerActions([
                Action::make('export')->label(__('core.panels.translations.export'))
                    ->action(fn (): StreamedResponse => $this->export()),
                Action::make('import')->label(__('core.panels.translations.import'))
                    ->modalHeading(__('core.panels.translations.import_heading'))
                    ->schema([
                        Textarea::make('csv')->label(__('core.panels.translations.csv'))
                            ->helperText(__('core.panels.translations.csv_help'))->rows(12)->required(),
                    ])
                    ->action(fn (array $data, Action $action) => $this->import((string) $data['csv'], $action)),
            ])
            ->recordActions([
                Action::make('edit')
                    ->label(__('core.panels.translations.edit'))
                    ->modalHeading(fn (array $record): string => $record['key'])
                    ->fillForm(fn (array $record): array => [
                        'value' => $record['status'] === 'missing' ? '' : $record['value'],
                        'status' => $record['status'] === 'reviewed' ? 'reviewed' : 'draft',
                    ])
                    ->schema(fn (array $record): array => [
                        TextEntry::make('english')->label(__('core.panels.translations.english'))->state($record['english']),
                        Textarea::make('value')->label(__('core.panels.translations.value_in', ['language' => __('core.locales.'.$this->locale())]))
                            ->helperText(__('core.panels.translations.value_help'))->rows(4),
                        Select::make('status')->label(__('core.panels.translations.status'))->native()->required()
                            ->options(['draft' => __('core.panels.translations.statuses.draft'), 'reviewed' => __('core.panels.translations.statuses.reviewed')]),
                    ])
                    ->action(function (array $record, array $data, Action $action): void {
                        $user = $this->user();
                        $value = is_string($data['value'] ?? null) ? $data['value'] : null;

                        try {
                            app(SaveTranslation::class)->handle($user, $this->locale(), $record['key'], $value, (string) $data['status']);
                        } catch (InvalidTranslation $e) {
                            Notification::make()->danger()->title($e->getMessage())->send();
                            $action->halt();
                        }

                        Notification::make()->success()->title(__('core.panels.translations.saved'))->send();
                    }),
            ]);
    }

    /**
     * The locale being edited: the locale filter, or the first one other than English.
     */
    public function locale(): string
    {
        $chosen = $this->tableFilters['locale']['value'] ?? null;

        return is_string($chosen) && in_array($chosen, Catalogue::locales(), true) ? $chosen : $this->defaultLocale();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<string, array{key: string, module: string, english: string, value: string, status: string, overridden: bool}>
     */
    private function records(?string $search, array $filters, int $page, int|string $perPage): LengthAwarePaginator
    {
        $module = $filters['module']['value'] ?? null;
        $status = $filters['status']['value'] ?? null;
        $search = $search === null ? '' : mb_strtolower(trim($search));

        $rows = array_filter(app(Catalogue::class)->rows($this->locale()), function (array $row) use ($module, $status, $search): bool {
            if (is_string($module) && $module !== '' && $row['module'] !== $module) {
                return false;
            }
            if (is_string($status) && $status !== '' && $row['status'] !== $status) {
                return false;
            }

            return $search === '' || str_contains(mb_strtolower($row['key'].' '.$row['english'].' '.$row['value']), $search);
        });

        $total = count($rows);
        $perPage = is_numeric($perPage) ? max(1, (int) $perPage) : max(1, $total);
        $page = max(1, $page);

        return new LengthAwarePaginator(array_slice($rows, ($page - 1) * $perPage, $perPage, true), $total, $perPage, $page);
    }

    private function export(): StreamedResponse
    {
        $this->user();
        $csv = app(ExportTranslations::class)->handle();

        return response()->streamDownload(function () use ($csv): void {
            echo $csv;
        }, 'translations.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function import(string $csv, Action $action): void
    {
        try {
            $result = app(ImportTranslations::class)->handle($this->user(), $csv);
        } catch (ImportFailed $e) {
            Notification::make()->danger()->title(__('core.panels.translations.import_failed'))
                ->body(implode("\n", array_slice($e->errors, 0, 10)))->persistent()->send();
            $action->halt();

            return;
        }

        Notification::make()->success()
            ->title(__('core.panels.translations.imported', ['saved' => $result['saved'], 'skipped' => $result['skipped']]))->send();
    }

    private function user(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User && $user->can('core.translations.manage'), 403);

        return $user;
    }

    private function defaultLocale(): string
    {
        $others = array_values(array_diff(SetLocale::allowed(), [Catalogue::SOURCE]));

        return $others[0] ?? Catalogue::SOURCE;
    }

    /**
     * @return array<string, string>
     */
    private static function localeOptions(): array
    {
        $options = [];
        foreach (Catalogue::locales() as $locale) {
            $options[$locale] = (string) __('core.locales.'.$locale);
        }

        return $options;
    }

    /**
     * @return array<string, string>
     */
    private function moduleOptions(): array
    {
        $modules = array_unique(array_map(fn (string $key): string => app(Catalogue::class)->module($key), array_keys(app(Catalogue::class)->english())));
        sort($modules);

        return array_combine($modules, $modules);
    }

    /**
     * @return array<string, string>
     */
    private static function statusOptions(): array
    {
        $options = [];
        foreach (Catalogue::STATUSES as $status) {
            $options[$status] = (string) __('core.panels.translations.statuses.'.$status);
        }

        return $options;
    }
}
