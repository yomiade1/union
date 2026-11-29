<?php

declare(strict_types=1);

use Modules\Members\Support\PersonName;

it('removes tone marks and case', function () {
    expect(PersonName::normalise('Ọlábísí  Adé-Ògún'))->toBe('olabisi ade-ogun')
        ->and(PersonName::normalise('NWÓSU'))->toBe('nwosu');
});

it('keeps single spaces and hyphens only', function () {
    expect(PersonName::normalise("  Obi   --  Nwosu \t"))->toBe('obi-nwosu')
        ->and(PersonName::normalise("O'Neil, Jr."))->toBe('oneil jr')
        ->and(PersonName::normalise('Ade--Ogun'))->toBe('ade-ogun')
        ->and(PersonName::normalise('---'))->toBe('');
});

it('matches exactly after normalising', function () {
    expect(PersonName::matches('Adé-Ògún', 'ade-ogun', close: false))->toBeTrue()
        ->and(PersonName::matches('Adeogun', 'ade-ogun', close: false))->toBeFalse();
});

it('matches close names when asked', function () {
    expect(PersonName::matches('Obi', 'Obi-Nwosu', close: true))->toBeTrue()
        ->and(PersonName::matches('Obi Nwosu', 'obi', close: true))->toBeTrue()
        ->and(PersonName::matches('Okafor', 'Okafo', close: true))->toBeTrue()
        ->and(PersonName::matches('Okafor', 'Okafur', close: true))->toBeTrue()
        ->and(PersonName::matches('Adeyemi', 'Adeyemmi', close: true))->toBeTrue()
        ->and(PersonName::matches('Bayo', 'Bayi', close: true))->toBeFalse()
        ->and(PersonName::matches('Obi', 'Obiora', close: true))->toBeFalse();
});

it('does not match close names when strict', function () {
    expect(PersonName::matches('Obi', 'Obi-Nwosu', close: false))->toBeFalse()
        ->and(PersonName::matches('Okafor', 'Okafur', close: false))->toBeFalse();
});

it('never matches empty names', function () {
    expect(PersonName::matches('', '', close: true))->toBeFalse()
        ->and(PersonName::matches('--', 'a', close: true))->toBeFalse();
});
