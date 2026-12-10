<?php

declare(strict_types=1);

namespace Modules\Partners\Panels\Admin\Resources\RequirementSetResource\RelationManagers;

use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Modules\Core\Translation\Catalogue;
use Modules\Partners\Actions\RetireReviewItem;
use Modules\Partners\Actions\SaveReviewItem;
use Modules\Partners\Data\ReviewItemData;
use Modules\Partners\Models\Requirement;
use Modules\Partners\Models\RequirementSet;
use Modules\Partners\Models\ReviewItem;
use Modules\Partners\Panels\Admin\Resources\RequirementSetResource;

/**
 * The review checklist of a set, on its edit page after the requirements
 * (S5.02): add, change and retire through SaveReviewItem and RetireReviewItem.
 * The key is fixed once saved; order is the `sort` number. Retired items stay
 * in the list with a badge.
 */
final class ReviewItemsRelationManager extends RelationManager
{
    protected static string $relationship = 'reviewItems';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('partners.admin.review_items.title');
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return RequirementSetResource::canEdit($ownerRecord);
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        $texts = [];
        foreach (Catalogue::locales() as $locale) {
            $language = __('core.locales.'.$locale);
            $texts[] = TextInput::make("label.{$locale}")
                ->label(__('partners.admin.review_items.label_in', ['language' => $language]))
                ->required($locale === 'en')
                ->minLength($locale === 'en' ? SaveReviewItem::LABEL_MIN : null)
                ->maxLength(SaveReviewItem::LABEL_MAX);
            $texts[] = Textarea::make("help.{$locale}")
                ->label(__('partners.admin.review_items.help_in', ['language' => $language]))
                ->maxLength(SaveReviewItem::HELP_MAX)->rows(2);
        }

        return $schema->columns(2)->components([
            TextInput::make('key')->label(__('partners.admin.review_items.key'))
                ->helperText(__('partners.admin.review_items.key_hint'))
                ->required()->maxLength(Requirement::KEY_MAX)->regex(Requirement::KEY_PATTERN)
                ->disabledOn('edit'),
            TextInput::make('sort')->label(__('partners.admin.review_items.sort'))
                ->integer()->minValue(0)->maxValue(10000)->required()->default(0),
            Section::make(__('partners.admin.review_items.texts'))
                ->columnSpanFull()
                ->schema($texts),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->modelLabel(__('partners.admin.review_items.one'))
            ->pluralModelLabel(__('partners.admin.review_items.title'))
            ->emptyStateHeading(__('partners.admin.review_items.none'))
            ->columns([
                TextColumn::make('sort')->label(__('partners.admin.review_items.sort')),
                TextColumn::make('label')->label(__('partners.admin.review_items.label'))->wrap()
                    ->state(fn (ReviewItem $record): string => self::label($record))
                    ->description(fn (ReviewItem $record): string => $record->key),
                TextColumn::make('retired_at')->label(__('partners.admin.requirements.status'))->badge()->color('gray')
                    ->formatStateUsing(fn (): string => __('partners.admin.requirements.retired')),
            ])
            ->headerActions([
                CreateAction::make()
                    ->label(__('partners.admin.review_items.add'))
                    ->modalHeading(__('partners.admin.review_items.add'))
                    ->modalWidth(Width::TwoExtraLarge)
                    ->using(fn (array $data): ReviewItem => $this->save(null, $data)),
            ])
            ->recordActions([
                EditAction::make()
                    ->modalWidth(Width::TwoExtraLarge)
                    ->visible(fn (ReviewItem $record): bool => $record->retired_at === null)
                    ->mutateRecordDataUsing(fn (array $data, ReviewItem $record): array => self::formState($record))
                    ->using(fn (ReviewItem $record, array $data): ReviewItem => $this->save($record, $data)),
                Action::make('retire')
                    ->label(__('partners.admin.requirements.retire'))
                    ->color('danger')
                    ->visible(fn (ReviewItem $record): bool => $record->retired_at === null)
                    ->requiresConfirmation()
                    ->modalHeading(__('partners.admin.review_items.retire_heading'))
                    ->modalDescription(__('partners.admin.review_items.retire_effect'))
                    ->modalSubmitActionLabel(__('partners.admin.requirements.retire'))
                    ->action(function (ReviewItem $record): void {
                        app(RetireReviewItem::class)->handle(RequirementSetResource::actor(), $record);
                        Notification::make()->success()
                            ->title(__('partners.admin.review_items.retired_done', ['label' => self::label($record)]))
                            ->send();
                    }),
            ]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function formState(ReviewItem $item): array
    {
        $state = ['key' => $item->key, 'sort' => $item->sort, 'label' => [], 'help' => []];
        foreach (Catalogue::locales() as $locale) {
            $state['label'][$locale] = $item->label[$locale] ?? null;
            $state['help'][$locale] = $item->help[$locale] ?? null;
        }

        return $state;
    }

    private static function label(ReviewItem $item): string
    {
        return $item->label[app()->getLocale()] ?? $item->label['en'] ?? $item->key;
    }

    /**
     * Saves through SaveReviewItem; its errors land on the form fields.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    private function save(?ReviewItem $item, array $data): ReviewItem
    {
        $set = $this->getOwnerRecord();
        abort_unless($set instanceof RequirementSet, 404);

        try {
            return app(SaveReviewItem::class)->handle(RequirementSetResource::actor(), $set, new ReviewItemData(
                key: $item !== null ? $item->key : (is_string($data['key'] ?? null) ? trim($data['key']) : ''),
                label: self::texts($data['label'] ?? []),
                help: self::texts($data['help'] ?? []),
                sort: is_numeric($data['sort'] ?? null) ? (int) $data['sort'] : 0,
            ), $item);
        } catch (ValidationException $e) {
            $messages = [];
            foreach ($e->errors() as $key => $errors) {
                $messages['mountedActions.0.data.'.($key === 'label' ? 'label.en' : $key)] = $errors;
            }

            throw ValidationException::withMessages($messages);
        }
    }

    /**
     * @return array<string, string>
     */
    private static function texts(mixed $texts): array
    {
        $clean = [];
        foreach (is_array($texts) ? $texts : [] as $locale => $text) {
            if (is_string($locale) && in_array($locale, Catalogue::locales(), true) && is_string($text) && trim($text) !== '') {
                $clean[$locale] = $text;
            }
        }

        return $clean;
    }
}
