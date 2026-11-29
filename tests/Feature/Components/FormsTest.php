<?php

declare(strict_types=1);

use Illuminate\Support\MessageBag;

it('links the label, hint and error to the control', function () {
    $html = (string) $this->blade(<<<'BLADE'
        <x-ui.field id="phone" label="Phone number" hint="Like 0803 412 7756" error="Enter a phone number like 0803 412 7756">
            <x-ui.input type="tel" />
        </x-ui.field>
        BLADE);

    expect($html)->toContain('<label for="phone">Phone number</label>')
        ->toContain('<p class="hint" id="phone-h">Like 0803 412 7756</p>')
        ->toContain('id="phone-e"')
        ->toContain('aria-describedby="phone-h phone-e"')
        ->toContain('aria-invalid="true"')
        ->toContain('name="phone"')
        ->toContain('class="field has-err"')
        ->and(strpos($html, 'id="phone-e"'))->toBeLessThan(strpos($html, '<input'));
});

it('leaves out the error wiring when there is no error, and marks optional fields', function () {
    $html = (string) $this->blade('<x-ui.field id="note" label="Note" :optional="true"><x-ui.textarea /></x-ui.field>');

    expect($html)->toContain('(optional)')
        ->not->toContain('aria-describedby')
        ->not->toContain('aria-invalid')
        ->toContain('<textarea id="note" name="note" class="textarea">');
});

it('wires a select the same way', function () {
    $this->blade('<x-ui.field id="branch" label="Branch" error="Choose your branch"><x-ui.select :options="[\'a\' => \'Ikeja\', \'b\' => \'Agege\']" selected="b" /></x-ui.field>')
        ->assertSee('aria-describedby="branch-e"', false)
        ->assertSee('<option value="b" selected>Agege</option>', false);
});

it('lists each error as a link to its field, and takes focus', function () {
    $errors = new MessageBag(['phone' => ['Enter your phone number'], 'branch' => ['Choose your branch']]);
    $html = (string) $this->blade('<x-ui.error-summary :errors="$errors" />', ['errors' => $errors]);

    expect($html)->toContain('role="alert"')
        ->toContain('There is a problem')
        ->toContain('tabindex="-1"')
        ->toContain('autofocus')
        ->toContain('<a href="#phone">Enter your phone number</a>')
        ->toContain('<a href="#branch">Choose your branch</a>');
});

it('shows no summary without errors', function () {
    expect(trim((string) $this->blade('<x-ui.error-summary :errors="[]" />')))->toBe('');
});

it('renders native checkboxes, radios and switches', function () {
    $this->blade('<x-ui.checkbox id="news" label="New deals" hint="About one a week" :checked="true" />')
        ->assertSee('<input type="checkbox" id="news" name="news" value="1" checked="checked">', false)
        ->assertSee('About one a week');
    $this->blade('<x-ui.radio id="sms" name="channel" value="sms" label="Text message" />')
        ->assertSee('<input type="radio" id="sms" name="channel" value="sms">', false);
    $this->blade('<x-ui.toggle id="saver" label="Data saver" />')
        ->assertSee('role="switch"', false)
        ->assertSee('class="toggle"', false)->assertDontSee('checked', false);
});

it('renders options, segmented controls and search', function () {
    $this->blade('<x-ui.option name="pay" value="bank" title="Bank transfer" meta="No extra charge" :checked="true" />')
        ->assertSee('class="opt"', false)
        ->assertSee('<input type="radio" name="pay" value="bank" checked="checked">', false)
        ->assertSee('No extra charge');

    $this->blade('<x-ui.segmented name="kind" label="What to buy" :options="[\'data\' => \'Data\', \'airtime\' => \'Airtime\']" />')
        ->assertSee('role="radiogroup"', false)
        ->assertSee('aria-label="What to buy"', false)
        ->assertSee('value="data" checked', false);

    $this->blade('<x-ui.search id="q" label="Search deals" />')
        ->assertSee('<label for="q" class="sr">Search deals</label>', false)
        ->assertSee('type="search"', false)
        ->assertSee('#i-search', false);
});
