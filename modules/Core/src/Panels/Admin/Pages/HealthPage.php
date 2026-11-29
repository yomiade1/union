<?php

declare(strict_types=1);

namespace Modules\Core\Panels\Admin\Pages;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Carbon;
use Modules\Core\Health\HealthResult;
use Modules\Core\Health\HealthRunner;
use Modules\Core\Panels\Admin\Resources\SystemErrorsResource;
use Modules\Identity\Models\User;

/**
 * System → Health (core.health.view): every check with its status and message,
 * a "Run again" button and a link to the error groups. Horizon's own dashboard is
 * not linked: it cannot run under the CSP (ADR-024); its status is a check here.
 */
final class HealthPage extends Page implements HasTable
{
    /** Marks the screen for the help system (rendered by AdminPanelProvider). */
    public const string HELP_KEY = 'core.admin.health';

    use InteractsWithTable;

    protected static ?string $slug = 'health';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHeart;

    protected static ?int $navigationSort = 20;

    /** @var array<string, array{status: string, message: string, metrics: array<string, scalar|null>}> */
    public array $results = [];

    public ?int $checkedAt = null;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->can('core.health.view');
    }

    public function mount(): void
    {
        $this->useResults(app(HealthRunner::class)->latest());
    }

    public function getTitle(): string
    {
        return __('core.panels.health.title');
    }

    public static function getNavigationLabel(): string
    {
        return __('core.panels.health.nav');
    }

    public static function getNavigationGroup(): string
    {
        return __('core.panels.nav.system');
    }

    public function getSubheading(): ?string
    {
        return $this->checkedAt === null ? null : (string) __('core.panels.health.checked', [
            'time' => Carbon::createFromTimestamp($this->checkedAt)->diffForHumans(),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('run')->label(__('core.panels.health.run_again'))
                ->action(fn () => $this->useResults(['at' => Carbon::now(), 'results' => app(HealthRunner::class)->run()])),
            Action::make('errors')->label(__('core.panels.health.errors'))->color('gray')
                ->url(fn (): string => SystemErrorsResource::getUrl('index'))
                ->visible(fn (): bool => SystemErrorsResource::canViewAny()),
        ];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (): array => $this->rows())
            ->paginated(false)
            ->columns([
                TextColumn::make('label')->label(__('core.panels.health.check')),
                TextColumn::make('status')->label(__('core.panels.health.status'))->badge()
                    ->formatStateUsing(fn (string $state): string => (string) __('core.health.statuses.'.$state))
                    ->color(fn (string $state): string => match ($state) {
                        'ok' => 'success',
                        'warning' => 'warning',
                        default => 'danger',
                    }),
                TextColumn::make('message')->label(__('core.panels.health.message'))->wrap(),
            ]);
    }

    /**
     * @param  array{at: Carbon, results: array<string, HealthResult>}  $state
     */
    private function useResults(array $state): void
    {
        $this->checkedAt = $state['at']->getTimestamp();
        $this->results = array_map(fn (HealthResult $result): array => $result->toArray(), $state['results']);
        $this->flushCachedTableRecords();
    }

    /**
     * @return array<string, array{name: string, label: string, status: string, message: string}>
     */
    private function rows(): array
    {
        $rows = [];
        foreach ($this->results as $name => $data) {
            $result = HealthResult::fromArray($data);
            $rows[$name] = [
                'name' => $name,
                'label' => (string) __('core.health.checks.'.$name),
                'status' => $result->status->value,
                'message' => $result->text(),
            ];
        }

        return $rows;
    }
}
