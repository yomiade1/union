<?php

declare(strict_types=1);

function barChart(Tests\TestCase $test, array $items, string $caption = 'Money saved by month'): string
{
    return (string) (fn () => $this->blade('<x-ui.bar-chart :items="$items" :caption="$caption" />', ['items' => $items, 'caption' => $caption]))->call($test);
}

it('draws one bar per item and labels only the last one', function () {
    $html = barChart($this, [
        ['label' => 'Jan', 'value' => 50000, 'display' => '₦500'],
        ['label' => 'Feb', 'value' => 100000, 'display' => '₦1,000'],
        ['label' => 'Mar', 'value' => 25000, 'display' => '₦250'],
    ]);

    expect(substr_count($html, '<rect'))->toBe(3)
        ->and(substr_count($html, 'class="dim"'))->toBe(2)
        ->and(substr_count($html, 'class="val"'))->toBe(1)
        ->and($html)->toMatch('/<text class="val"[^>]*>₦250<\/text>/u')
        ->toContain('<title>Jan: ₦500</title>')
        ->toContain('<title>Mar: ₦250</title>')
        ->toContain('viewBox="0 0 264 84"')
        ->toContain('class="bars"')
        ->toContain('aria-hidden="true"')
        ->not->toContain('style=');
});

it('gives a zero bar the minimum height', function () {
    $html = barChart($this, [
        ['label' => 'Jan', 'value' => 0, 'display' => '₦0'],
        ['label' => 'Feb', 'value' => 0, 'display' => '₦0'],
    ]);

    preg_match_all('/<rect[^>]* height="([0-9.]+)"/', $html, $heights);

    expect($heights[1])->toBe(['4', '4']);
});

it('has a table with a caption for screen readers', function () {
    $html = barChart($this, [
        ['label' => 'Jan', 'value' => 0, 'display' => '₦0'],
        ['label' => 'Feb', 'value' => 100, 'display' => '₦1'],
    ], 'Money saved by month');

    expect($html)->toContain('<table class="sr">')
        ->toContain('<caption>Money saved by month</caption>')
        ->toContain('<td>Jan</td><td>₦0</td>')
        ->toContain('<td>Feb</td><td>₦1</td>');
});
