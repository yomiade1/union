<?php

declare(strict_types=1);

it('renders cards and ruled lists with lead, meta, trail and a chevron for links', function () {
    $html = (string) $this->blade(<<<'BLADE'
        <x-ui.list>
            <x-ui.list-item title="Medicines" meta="1.2 km away" href="/deals/1">
                <x-slot:lead><x-ui.tile icon="tag" variant="accent" /></x-slot:lead>
            </x-ui.list-item>
            <x-ui.list-item title="MTN data" :unread="true">
                <x-slot:trail><x-ui.badge variant="success">Sent</x-ui.badge></x-slot:trail>
            </x-ui.list-item>
        </x-ui.list>
        BLADE);

    expect($html)->toContain('<ul class="list">')
        ->toContain('<a href="/deals/1" class="li">')
        ->toContain('class="tile tile-accent"')
        ->toContain('<span class="li-m">1.2 km away</span>')
        ->toContain('#i-chev-r')
        ->toContain('class="unread"')
        ->toContain('(new)')
        ->toContain('class="badge badge-success"');

    $this->blade('<x-ui.card title="Your wallet">Credits</x-ui.card>')
        ->assertSee('<h2 class="h3">Your wallet</h2>', false);
});

it('shows initials in an avatar', function () {
    $this->blade('<x-ui.avatar name="Amaka Okafor" />')->assertSee('>AO</span>', false);
    $this->blade('<x-ui.avatar name="ọlá" />')->assertSee('>Ọ</span>', false);
});

it('marks a chip as pressed or not', function () {
    $this->blade('<x-ui.chip :pressed="true">All</x-ui.chip>')->assertSee('aria-pressed="true"', false);
    $this->blade('<x-ui.chip>Food</x-ui.chip>')->assertSee('aria-pressed="false"', false);
});

it('formats kobo as naira, struck through for a normal price', function () {
    $this->blade('<x-ui.money :kobo="168000" />')->assertSee('₦1,680');
    $this->blade('<x-ui.money :kobo="200000" :strike="true" />')
        ->assertSee('<s class="strike num">', false)
        ->assertSee('Normal price');
    $this->blade('<x-ui.saving :kobo="32000" />')->assertSee('You save ₦320');
});

it('renders key-value details and a copy row', function () {
    $this->blade('<x-ui.key-value :items="[\'Ends\' => \'31 Jan 2027\']" />')
        ->assertSee('<div><dt>Ends</dt><dd>31 Jan 2027</dd></div>', false);

    $this->blade('<x-ui.copy-row value="0123 456 789" label="account number" />')
        ->assertSee('x-data="copyRow"', false)
        ->assertSee('aria-label="Copy account number"', false)
        ->assertSee('0123 456 789');
});
