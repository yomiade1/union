<?php

declare(strict_types=1);

namespace Modules\Orgs\Panels\Admin\Resources;

use App\Support\Security\Mask;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Modules\Identity\Models\User;
use Modules\Orgs\Actions\SubmitUnionApplication;
use Modules\Orgs\Enums\ApplicationStatus;
use Modules\Orgs\Models\OrganisationApplication;
use Modules\Orgs\Panels\Admin\Resources\OrganisationApplicationResource\Pages\ListOrganisationApplications;
use Modules\Orgs\Panels\Admin\Resources\OrganisationApplicationResource\Pages\ViewOrganisationApplication;
use Modules\Orgs\Support\NigerianStates;

/**
 * Union applications from the public form (ORG-02): newest first, filter by
 * status, contact email masked in the list. The view page shows everything and
 * has Approve and Reject. Needs orgs.applications.review.
 */
final class OrganisationApplicationResource extends Resource
{
    /** Marks the screen for the help system (rendered by AdminPanelProvider). */
    public const string HELP_KEY = 'orgs.admin.applications';

    protected static ?string $model = OrganisationApplication::class;

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $slug = 'union-applications';

    protected static ?string $recordRouteKeyName = 'ulid';

    /** No global search: its results box is not CSP-safe (ADR-023). */
    protected static bool $isGloballySearchable = false;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxArrowDown;

    protected static ?int $navigationSort = 20;

    public static function getModelLabel(): string
    {
        return __('orgs.applications.one');
    }

    public static function getPluralModelLabel(): string
    {
        return __('orgs.applications.title');
    }

    public static function getNavigationGroup(): string
    {
        return __('orgs.nav.unions');
    }

    public static function canViewAny(): bool
    {
        return self::mayReview();
    }

    public static function canView(Model $record): bool
    {
        return self::mayReview();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('details.name')->label(__('orgs.applications.union')),
                TextColumn::make('details.state')->label(__('orgs.resource.state'))
                    ->formatStateUsing(fn (?string $state): string => $state === null ? '' : NigerianStates::name($state)),
                TextColumn::make('contact_name')->label(__('orgs.applications.contact')),
                TextColumn::make('contact_email')->label(__('orgs.applications.email'))
                    ->formatStateUsing(fn (string $state): string => Mask::email($state)),
                TextColumn::make('status')->label(__('orgs.resource.status'))->badge()
                    ->color(fn (ApplicationStatus $state): string => $state->colour())
                    ->formatStateUsing(fn (ApplicationStatus $state): string => $state->label()),
                TextColumn::make('created_at')->label(__('orgs.applications.sent_at'))->dateTime('j M Y'),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('orgs.resource.status'))->native()->options(self::statusOptions()),
            ])
            ->recordActions([ViewAction::make()]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('orgs.applications.about_union'))->columns(2)->schema([
                TextEntry::make('details.name')->label(__('orgs.applications.union')),
                TextEntry::make('details.short_name')->label(__('orgs.resource.short_name'))->placeholder('—'),
                TextEntry::make('details.state')->label(__('orgs.resource.state'))
                    ->formatStateUsing(fn (?string $state): string => $state === null ? '' : NigerianStates::name($state)),
                TextEntry::make('details.members_estimate')->label(__('orgs.applications.members_estimate'))->numeric()->placeholder('—'),
                TextEntry::make('details.message')->label(__('orgs.applications.message'))->placeholder('—')->columnSpanFull(),
            ]),
            Section::make(__('orgs.applications.about_contact'))->columns(2)->schema([
                TextEntry::make('contact_name')->label(__('orgs.applications.contact')),
                TextEntry::make('contact_title')->label(__('orgs.applications.contact_title'))->placeholder('—'),
                TextEntry::make('contact_email')->label(__('orgs.applications.email')),
                TextEntry::make('contact_phone_e164')->label(__('orgs.applications.phone'))
                    ->formatStateUsing(fn (?string $state): string => $state === null ? '' : phone_display($state))->placeholder('—'),
            ]),
            Section::make(__('orgs.applications.decision'))->columns(2)->schema([
                TextEntry::make('status')->label(__('orgs.resource.status'))->badge()
                    ->color(fn (ApplicationStatus $state): string => $state->colour())
                    ->formatStateUsing(fn (ApplicationStatus $state): string => $state->label()),
                TextEntry::make('created_at')->label(__('orgs.applications.sent_at'))->dateTime('j M Y, g:ia'),
                TextEntry::make('reviewer.name')->label(__('orgs.applications.reviewer'))->placeholder('—'),
                TextEntry::make('decided_at')->label(__('orgs.applications.decided_at'))->dateTime('j M Y, g:ia')->placeholder('—'),
                TextEntry::make('decision_note')->label(__('orgs.applications.note'))->placeholder('—')->columnSpanFull(),
            ]),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOrganisationApplications::route('/'),
            'view' => ViewOrganisationApplication::route('/{record}'),
        ];
    }

    public static function actor(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    private static function mayReview(): bool
    {
        $user = auth()->user();

        // The admin panel runs with no permission team, so can() is the platform check (loaded once per request).
        return $user instanceof User && $user->can(SubmitUnionApplication::REVIEW);
    }

    /**
     * @return array<string, string>
     */
    private static function statusOptions(): array
    {
        $options = [];
        foreach (ApplicationStatus::cases() as $status) {
            $options[$status->value] = $status->label();
        }

        return $options;
    }
}
