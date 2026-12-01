<?php

declare(strict_types=1);

namespace Modules\Partners\Panels\Partner\Pages;

use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Modules\Identity\Models\User;
use Modules\Partners\Actions\SaveBusinessField;
use Modules\Partners\Enums\RequirementStatus;
use Modules\Partners\Enums\RequirementType;
use Modules\Partners\Http\Controllers\Partner\DocumentController;
use Modules\Partners\Jobs\RemindExpiringDocuments;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerRequirement;
use Modules\Partners\Requirements\ResolvedRequirement;
use Modules\Partners\Support\PartnerAccess;
use Modules\Partners\Support\WorkingDays;

/**
 * Documents (S4.13, PARTNERS §8 Business): every uploaded document of the
 * current partner (document tasks, and check tasks switched to an upload) with
 * its status, upload and expiry dates, "Expires in :days days" inside the
 * first reminder window and "Expired" after the date, a signed download and a
 * link to the task page to upload a new one. Needs partners.business.manage at
 * the tenant.
 */
final class Documents extends Page implements HasTable
{
    use InteractsWithTable;

    /** Marks the screen for the help system (rendered by SharedPanelSetup). */
    public const string HELP_KEY = 'partners.portal.documents';

    protected static ?string $slug = 'documents';

    protected static ?int $navigationSort = 20;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected string $view = 'partners::panels.partner.documents';

    public static function canAccess(): bool
    {
        $user = auth()->user();
        $tenant = Filament::getTenant();

        return $user instanceof User && $tenant instanceof Partner && PartnerAccess::allows($user, SaveBusinessField::PERMISSION, $tenant);
    }

    public static function getNavigationGroup(): string
    {
        return __('partners.nav.business');
    }

    public static function getNavigationLabel(): string
    {
        return __('partners.documents.title');
    }

    public function getTitle(): string
    {
        return __('partners.documents.title');
    }

    public function table(Table $table): Table
    {
        $today = CarbonImmutable::today(WorkingDays::TIMEZONE)->toDateString();
        $window = max([0, ...RemindExpiringDocuments::remindDays()]);

        return $table
            ->query(fn (): Builder => PartnerRequirement::query()
                ->join('requirements', 'requirements.id', '=', 'partner_requirements.requirement_id')
                ->leftJoin('media', 'media.id', '=', 'partner_requirements.media_id')
                ->where('partner_requirements.partner_id', $this->tenant()->id)
                ->where('partner_requirements.applies', true)
                ->whereNotNull('partner_requirements.media_id')
                ->where(fn ($query) => $query->where('requirements.type', RequirementType::Document->value)
                    ->orWhere(fn ($check) => $check->where('requirements.type', RequirementType::Check->value)->where('partner_requirements.fallback', true)))
                ->select(['partner_requirements.*', 'requirements.label as requirement_label', 'requirements.type as requirement_type', 'media.created_at as uploaded_at'])
                ->orderBy('requirements.sort')
                ->orderBy('partner_requirements.requirement_key'))
            ->columns([
                TextColumn::make('requirement_key')->label(__('partners.documents.column_task'))
                    ->formatStateUsing(fn (PartnerRequirement $record): string => self::label($record))
                    ->weight('semibold'),
                TextColumn::make('status')->label(__('partners.documents.column_status'))->badge()
                    ->formatStateUsing(fn (RequirementStatus $state): string => $state->label())
                    ->color(fn (RequirementStatus $state): string => match ($state) {
                        RequirementStatus::Passed => 'success',
                        RequirementStatus::Failed, RequirementStatus::Expired => 'danger',
                        RequirementStatus::Submitted => 'info',
                        default => 'gray',
                    }),
                TextColumn::make('uploaded_at')->label(__('partners.documents.column_uploaded'))
                    ->state(fn (PartnerRequirement $record): ?string => self::uploadedOn($record)),
                TextColumn::make('expires_at')->label(__('partners.documents.column_expires'))
                    ->formatStateUsing(fn (PartnerRequirement $record): ?string => $record->expires_at?->format('j M Y')),
                TextColumn::make('expiry')->label(__('partners.documents.column_expiry'))->badge()
                    ->state(fn (PartnerRequirement $record): ?string => self::expiry($record, $today, $window)[0])
                    ->color(fn (PartnerRequirement $record): string => self::expiry($record, $today, $window)[1]),
            ])
            ->recordActions([
                Action::make('download')
                    ->label(__('partners.documents.download'))
                    ->url(fn (PartnerRequirement $record): string => DocumentController::url($this->tenant(), $record)),
                Action::make('upload')
                    ->label(__('partners.documents.upload_new'))
                    ->color('gray')
                    ->visible(fn (PartnerRequirement $record): bool => self::hasTaskPage($record))
                    ->url(fn (PartnerRequirement $record): string => Task::urlFor($this->tenant(), $record->requirement_key)),
            ])
            ->paginated([25])
            ->emptyStateHeading(__('partners.documents.empty'));
    }

    /**
     * The expiry badge and its colour: "Expired" once the date has passed, "Expires in :days days"
     * inside the first reminder window, else none.
     *
     * @return array{0: string|null, 1: string}
     */
    public static function expiry(PartnerRequirement $record, string $today, int $window): array
    {
        if ($record->status === RequirementStatus::Expired) {
            return [__('partners.documents.expired'), 'danger'];
        }
        if ($record->expires_at === null) {
            return [null, 'gray'];
        }

        $left = (int) CarbonImmutable::parse($today)->diffInDays(CarbonImmutable::parse($record->expires_at->toDateString()), false);
        if ($left < 0) {
            return [__('partners.documents.expired'), 'danger'];
        }

        return $left <= $window ? [trans_choice('partners.documents.expires_in', $left, ['days' => $left]), 'warning'] : [null, 'gray'];
    }

    private static function label(PartnerRequirement $record): string
    {
        $raw = $record->getAttribute('requirement_label');
        $texts = is_string($raw) ? json_decode($raw, true) : null;

        return ResolvedRequirement::textFor($record->requirement_key, is_array($texts) ? $texts : [], 'label');
    }

    private static function uploadedOn(PartnerRequirement $record): ?string
    {
        $at = $record->getAttribute('uploaded_at');

        return is_string($at) ? CarbonImmutable::parse($at)->setTimezone(WorkingDays::TIMEZONE)->format('j M Y') : null;
    }

    private static function hasTaskPage(PartnerRequirement $record): bool
    {
        $type = RequirementType::tryFrom((string) $record->getAttribute('requirement_type'));

        return $type !== null && in_array($type, Task::TYPES, true);
    }

    private function tenant(): Partner
    {
        $tenant = Filament::getTenant();
        abort_unless($tenant instanceof Partner, 404);

        return $tenant;
    }
}
