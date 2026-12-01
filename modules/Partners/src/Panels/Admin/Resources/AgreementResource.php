<?php

declare(strict_types=1);

namespace Modules\Partners\Panels\Admin\Resources;

use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Models\User;
use Modules\Partners\Actions\PublishAgreement;
use Modules\Partners\Actions\SaveAgreementDraft;
use Modules\Partners\Agreements\Agreements;
use Modules\Partners\Data\AgreementData;
use Modules\Partners\Enums\AgreementType;
use Modules\Partners\Models\Agreement;
use Modules\Partners\Panels\Admin\Resources\AgreementResource\Pages\CreateAgreement;
use Modules\Partners\Panels\Admin\Resources\AgreementResource\Pages\EditAgreement;
use Modules\Partners\Panels\Admin\Resources\AgreementResource\Pages\ListAgreements;
use Modules\Partners\Panels\Admin\Resources\AgreementResource\Pages\ViewAgreement;

/**
 * Admin → Partners → Agreements (S4.22, PTR-06, ADR-042): agreement versions
 * with their start date, status (Draft, Published, In force, Replaced) and
 * signatures. Drafts are written per language (English needed, the others
 * optional) and changed through SaveAgreementDraft; the view page shows the
 * words as partners will see them and publishes (PublishAgreement), after
 * which the version can never change. Native inputs only (ADR-023). Needs
 * partners.agreements.manage.
 */
final class AgreementResource extends Resource
{
    /** Marks the screen for the help system (rendered by SharedPanelSetup). */
    public const string HELP_KEY = 'partners.admin.agreements';

    protected static ?string $model = Agreement::class;

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $slug = 'partners/agreements';

    protected static ?string $recordRouteKeyName = 'ulid';

    /** No global search: its results box is not CSP-safe (ADR-023). */
    protected static bool $isGloballySearchable = false;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static ?int $navigationSort = 30;

    public static function getModelLabel(): string
    {
        return __('partners.agreements.one');
    }

    public static function getPluralModelLabel(): string
    {
        return __('partners.agreements.title');
    }

    public static function getNavigationLabel(): string
    {
        return __('partners.agreements.title');
    }

    public static function getNavigationGroup(): string
    {
        return __('partners.nav.partners');
    }

    public static function canViewAny(): bool
    {
        return self::mayManage();
    }

    public static function canCreate(): bool
    {
        return self::mayManage();
    }

    public static function canView(Model $record): bool
    {
        return self::mayManage();
    }

    public static function canEdit(Model $record): bool
    {
        return self::mayManage() && $record instanceof Agreement && ! $record->isPublished();
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    /**
     * @return Builder<Agreement>
     */
    public static function getEloquentQuery(): Builder
    {
        return Agreement::query()->withCount('acceptances');
    }

    public static function form(Schema $schema): Schema
    {
        $sections = [
            Section::make(__('partners.agreements.version_section'))->key('version_section')->columns(2)->schema([
                Select::make('type')->label(__('partners.agreements.type'))->native()->required()
                    ->options(self::typeOptions())->default(AgreementType::Partner->value)->selectablePlaceholder(false),
                TextInput::make('version')->label(__('partners.agreements.version'))->required()
                    ->maxLength(SaveAgreementDraft::VERSION_MAX)->helperText(__('partners.agreements.version_hint')),
                DateTimePicker::make('effective_at')->label(__('partners.agreements.effective_at'))->native()->seconds(false)
                    ->required()->helperText(__('partners.agreements.effective_hint')),
                Toggle::make('requires_resign')->label(__('partners.agreements.requires_resign'))
                    ->helperText(__('partners.agreements.requires_resign_hint'))->default(true),
            ]),
        ];

        foreach (SaveAgreementDraft::locales() as $locale) {
            $english = $locale === 'en';
            $language = (string) __('core.locales.'.$locale);
            $sections[] = Section::make($english ? $language : __('partners.agreements.language_optional', ['language' => $language]))
                ->key('text_'.$locale)
                ->description($english ? (string) __('partners.agreements.format_hint') : null)
                ->schema([
                    Textarea::make("summary.{$locale}")->label(__('partners.agreements.summary'))->rows(5)
                        ->required($english)->maxLength(SaveAgreementDraft::SUMMARY[1]),
                    Textarea::make("body.{$locale}")->label(__('partners.agreements.body'))->rows(12)
                        ->required($english)->maxLength(SaveAgreementDraft::BODY_MAX),
                    Textarea::make("changes.{$locale}")->label(__('partners.agreements.changes'))->rows(3)
                        ->helperText($english ? (string) __('partners.agreements.changes_hint') : null)
                        ->maxLength(SaveAgreementDraft::CHANGES_MAX),
                ]);
        }

        return $schema->columns(1)->components($sections);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('effective_at', 'desc')
            ->paginated([25])
            ->defaultPaginationPageOption(25)
            ->columns([
                TextColumn::make('type')->label(__('partners.agreements.type'))
                    ->formatStateUsing(fn (AgreementType $state): string => $state->label()),
                TextColumn::make('version')->label(__('partners.agreements.version'))->weight('semibold'),
                TextColumn::make('effective_at')->label(__('partners.agreements.effective'))
                    ->formatStateUsing(fn (CarbonImmutable $state): string => self::lagos($state)),
                TextColumn::make('status')->label(__('partners.agreements.status'))->badge()
                    ->state(fn (Agreement $record): string => self::status($record))
                    ->formatStateUsing(fn (string $state): string => __('partners.agreements.statuses.'.$state))
                    ->color(fn (string $state): string => self::statusColour($state)),
                TextColumn::make('acceptances_count')->label(__('partners.agreements.signatures')),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
            ])
            ->recordUrl(fn (Agreement $record): string => self::getUrl('view', ['record' => $record]))
            ->emptyStateHeading(__('partners.agreements.empty'));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAgreements::route('/'),
            'create' => CreateAgreement::route('/create'),
            'view' => ViewAgreement::route('/{record}'),
            'edit' => EditAgreement::route('/{record}/edit'),
        ];
    }

