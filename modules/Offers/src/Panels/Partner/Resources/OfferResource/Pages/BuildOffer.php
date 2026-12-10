<?php

declare(strict_types=1);

namespace Modules\Offers\Panels\Partner\Resources\OfferResource\Pages;

use Carbon\CarbonImmutable;
use Closure;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use LogicException;
use Modules\Core\Taxonomy\Terms;
use Modules\Offers\Actions\SaveOfferField;
use Modules\Offers\Actions\SendOfferForReview;
use Modules\Offers\Data\OfferDraft;
use Modules\Offers\Enums\DiscountType;
use Modules\Offers\Enums\LimitPeriod;
use Modules\Offers\Enums\OfferType;
use Modules\Offers\Http\Controllers\Partner\PreviewController;
use Modules\Offers\Models\Offer;
use Modules\Offers\Panels\Partner\Resources\OfferResource;
use Modules\Offers\Rules\CostEstimator;
use Modules\Offers\Rules\Guardrails;
use Modules\Offers\Support\SavingText;
use Modules\Orgs\Enums\OrganisationStatus;
use Modules\Orgs\Enums\OrganisationType;
use Modules\Orgs\Models\Organisation;
use Modules\Orgs\Support\NigerianStates;
use Modules\Partners\Enums\LocationStatus;
use Modules\Partners\Locations\OpeningHours;
use Modules\Partners\Models\PartnerBrand;
use Modules\Partners\Models\PartnerLocation;
use Modules\Partners\Scopes\PartnerScope;

/**
 * The deal builder (S5.12, PTR-05, PARTNERS §5 Stage 3) at
 * /partner/{ulid}/deals/{offer}/build: Basics, Type and saving, Terms, Where,
 * When, Limits, Who and the cost estimate on the left, each input saved when
 * the person leaves it (SaveOfferField); guardrail errors and warnings and the
 * preview on the right; "Send for review" stays off while errors remain.
 * Money is typed in naira and kept in kobo; dates are Lagos time. Only the
 * record's key is in the Livewire snapshot.
 *
 * @property-read Schema $form
 */
final class BuildOffer extends Page
{
    use InteractsWithRecord;

    /** Marks the screen for the help system (rendered by SharedPanelSetup). */
    public const string HELP_KEY = 'offers.portal.builder';

    protected static string $resource = OfferResource::class;

    protected string $view = 'offers::panels.partner.builder';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    /** Members a month for the estimate (not saved). */
    public int $estimateMembers = 0;

