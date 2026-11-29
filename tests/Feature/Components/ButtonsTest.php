<?php

declare(strict_types=1);

use Illuminate\View\ViewException;

it('renders each button variant and size', function (string $variant) {
    $this->blade('<x-ui.button :variant="$variant">Pay</x-ui.button>', ['variant' => $variant])
        ->assertSee('class="btn btn-'.$variant.'"', false)
        ->assertSee('type="button"', false)
        ->assertSee('Pay');
})->with(['primary', 'accent', 'outline', 'ghost', 'danger']);

it('draws a small button', function () {
    $this->blade('<x-ui.button size="sm" variant="outline">Small</x-ui.button>')->assertSee('btn btn-outline btn-sm', false);
});

it('disables a loading button and marks it busy', function () {
    $html = (string) $this->blade('<x-ui.button type="submit" :loading="true">Send code</x-ui.button>');

    expect($html)->toContain('type="submit"')
        ->toMatch('/<button[^>]*\sdisabled[\s>=]/')
        ->toContain('aria-busy="true"')
        ->toContain('Please wait');
});

it('says why a disabled button cannot be used', function () {
    $html = (string) $this->blade('<x-ui.button :disabled="true" why="Add your CAC certificate first.">Send for review</x-ui.button>');

    preg_match('/aria-describedby="([^"]+)"/', $html, $id);
    expect($html)->toContain('aria-disabled="true"')
        ->and($id)->not->toBeEmpty()
        ->and($html)->toContain('<p class="btn-why" id="'.$id[1].'">Add your CAC certificate first.</p>');
});

it('renders a link button', function () {
    $this->blade('<x-ui.button href="/deals">Browse deals</x-ui.button>')
        ->assertSee('href="/deals"', false)->assertSee('class="btn btn-primary"', false)->assertSee('<a ', false);
});

it('needs a label for an icon button', function () {
    $this->blade('<x-ui.icon-button icon="help" />');
})->throws(ViewException::class, 'needs a label');

it('labels an icon button and marks a toggle as pressed', function () {
    $this->blade('<x-ui.icon-button icon="bookmark" label="Save this deal" :pressed="true" />')
        ->assertSee('aria-label="Save this deal"', false)
        ->assertSee('aria-pressed="true"', false)
        ->assertSee('#i-bookmark', false);

    $this->blade('<x-ui.icon-button icon="help" label="Help" href="/help" />')
        ->assertSee('<a href="/help" aria-label="Help" class="iconbtn">', false)
        ->assertDontSee('aria-pressed', false);
});

it('draws an icon from the sprite, hidden from screen readers', function () {
    $this->blade('<x-ui.icon name="tag" size="sm" />')
        ->assertSee('class="ic ic-sm"', false)
        ->assertSee('aria-hidden="true"', false)
        ->assertSee('build/icons.svg?v=', false)
        ->assertSee('#i-tag', false);
});
