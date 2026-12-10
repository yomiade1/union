<?php

declare(strict_types=1);

use Modules\Partners\Models\ReviewItem;
use Modules\Partners\Reviews\ResolvedReviewItem;
use Modules\Partners\Reviews\ReviewChecklist;

/**
 * @return list<string>
 */
function checklistKeys(array $items): array
{
    return array_map(fn (ResolvedReviewItem $i): string => $i->key, $items);
}

it('merges the items of matching sets by key, the highest priority set winning', function () {
    $low = $this->requirementSet([], priority: 10);
    $high = $this->requirementSet([], ['categories' => ['pharmacy']], priority: 200);
    $other = $this->requirementSet([], ['categories' => ['restaurant']], priority: 300);
    ReviewItem::factory()->create(['requirement_set_id' => $low->id, 'key' => 'identity_confirmed', 'label' => ['en' => 'Low label'], 'sort' => 1]);
    ReviewItem::factory()->create(['requirement_set_id' => $high->id, 'key' => 'identity_confirmed', 'label' => ['en' => 'High label'], 'help' => ['en' => 'Look at the CAC record.'], 'sort' => 1]);
    ReviewItem::factory()->create(['requirement_set_id' => $low->id, 'key' => 'contact_reached', 'label' => ['en' => 'Contact'], 'sort' => 0]);
    ReviewItem::factory()->create(['requirement_set_id' => $other->id, 'key' => 'menu_checked', 'label' => ['en' => 'Menu'], 'sort' => 0]);

    $items = ReviewChecklist::for($this->partner());

    expect(checklistKeys($items))->toContain('contact_reached', 'identity_confirmed')->not->toContain('menu_checked');
    $identity = collect($items)->firstWhere('key', 'identity_confirmed');
    expect($identity->label())->toBe('High label')->and($identity->help())->toBe('Look at the CAC record.');
    expect(array_search('contact_reached', checklistKeys($items), true))->toBeLessThan(array_search('identity_confirmed', checklistKeys($items), true));
});

it('leaves retired items out', function () {
    $set = $this->requirementSet([], priority: 500);
    ReviewItem::factory()->create(['requirement_set_id' => $set->id, 'key' => 'retired_item', 'retired_at' => now()]);
    ReviewItem::factory()->create(['requirement_set_id' => $set->id, 'key' => 'kept_item']);

    expect(checklistKeys(ReviewChecklist::for($this->partner())))->toContain('kept_item')->not->toContain('retired_item');
});

it('falls back to English when the locale has no label', function () {
    $set = $this->requirementSet([], priority: 500);
    ReviewItem::factory()->create(['requirement_set_id' => $set->id, 'key' => 'licence_valid', 'label' => ['en' => 'Licence is valid', 'yo' => 'Iwe-aṣẹ wulo']]);
    ReviewItem::factory()->create(['requirement_set_id' => $set->id, 'key' => 'stock_seen', 'label' => ['en' => 'Stock seen']]);
    $items = collect(ReviewChecklist::for($this->partner()));

    app()->setLocale('yo');

    expect($items->firstWhere('key', 'licence_valid')->label())->toBe('Iwe-aṣẹ wulo')
        ->and($items->firstWhere('key', 'stock_seen')->label())->toBe('Stock seen')
        ->and($items->firstWhere('key', 'stock_seen')->label('en'))->toBe('Stock seen');
});

it('reads the checklist in one query', function () {
    $set = $this->requirementSet([], priority: 500);
    ReviewItem::factory()->count(3)->create(['requirement_set_id' => $set->id]);
    $partner = $this->partner();

    $this->assertQueryCountBelow(2, fn () => ReviewChecklist::for($partner));
});