    /**
     * draft, published (starts later), in_force or replaced. The version in force per type is read once per request.
     */
    public static function status(Agreement $agreement): string
    {
        if (! $agreement->isPublished()) {
            return 'draft';
        }
        if ($agreement->effective_at->isFuture()) {
            return 'published';
        }
        $current = once(fn (): array => array_map(
            fn (AgreementType $type): ?int => app(Agreements::class)->current($type)?->id,
            array_combine(array_map(fn (AgreementType $t): string => $t->value, AgreementType::cases()), AgreementType::cases()),
        ));

        return ($current[$agreement->type->value] ?? null) === $agreement->id ? 'in_force' : 'replaced';
    }

    public static function statusColour(string $status): string
    {
        return match ($status) {
            'in_force' => 'success',
            'published' => 'info',
            'draft' => 'warning',
            default => 'gray',
        };
    }

    /**
     * "8 Jan 2027, 9:00am" in Lagos time.
     */
    public static function lagos(CarbonImmutable $at): string
    {
        return $at->setTimezone(PublishAgreement::TIMEZONE)->translatedFormat('j M Y, g:ia');
    }

    /**
     * The form state of a draft; the start date in Lagos time.
     *
     * @return array<string, mixed>
     */
    public static function formState(Agreement $agreement): array
    {
        return [
            'type' => $agreement->type->value,
            'version' => $agreement->version,
            'effective_at' => $agreement->effective_at->setTimezone(PublishAgreement::TIMEZONE)->format('Y-m-d H:i'),
            'requires_resign' => $agreement->requires_resign,
            'summary' => $agreement->summary,
            'body' => $agreement->body,
            'changes' => $agreement->changes,
        ];
    }

    /**
     * Saves the form through SaveAgreementDraft; its errors land on the form fields.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public static function save(?Agreement $agreement, array $data): Agreement
    {
        $type = AgreementType::tryFrom(is_string($data['type'] ?? null) ? $data['type'] : '');
        if ($type === null || ! in_array($type, AgreementType::OFFERED, true)) {
            throw ValidationException::withMessages(['data.type' => __('partners.agreements.errors.type')]);
        }
        $at = $data['effective_at'] ?? null;

        try {
            return app(SaveAgreementDraft::class)->handle(self::actor(), $agreement, new AgreementData(
                type: $type,
                version: is_string($data['version'] ?? null) ? $data['version'] : '',
                summary: is_array($data['summary'] ?? null) ? $data['summary'] : [],
                body: is_array($data['body'] ?? null) ? $data['body'] : [],
                changes: is_array($data['changes'] ?? null) ? $data['changes'] : [],
                effectiveAt: is_string($at) && $at !== '' ? CarbonImmutable::parse($at, PublishAgreement::TIMEZONE) : null,
                requiresResign: (bool) ($data['requires_resign'] ?? false),
            ));
        } catch (ValidationException $e) {
            $messages = [];
            foreach ($e->errors() as $key => $errors) {
                $messages['data.'.$key] = $errors;
            }

            throw ValidationException::withMessages($messages);
        }
    }

    public static function actor(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    /**
     * @return array<string, string>
     */
    private static function typeOptions(): array
    {
        $options = [];
        foreach (AgreementType::OFFERED as $type) {
            $options[$type->value] = $type->label();
        }

        return $options;
    }

    private static function mayManage(): bool
    {
        $user = auth()->user();

        // The admin panel runs with no permission team, so can() is the platform check.
        return $user instanceof User && $user->can(SaveAgreementDraft::PERMISSION);
    }
}
