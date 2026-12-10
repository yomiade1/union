<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use Livewire\Attributes\Url;
use Livewire\Livewire;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerReview;
use Modules\Partners\Panels\Admin\Resources\ReviewResource;
use Modules\Partners\Panels\Admin\Resources\ReviewResource\Pages\ListReviews;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2027-01-11 10:00', 'Africa/Lagos'));
});

/**
 * An open round for a new partner, due in $hours (negative: overdue).
 *
 * @param  array<string, mixed>  $attributes
 */
function queuedReview(array $attributes, int $hours, ?int $reviewerId = null): PartnerReview
{
    $partner = test()->partner([...$attributes, 'submitted_at' => now()->subDay(), 'review_due_at' => now()->addHours($hours)], 'submitted');

    return PartnerReview::factory()->create(['partner_id' => $partner->id, 'sla_due_at' => now()->addHours($hours), 'reviewer_id' => $reviewerId]);
}

it('lists open rounds sorted by due time, with an overdue badge', function () {
    $this->asReviewer();
    $later = queuedReview(['trading_name' => 'Later Pharmacy'], 30);
    $late = queuedReview(['trading_name' => 'Late Pharmacy'], -26);
    $soon = queuedReview(['trading_name' => 'Soon Pharmacy'], 3);
    $decided = queuedReview(['trading_name' => 'Decided Pharmacy'], 1);
    $decided->forceFill(['status' => 'decided'])->save();

    Livewire::test(ListReviews::class)
        ->assertCanSeeTableRecords([$late, $soon, $later], inOrder: true)
        ->assertCanNotSeeTableRecords([$decided])
        ->assertSee('Overdue by 1 day')
        ->assertSee('Due in 3 hours')
        ->assertSee('Not assigned');

    $this->get(ReviewResource::getUrl('index'))->assertOk()
        ->assertSee('data-help="partners.admin.reviews"', false);
    expect(ReviewResource::getNavigationBadge())->toBe('2');
});

it('filters by type, state, reviewer, flags and overdue, and keeps the search out of the URL', function () {
    $me = $this->asReviewer();
    $other = $this->staff(['core.admin.access', 'partners.applications.review']);
    $mine = queuedReview(['trading_name' => 'Mine Pharmacy', 'state' => 'KN', 'type' => 'chain'], 5, $me->id);
    $theirs = queuedReview(['trading_name' => 'Theirs Pharmacy', 'flags' => [['flag' => 'duplicate_cac', 'at' => now()->toIso8601String(), 'detail' => []]]], -2, $other->id);
    $nobody = queuedReview(['trading_name' => 'Nobody Pharmacy'], 8);

    Livewire::test(ListReviews::class)
        ->filterTable('type', 'chain')->assertCanSeeTableRecords([$mine])->assertCanNotSeeTableRecords([$theirs, $nobody])
        ->resetTableFilters()
        ->filterTable('state', 'KN')->assertCanSeeTableRecords([$mine])->assertCanNotSeeTableRecords([$theirs, $nobody])
        ->resetTableFilters()
        ->filterTable('reviewer', 'me')->assertCanSeeTableRecords([$mine])->assertCanNotSeeTableRecords([$theirs, $nobody])
        ->resetTableFilters()
        ->filterTable('reviewer', 'nobody')->assertCanSeeTableRecords([$nobody])->assertCanNotSeeTableRecords([$mine, $theirs])
        ->resetTableFilters()
        ->filterTable('reviewer', $other->ulid)->assertCanSeeTableRecords([$theirs])->assertCanNotSeeTableRecords([$mine, $nobody])
        ->resetTableFilters()
        ->filterTable('flags', 'high_risk')->assertCanSeeTableRecords([$theirs])->assertCanNotSeeTableRecords([$mine, $nobody])
        ->resetTableFilters()
        ->filterTable('overdue', '1')->assertCanSeeTableRecords([$theirs])->assertCanNotSeeTableRecords([$mine, $nobody])
        ->resetTableFilters()
        ->searchTable('nobody')->assertCanSeeTableRecords([$nobody])->assertCanNotSeeTableRecords([$mine, $theirs]);

    expect((new ReflectionProperty(ListReviews::class, 'tableSearch'))->getAttributes(Url::class))->toBe([]);
});

it('refuses staff without partners.applications.review', function () {
    $this->asStaff(['partners.partners.view']);

    $this->get(ReviewResource::getUrl('index'))->assertForbidden();
});

it('lists the queue in a fixed number of queries', function () {
    $this->asReviewer();
    foreach (range(1, 8) as $i) {
        queuedReview(['trading_name' => "Shop {$i}"], $i);
    }
    $reviews = PartnerReview::query()->withoutGlobalScopes()->get();
    Livewire::test(ListReviews::class);

    $this->assertQueryCountBelow(12, fn () => Livewire::test(ListReviews::class)->assertCanSeeTableRecords($reviews));
    expect(Partner::query()->withoutGlobalScopes()->count())->toBe(8);
});