    /** Read out by the polite status region after a save. */
    public string $announcement = '';

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
        abort_unless(OfferResource::mayManage() && $this->offer()->partner_id === OfferResource::tenant()->id, 404);
        $members = setting('offers.estimator.members');
        $this->estimateMembers = is_int($members) ? $members : 200;
        $this->form->fill($this->state());
    }

    public function getTitle(): string
    {
        return $this->offer()->title();
    }

    public function form(Schema $schema): Schema
    {
        $editable = $this->offer()->isEditable();
        $live = fn (Field $input, string $field, Closure $value): Field => $editable
            ? $input->live(onBlur: true)->afterStateUpdated(fn (mixed $state) => $this->saveField($field, $value($state)))
            : $input->disabled();
        $naira = fn (string $name, string $field): Field => $live(TextInput::make($name)->label(__('offers.builder.fields.'.$name))
            ->prefix('₦')->inputMode('decimal')->maxLength(15), $field, fn (mixed $s): int|string|null => self::kobo($s));
        $locales = array_values(array_filter(self::locales(), fn (string $l): bool => $l !== 'en'));

        return $schema->statePath('data')->components([
            Section::make(__('offers.builder.sections.basics'))->key('basics')->schema([
                $live(Select::make('brand_id')->label(__('offers.builder.fields.brand'))->native()->options(fn (): array => $this->brands()), 'brand_id', fn ($s) => $s),
                $live(Select::make('category')->label(__('offers.builder.fields.category'))->native()->required()
                    ->options(fn (): array => app(Terms::class)->options('offer_category')), 'category', fn ($s) => $s),
                $live(TextInput::make('title_en')->label(__('offers.builder.fields.title'))->required()->maxLength(Guardrails::TITLE_MAX)
                    ->helperText(__('offers.builder.hints.title')), 'title', fn ($s) => $this->texts('title', 'en', $s)),
                $live(Textarea::make('summary_en')->label(__('offers.builder.fields.summary'))->rows(2)->maxLength(SaveOfferField::TEXT_MAX['summary']),
                    'summary', fn ($s) => $this->texts('summary', 'en', $s)),
            ]),
            Section::make(__('offers.builder.sections.saving'))->key('saving')->schema([
                $live(Radio::make('type')->label(__('offers.builder.fields.type'))->required()
                    ->options(collect(OfferType::cases())->mapWithKeys(fn (OfferType $t): array => [$t->value => $t->label()])->all())
                    ->disableOptionWhen(fn (string $value): bool => ! (OfferType::tryFrom($value)?->available() ?? false))
                    ->descriptions([OfferType::MemberPrice->value => __('offers.builder.hints.member_price'), OfferType::Referral->value => __('offers.builder.hints.later')]),
                    'type', fn ($s) => $s),
                $live(Radio::make('discount_type')->label(__('offers.builder.fields.discount_type'))->required()
                    ->options(collect(DiscountType::cases())->mapWithKeys(fn (DiscountType $d): array => [$d->value => __('offers.builder.discount_types.'.$d->value)])->all()),
                    'discount_type', fn ($s) => $s),
                $live(TextInput::make('discount_percent')->label(__('offers.builder.fields.discount_percent'))->suffix('%')->inputMode('decimal')->maxLength(6)
                    ->visible(fn (Get $get): bool => $get('discount_type') === DiscountType::Percent->value), 'discount_bps', fn ($s) => self::bps($s)),
                $naira('discount_naira', 'discount_kobo')->visible(fn (Get $get): bool => in_array($get('discount_type'), [DiscountType::Amount->value, DiscountType::FixedPrice->value], true)),
                $naira('normal_price_naira', 'normal_price_kobo')->visible(fn (Get $get): bool => $get('discount_type') === DiscountType::FixedPrice->value),
                $naira('max_discount_naira', 'max_discount_kobo')->visible(fn (Get $get): bool => $get('discount_type') === DiscountType::Percent->value),
                $naira('min_spend_naira', 'min_spend_kobo'),
                $live(TextInput::make('static_code')->label(__('offers.builder.fields.static_code'))->maxLength(20)
                    ->visible(fn (Get $get): bool => $get('type') === OfferType::InstoreStatic->value), 'static_code', fn ($s) => $s),
                $live(TextInput::make('link_url')->label(__('offers.builder.fields.link_url'))->url()->maxLength(500)
                    ->visible(fn (Get $get): bool => $get('type') === OfferType::OnlineLink->value), 'link_url', fn ($s) => $s),
            ]),
            Section::make(__('offers.builder.sections.terms'))->key('terms')->schema([
                $live(Textarea::make('terms_en')->label(__('offers.builder.fields.terms'))->rows(4), 'terms', fn ($s) => $this->texts('terms', 'en', $s)),
                $live(Textarea::make('exclusions_en')->label(__('offers.builder.fields.exclusions'))->rows(3)
                    ->helperText(__('offers.builder.hints.exclusions')), 'exclusions', fn ($s) => $this->texts('exclusions', 'en', $s)),
                Section::make(__('offers.builder.sections.languages'))->key('languages')->collapsed()->schema(array_merge(...array_map(fn (string $l): array => [
                    $live(TextInput::make("title_{$l}")->label(__('offers.builder.fields.title_in', ['language' => __('core.locales.'.$l)]))->maxLength(Guardrails::TITLE_MAX),
                        'title', fn ($s) => $this->texts('title', $l, $s)),
                    $live(Textarea::make("terms_{$l}")->label(__('offers.builder.fields.terms_in', ['language' => __('core.locales.'.$l)]))->rows(3),
                        'terms', fn ($s) => $this->texts('terms', $l, $s)),
                ], $locales))),
            ]),
            Section::make(__('offers.builder.sections.where'))->key('where')->schema([
                $live(Checkbox::make('all_locations')->label(__('offers.builder.fields.all_locations')), 'all_locations', fn ($s) => $s === true),
                $live(CheckboxList::make('locations')->label(__('offers.builder.fields.locations'))->options(fn (): array => $this->shops())
                    ->visible(fn (Get $get): bool => $get('all_locations') !== true), 'locations', fn ($s) => is_array($s) ? $s : []),
            ]),
            Section::make(__('offers.builder.sections.when'))->key('when')->schema([
                $live(TextInput::make('starts_at')->label(__('offers.builder.fields.starts_at'))->type('datetime-local'), 'starts_at', fn ($s) => self::lagos($s)),
                $live(TextInput::make('ends_at')->label(__('offers.builder.fields.ends_at'))->type('datetime-local'), 'ends_at', fn ($s) => self::lagos($s)),
                ...array_merge(...array_map(fn (string $day): array => [
                    $live(TextInput::make("schedule_{$day}_from")->label(__('offers.builder.days.'.$day).' '.__('offers.builder.fields.from'))->type('time'),
                        'schedule', fn () => $this->schedule()),
                    $live(TextInput::make("schedule_{$day}_to")->label(__('offers.builder.days.'.$day).' '.__('offers.builder.fields.to'))->type('time'),
                        'schedule', fn () => $this->schedule()),
                ], OpeningHours::DAYS)),
            ])->description(__('offers.builder.hints.when')),
            Section::make(__('offers.builder.sections.limits'))->key('limits')->schema([
                $live(TextInput::make('limit_count')->label(__('offers.builder.fields.limit_count'))->inputMode('numeric')->maxLength(7), 'limits', fn () => $this->limits()),
                $live(Select::make('limit_period')->label(__('offers.builder.fields.limit_period'))->native()
                    ->options(collect(LimitPeriod::cases())->mapWithKeys(fn (LimitPeriod $p): array => [$p->value => __('offers.builder.periods.'.$p->value)])->all()),
                    'limits', fn () => $this->limits()),
                $live(TextInput::make('limit_day')->label(__('offers.builder.fields.limit_day'))->inputMode('numeric')->maxLength(7), 'limits', fn () => $this->limits()),
                $live(TextInput::make('limit_total')->label(__('offers.builder.fields.limit_total'))->inputMode('numeric')->maxLength(7), 'limits', fn () => $this->limits()),
                $live(TextInput::make('limit_budget')->label(__('offers.builder.fields.limit_budget'))->prefix('₦')->inputMode('decimal')->maxLength(15)
                    ->helperText(__('offers.builder.hints.budget')), 'limits', fn () => $this->limits()),
            ]),
            Section::make(__('offers.builder.sections.who'))->key('who')->schema([
                $live(CheckboxList::make('unions')->label(__('offers.builder.fields.unions'))->options(fn (): array => self::unions())
                    ->helperText(__('offers.builder.hints.all_unions')), 'targeting', fn () => $this->targeting()),
                $live(CheckboxList::make('branches')->label(__('offers.builder.fields.branches'))->options(fn (Get $get): array => self::branches($get('unions')))
                    ->visible(fn (Get $get): bool => is_array($get('unions')) && $get('unions') !== []), 'targeting', fn () => $this->targeting()),
                $live(CheckboxList::make('states')->label(__('offers.builder.fields.states'))->options(NigerianStates::options())->columns(3),
                    'targeting', fn () => $this->targeting()),
            ]),
            Section::make(__('offers.builder.sections.estimate'))->key('estimate')->schema([
                $naira('estimate_spend_naira', 'estimate_spend_kobo'),
            ]),
        ]);
    }

    /**
     * "Send for review".
     */
    public function send(): void
    {
        try {
            app(SendOfferForReview::class)->handle(OfferResource::actor(), $this->offer());
        } catch (AuthorizationException) {
            abort(403);
        } catch (LogicException) {
            Notification::make()->danger()->title(__('offers.portal.cannot'))->send();

            return;
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                $this->addError('data.'.$field, (string) ($messages[0] ?? ''));
            }
            Notification::make()->danger()->title(__('offers.builder.fix_first'))->send();

            return;
        }
        Notification::make()->success()->title(__('offers.builder.sent'))->send();
        $this->redirect(OfferResource::getUrl('index'));
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $offer = $this->offer();
        $draft = OfferDraft::fromOffer($offer);
        $result = app(Guardrails::class)->check($draft, OfferResource::tenant());
        $estimator = app(CostEstimator::class);

        return [
            'editable' => $offer->isEditable(),
            'errors' => $result->errors,
            'warnings' => $result->warnings,
            'estimate' => $estimator->estimate($draft, max(1, $this->estimateMembers), $estimator->averageSpend($draft))->text(),
            'saving' => SavingText::of($offer),
            // The reviewer's note when the deal came back (S5.14).
            'note' => in_array($offer->status->value, ['changes_requested', 'rejected'], true) ? $offer->review_note : null,
            'rejected' => $offer->status->value === 'rejected',
            'previewPage' => PreviewController::url(OfferResource::tenant(), $offer),
            'previewRow' => PreviewController::url(OfferResource::tenant(), $offer, 'row'),
        ];
    }

    private function saveField(string $field, mixed $value): void
    {
        $this->resetErrorBag();
        try {
            $this->record = app(SaveOfferField::class)->handle(OfferResource::actor(), $this->offer(), $field, $value);
        } catch (AuthorizationException) {
            abort(403);
        } catch (LogicException) {
            Notification::make()->danger()->title(__('offers.portal.cannot'))->send();

            return;
        } catch (ValidationException $e) {
            foreach ($e->errors() as $key => $messages) {
                $this->addError('data.'.self::inputOf((string) $key), (string) ($messages[0] ?? ''));
            }

            return;
        }
        $this->announcement = __('offers.builder.saved');
    }

    /**
     * The input that shows an error for a field.
     */
    private static function inputOf(string $field): string
    {
        return match (true) {
            $field === 'title', $field === 'terms', $field === 'summary', $field === 'exclusions' => $field.'_en',
            $field === 'discount_bps' => 'discount_percent',
            str_ends_with($field, '_kobo') => str_replace('_kobo', '_naira', $field),
            str_starts_with($field, 'schedule') => 'schedule_mon_from',
            str_starts_with($field, 'limits') => 'limit_count',
            str_starts_with($field, 'targeting') => 'unions',
            default => $field,
        };
    }

    /**
     * The form's starting state from the deal.
     *
     * @return array<string, mixed>
     */
    private function state(): array
    {
        $offer = $this->offer();
        $naira = fn (?int $kobo): ?string => $kobo === null ? null : rtrim(rtrim(number_format($kobo / 100, 2, '.', ''), '0'), '.');
        $state = [
            'brand_id' => $offer->brand_id,
            'category' => $offer->category->slug ?? null,
            'type' => $offer->type->value,
            'discount_type' => $offer->discount_type->value,
            'discount_percent' => $offer->discount_bps === null ? null : SavingText::percent($offer->discount_bps),
            'discount_naira' => $naira($offer->discount_kobo),
            'normal_price_naira' => $naira($offer->normal_price_kobo),
            'max_discount_naira' => $naira($offer->max_discount_kobo),
            'min_spend_naira' => $naira($offer->min_spend_kobo),
            'estimate_spend_naira' => $naira($offer->estimate_spend_kobo),
            'static_code' => $offer->static_code,
            'link_url' => $offer->link_url,
            'all_locations' => $offer->all_locations,
            'locations' => $offer->chosenLocations()->pluck('partner_locations.id')->map(fn (mixed $id): string => (string) $id)->all(),
            'starts_at' => $offer->starts_at?->setTimezone(OpeningHours::TIMEZONE)->format('Y-m-d\TH:i'),
            'ends_at' => $offer->ends_at?->setTimezone(OpeningHours::TIMEZONE)->format('Y-m-d\TH:i'),
            'limit_count' => $offer->limits['per_member']['count'] ?? null,
            'limit_period' => $offer->limits['per_member']['period'] ?? LimitPeriod::Ever->value,
            'limit_day' => $offer->limits['per_day'] ?? null,
            'limit_total' => $offer->limits['total'] ?? null,
            'limit_budget' => $naira(isset($offer->limits['budget_kobo']) ? (int) $offer->limits['budget_kobo'] : null),
            'unions' => $offer->targeting['unions'] ?? [],
            'branches' => $offer->targeting['branches'] ?? [],
            'states' => $offer->targeting['states'] ?? [],
        ];
        foreach (self::locales() as $locale) {
            foreach (['title', 'summary', 'terms', 'exclusions'] as $column) {
                $state["{$column}_{$locale}"] = $offer->getAttribute($column)[$locale] ?? null;
            }
        }
        foreach (OpeningHours::DAYS as $day) {
            $span = $offer->schedule[$day][0] ?? null;
            $state["schedule_{$day}_from"] = $span[0] ?? null;
            $state["schedule_{$day}_to"] = $span[1] ?? null;
        }

        return $state;
    }

    /**
     * The deal's texts of a column with one locale changed.
     *
     * @return array<string, string|null>
     */
    private function texts(string $column, string $locale, mixed $value): array
    {
        $texts = $this->offer()->getAttribute($column);
        $texts = is_array($texts) ? $texts : [];
        $texts[$locale] = is_string($value) ? $value : null;

        return $texts;
    }

    /**
     * @return array<string, list<array{0: string, 1: string}>>
     */
    private function schedule(): array
    {
        $out = [];
        foreach (OpeningHours::DAYS as $day) {
            $from = $this->data["schedule_{$day}_from"] ?? null;
            $to = $this->data["schedule_{$day}_to"] ?? null;
            if (is_string($from) && $from !== '' && is_string($to) && $to !== '') {
                $out[$day] = [[substr($from, 0, 5), substr($to, 0, 5)]];
            }
        }

        return $out;
    }

    /**
     * @return array<string, mixed>
     */
    private function limits(): array
    {
        $value = fn (string $key): mixed => ($this->data[$key] ?? null) === '' ? null : ($this->data[$key] ?? null);
        $count = $value('limit_count');

        return array_filter([
            'per_member' => $count === null ? null : ['count' => $count, 'period' => $value('limit_period') ?? LimitPeriod::Ever->value],
            'per_day' => $value('limit_day'),
            'total' => $value('limit_total'),
            'budget_kobo' => self::kobo($value('limit_budget')),
        ], fn (mixed $v): bool => $v !== null);
    }

    /**
     * @return array<string, list<string>>
     */
    private function targeting(): array
    {
        $list = fn (string $key): array => array_values(array_filter(is_array($this->data[$key] ?? null) ? $this->data[$key] : [], 'is_string'));

        return ['unions' => $list('unions'), 'branches' => $list('branches'), 'states' => $list('states')];
    }

    /**
     * Naira typed (commas and a ₦ allowed) as kobo, null when empty; a value that is not money is sent on as text.
     */
    public static function kobo(mixed $typed): int|string|null
    {
        $text = is_scalar($typed) ? str_replace([',', '₦', ' '], '', (string) $typed) : '';
        if ($text === '') {
            return null;
        }
        if (preg_match('/^\d{1,12}(\.\d{1,2})?$/', $text) !== 1) {
            return 'x';
        }
        [$whole, $fraction] = explode('.', $text.'.');

        return (int) $whole * 100 + (int) str_pad(substr($fraction, 0, 2), 2, '0');
    }

    /**
     * "15" or "12.5" percent as basis points, null when empty.
     */
    public static function bps(mixed $typed): int|string|null
    {
        $text = is_scalar($typed) ? str_replace(['%', ' '], '', (string) $typed) : '';
        if ($text === '') {
            return null;
        }
        if (preg_match('/^\d{1,3}(\.\d{1,2})?$/', $text) !== 1) {
            return 'x';
        }
        [$whole, $fraction] = explode('.', $text.'.');

        return (int) $whole * 100 + (int) str_pad(substr($fraction, 0, 2), 2, '0');
    }

    /**
     * A datetime-local value read as Lagos time.
     */
    public static function lagos(mixed $typed): ?CarbonImmutable
    {
        if (! is_string($typed) || preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $typed) !== 1) {
            return null;
        }
        $at = CarbonImmutable::createFromFormat('Y-m-d\TH:i', $typed, OpeningHours::TIMEZONE);

        return $at instanceof CarbonImmutable ? $at : null;
    }

    /**
     * Active unions: ulid => name.
     *
     * @return array<string, string>
     */
    public static function unions(): array
    {
        /** @var array<string, string> */
        return Organisation::unscoped()->where('type', OrganisationType::Union->value)->where('status', OrganisationStatus::Active->value)
            ->orderBy('name')->pluck('name', 'ulid')->all();
    }

    /**
     * Active branches and councils under the chosen unions: ulid => name.
     *
     * @return array<string, string>
     */
    public static function branches(mixed $unions): array
    {
        $ulids = array_values(array_filter(is_array($unions) ? $unions : [], 'is_string'));
        $paths = Organisation::unscoped()->whereIn('ulid', $ulids)->pluck('path')->all();
        if ($paths === []) {
            return [];
        }

        /** @var array<string, string> */
        return Organisation::unscoped()->whereIn('type', [OrganisationType::Council->value, OrganisationType::Branch->value])
            ->where('status', OrganisationStatus::Active->value)
            ->where(function ($q) use ($paths): void {
                foreach ($paths as $path) {
                    $q->orWhere('path', 'like', $path.'%');
                }
            })
            ->orderBy('name')->pluck('name', 'ulid')->all();
    }

    /**
     * @return list<string>
     */
    private static function locales(): array
    {
        $locales = setting('core.locales');

        return is_array($locales) ? array_values(array_filter($locales, 'is_string')) : ['en'];
    }

    /**
     * @return array<int, string>
     */
    private function brands(): array
    {
        /** @var array<int, string> */
        return PartnerBrand::query()->withoutGlobalScope(PartnerScope::class)->where('partner_id', $this->offer()->partner_id)
            ->orderBy('name')->pluck('name', 'id')->all();
    }

    /**
     * @return array<string, string>
     */
    private function shops(): array
    {
        return PartnerLocation::query()->withoutGlobalScope(PartnerScope::class)->where('partner_id', $this->offer()->partner_id)
            ->where('status', LocationStatus::Active->value)->orderBy('name')->pluck('name', 'id')
            ->mapWithKeys(fn (mixed $name, int|string $id): array => [(string) $id => (string) $name])->all();
    }

    private function offer(): Offer
    {
        $record = $this->getRecord();
        if (! $record instanceof Offer) {
            throw new LogicException('Expected a deal.');
        }

        return $record;
    }
}
