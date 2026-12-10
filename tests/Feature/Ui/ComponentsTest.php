<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Blade;

it('renders the stub, long values smaller', function () {
    expect(Blade::render('<x-ui.stub big="15%" unit="off" />'))->toContain('<b class="">15%</b>')->toContain('<span>off</span>')
        ->and(Blade::render('<x-ui.stub big="₦3,500" unit="price" />'))->toContain('class="long"');
});

it('renders a logo image or initials on a colour', function () {
    expect(Blade::render('<x-ui.logo initials="GC" :hue="7" />'))->toContain('logo-5')->toContain('GC')
        ->and(Blade::render('<x-ui.logo url="/img/1.png" />'))->toContain('<img')->toContain('alt=""');
});

it('renders a ticket with its top and body', function () {
    // The top is a named slot in the deal components; a plain string works the same way.
    $html = Blade::render('<x-ui.ticket top="Top part">Body part</x-ui.ticket>');

    expect($html)->toContain('ticket-top')->toContain('Top part')->toContain('ticket-body')->toContain('Body part');
});

it('renders a coupon that reads the code digit by digit', function () {
    $html = Blade::render('<x-ui.coupon code="482 913" :seconds="125" :total="900" name="Ada" ending="0000" />');

    expect($html)->toContain('aria-label="Code 4 8 2 9 1 3"')->toContain('New code in')->toContain('2:05')->toContain('Ada · Card ending 0000');
});

it('does not announce the countdown every second', function () {
    expect(Blade::render('<x-ui.countdown :seconds="61" :total="900" label="New code in" />'))->toContain('aria-live="off"')->toContain('1:01');
});

it('renders a result in words, not colour alone', function () {
    expect(Blade::render('<x-ui.result :ok="true" title="Code is good" />'))->toContain('result-ok')->toContain('Code is good')->toContain('#i-check')
        ->and(Blade::render('<x-ui.result :ok="false" title="Wrong code" />'))->toContain('result-bad')->toContain('#i-x');
});
