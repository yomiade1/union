<?php

declare(strict_types=1);

use Illuminate\View\ViewException;

function tabItems(): array
{
    return [
        ['key' => 'home', 'label' => 'Home', 'href' => '/home', 'icon' => 'home'],
        ['key' => 'deals', 'label' => 'Deals', 'href' => '/deals', 'icon' => 'tag'],
        ['key' => 'card', 'label' => 'Card', 'href' => '/card', 'icon' => 'qr'],
        ['key' => 'wallet', 'label' => 'Wallet', 'href' => '/wallet', 'icon' => 'wallet'],
        ['key' => 'me', 'label' => 'Me', 'href' => '/me', 'icon' => 'user'],
    ];
}

it('marks the current tab and draws the centre tab', function () {
    $html = (string) $this->blade('<x-ui.tab-bar :items="$items" current="deals" />', ['items' => tabItems()]);

    expect($html)->toContain('<nav class="tabbar" aria-label="Main">')
        ->toMatch('#<a href="/deals" class="tab"\s+aria-current="page"#')
        ->toMatch('#<a href="/card" class="tab tab-card"\s*>#')
        ->toContain('<span class="tab-ic">')
        ->and(substr_count($html, 'aria-current'))->toBe(1)
        ->and(substr_count($html, 'tab-card'))->toBe(1);
});

it('needs five tabs', function () {
    $this->blade('<x-ui.tab-bar :items="$items" />', ['items' => array_slice(tabItems(), 0, 4)]);
})->throws(ViewException::class, 'exactly five items');

it('shows the brand mark, messages and help on top-level screens', function () {
    app(Modules\Core\Actions\UpdateSetting::class)->handle('system', 'brand.short_name', 'Union');

    $this->blade('<x-ui.top-bar messages="/inbox" :unread="2" help="/help" />')
        ->assertSee('<span class="mark" aria-hidden="true">U</span>', false)
        ->assertSee('aria-label="Messages, 2 unread"', false)
        ->assertSee('aria-label="Help"', false)
        ->assertDontSee('<h1', false);
});

it('shows back, the title as the h1 and help on pushed screens', function () {
    $this->blade('<x-ui.top-bar title="Deal details" back="/deals" help="/help" />')
        ->assertSee('aria-label="Back"', false)
        ->assertSee('<h1 class="tt" tabindex="-1">Deal details</h1>', false)
        ->assertSee('aria-label="Help"', false)
        ->assertDontSee('class="mark"', false);
});

it('renders the stepper and the steps timeline', function () {
    $this->blade('<x-ui.stepper :current="2" :total="3" />')
        ->assertSee('Step 2 of 3')
        ->assertSee('--p:67%', false);

    $html = (string) $this->blade('<x-ui.steps :items="$items" />', ['items' => [
        ['state' => 'done', 'title' => 'Phone confirmed'],
        ['state' => 'now', 'title' => 'Union checking', 'meta' => 'Usually less than 24 hours.'],
        ['state' => 'todo', 'title' => 'Start saving'],
    ]]);
    expect($html)->toContain('<li class="done">')->toContain('(in progress)')->toContain('Usually less than 24 hours.');

    $this->blade('<x-ui.steps :numbered="true" :items="[[\'title\' => \'Show the code\']]" />')
        ->assertSee('class="steps nums"', false)
        ->assertSee('>1</span>', false);
});
