<?php

declare(strict_types=1);

use Livewire\Livewire;
use Modules\Offers\Panels\Partner\Resources\OfferResource;
use Modules\Offers\Panels\Partner\Resources\OfferResource\Pages\ListOffers;

it('lists the partner\'s deals and filters them by status', function () {
    $partner = $this->livePartner();
    $this->asPartnerUser($partner);
    $live = $this->offer($partner, ['title' => ['en' => 'Live deal']]);
    $draft = $this->offer($partner, ['title' => ['en' => 'Draft deal']], 'draft');
    $theirs = $this->offer($this->livePartner(), ['title' => ['en' => 'Their deal']]);

    Livewire::test(ListOffers::class)
        ->assertCanSeeTableRecords([$live, $draft])
        ->assertCanNotSeeTableRecords([$theirs])
        ->filterTable('status', 'draft')
        ->assertCanSeeTableRecords([$draft])
        ->assertCanNotSeeTableRecords([$live]);
});

it('loads the list in a few queries', function () {
    $partner = $this->livePartner();
    $this->asPartnerUser($partner);
    foreach (range(1, 8) as $i) {
        $this->offer($partner, ['title' => ['en' => "Deal {$i}"], 'limits' => ['budget_kobo' => 100000]]);
    }
    $url = OfferResource::getUrl('index', panel: 'partner', tenant: $partner);
    $this->get($url)->assertOk();

    $this->assertQueryCountBelow(12, fn () => $this->get($url)->assertOk()->assertSee('Deal 8'));
});
