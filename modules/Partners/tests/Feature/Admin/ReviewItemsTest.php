<?php

declare(strict_types=1);

use Filament\Actions\Testing\TestAction;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Core\Audit\AuditEntry;
use Modules\Partners\Actions\RetireReviewItem;
use Modules\Partners\Actions\SaveReviewItem;
use Modules\Partners\Data\ReviewItemData;
use Modules\Partners\Models\RequirementSet;
use Modules\Partners\Models\ReviewItem;
use Modules\Partners\Panels\Admin\Resources\RequirementSetResource;
use Modules\Partners\Panels\Admin\Resources\RequirementSetResource\Pages\EditRequirementSet;
use Modules\Partners\Panels\Admin\Resources\RequirementSetResource\RelationManagers\ReviewItemsRelationManager;

function reviewItemsTable(RequirementSet $set): \Livewire\Features\SupportTesting\Testable
{
    return Livewire::test(ReviewItemsRelationManager::class, ['ownerRecord' => $set, 'pageClass' => EditRequirementSet::class]);
}

it('has the default checklist items after migrate', function () {
    $keys = fn (string $name): array => RequirementSet::query()->where('name', $name)->sole()
        ->reviewItems()->pluck('key')->all();

    expect($keys('Standard'))->toBe(['identity_confirmed', 'contact_reached', 'deal_fair', 'no_flags_open'])
        ->and($keys('Regulated businesses'))->toBe(['licence_valid'])
        ->and($keys('Group buy suppliers'))->toBe(['supply_capacity']);
    $revision = RequirementSet::query()->where('name', 'Standard')->sole()->revisions()->get()->last();
    expect(array_column($revision->snapshot['review_items'], 'key'))->toContain('deal_fair');
});

it('adds, changes and retires an item, bumping the version with a revision holding the items', function () {
    $this->asStaff(['partners.requirements.manage']);
    $set = $this->requirementSet([], priority: 300);

    reviewItemsTable($set)
        ->callAction(TestAction::make('create')->table(), data: ['key' => 'stock_seen', 'sort' => 3, 'label' => ['en' => 'Stock seen on a visit'], 'help' => ['en' => 'Ask for a photo.']])
        ->assertHasNoActionErrors();

    $item = ReviewItem::query()->where('requirement_set_id', $set->id)->sole();
    expect($item->label)->toBe(['en' => 'Stock seen on a visit'])
        ->and($item->help)->toBe(['en' => 'Ask for a photo.'])
        ->and($set->refresh()->version)->toBe(2)
        ->and($set->revisions()->get()->last()->snapshot['review_items'][0]['key'])->toBe('stock_seen');

    reviewItemsTable($set)
        ->mountAction(TestAction::make('edit')->table($item))
        ->assertActionDataSet(['label.en' => 'Stock seen on a visit'])
        ->fillForm(['label' => ['en' => 'Stock seen in the shop']])
        ->callMountedAction()
        ->assertHasNoActionErrors();
    expect($item->refresh()->label)->toBe(['en' => 'Stock seen in the shop'])->and($set->refresh()->version)->toBe(3);

    reviewItemsTable($set)
        ->mountAction(TestAction::make('retire')->table($item))
        ->assertMountedActionModalSee('Reviews opened from now on will not ask for it.')
        ->callMountedAction()
        ->assertHasNoActionErrors();
    expect($item->refresh()->retired_at)->not->toBeNull()
        ->and($set->refresh()->version)->toBe(4)
        ->and($set->revisions()->get()->last()->snapshot['review_items'])->toBe([]);

    reviewItemsTable($set)->assertSee('Retired')->assertActionHidden(TestAction::make('retire')->table($item));
});

it('keeps the key fixed once saved', function () {
    $staff = $this->asStaff(['partners.requirements.manage']);
    $set = $this->requirementSet([], priority: 300);
    $item = app(SaveReviewItem::class)->handle($staff, $set, new ReviewItemData('stock_seen', ['en' => 'Stock seen'], [], 0));

    expect(fn () => app(SaveReviewItem::class)->handle($staff, $set, new ReviewItemData('stock_checked', ['en' => 'Stock seen'], [], 0), $item))
        ->toThrow(ValidationException::class);
    expect($item->refresh()->key)->toBe('stock_seen');
});

it('needs an English label of 3 to 150 characters', function () {
    $staff = $this->asStaff(['partners.requirements.manage']);
    $set = $this->requirementSet([], priority: 300);

    foreach ([['yo' => 'Ọjà'], ['en' => 'ok'], ['en' => str_repeat('a', 151)]] as $label) {
        expect(fn () => app(SaveReviewItem::class)->handle($staff, $set, new ReviewItemData('stock_seen', $label, [], 0)))
            ->toThrow(ValidationException::class);
    }

    reviewItemsTable($set)
        ->callAction(TestAction::make('create')->table(), data: ['key' => 'no_label', 'sort' => 0, 'label' => ['en' => '']])
        ->assertHasActionErrors(['label.en']);
    expect(ReviewItem::query()->where('requirement_set_id', $set->id)->exists())->toBeFalse();
});

it('refuses staff without partners.requirements.manage', function () {
    $set = $this->requirementSet([], priority: 300);
    $item = ReviewItem::factory()->create(['requirement_set_id' => $set->id]);
    $staff = $this->asStaff(['partners.partners.view']);

    $this->get(RequirementSetResource::getUrl('edit', ['record' => $set]))->assertForbidden();
    expect(fn () => app(SaveReviewItem::class)->handle($staff, $set, new ReviewItemData('stock_seen', ['en' => 'Stock seen'], [], 0)))
        ->toThrow(AuthorizationException::class)
        ->and(fn () => app(RetireReviewItem::class)->handle($staff, $item))
        ->toThrow(AuthorizationException::class);
});

it('audits with allowed keys and no wording', function () {
    $staff = $this->asStaff(['partners.requirements.manage']);
    $set = $this->requirementSet([], priority: 300);
    $item = app(SaveReviewItem::class)->handle($staff, $set, new ReviewItemData('stock_seen', ['en' => 'Stock seen'], [], 0));
    app(RetireReviewItem::class)->handle($staff, $item);

    $saved = AuditEntry::query()->where('action', 'partners.review_item.saved')->sole();
    $retired = AuditEntry::query()->where('action', 'partners.review_item.retired')->sole();
    expect(array_keys($saved->meta))->toEqualCanonicalizing(['set', 'version', 'key'])
        ->and($saved->after['fields'])->toEqualCanonicalizing(['key', 'label'])
        ->and(json_encode([$saved->meta, $saved->after, $retired->meta]))->not->toContain('Stock seen')->not->toContain('***');
});
