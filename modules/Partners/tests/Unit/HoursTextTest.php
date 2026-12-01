<?php

declare(strict_types=1);

use Modules\Partners\Locations\HoursText;

it('reads day ranges, single days and closed days', function () {
    expect(HoursText::parse('Mon-Fri 08:00-18:00; Sat 09:00-14:00; Sun closed'))->toBe([
        'mon' => [['08:00', '18:00']],
        'tue' => [['08:00', '18:00']],
        'wed' => [['08:00', '18:00']],
        'thu' => [['08:00', '18:00']],
        'fri' => [['08:00', '18:00']],
        'sat' => [['09:00', '14:00']],
        'sun' => [],
    ]);
});

it('leaves days it does not name closed, and reads full day names, "to" and en dashes', function () {
    expect(HoursText::parse('Monday to Wednesday 07:30 – 19:00'))->toBe([
        'mon' => [['07:30', '19:00']],
        'tue' => [['07:30', '19:00']],
        'wed' => [['07:30', '19:00']],
        'thu' => [],
        'fri' => [],
        'sat' => [],
        'sun' => [],
    ]);
});

it('reads 8am, 8:30pm, 12pm and 24-hour times the same way', function () {
    expect(HoursText::parse('Mon 8am-6pm; Tue 8:30am to 8:30pm; Wed 08:00-18:00; Thu 12pm-11pm; Fri 6 AM - 12 PM')['mon'])->toBe([['08:00', '18:00']])
        ->and(HoursText::parse('Tue 8:30am to 8:30pm')['tue'])->toBe([['08:30', '20:30']])
        ->and(HoursText::parse('Thu 12pm-11pm')['thu'])->toBe([['12:00', '23:00']])
        ->and(HoursText::parse('Fri 6 AM - 12 PM')['fri'])->toBe([['06:00', '12:00']])
        ->and(HoursText::parse('Sat 9:00-14:00')['sat'])->toBe([['09:00', '14:00']]);
});

it('reads empty text as closed every day', function () {
    expect(HoursText::parse('  '))->toBe(array_fill_keys(['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'], []));
});

it('refuses text it cannot read', function (string $text) {
    expect(fn () => HoursText::parse($text))->toThrow(InvalidArgumentException::class);
})->with([
    'no hours' => ['Mon-Fri'],
    'not a day' => ['Funday 08:00-18:00'],
    'words' => ['whenever we like'],
    'closing before opening' => ['Mon 18:00-08:00'],
    'overnight' => ['Fri 22:00-02:00'],
    'a day twice' => ['Mon-Fri 08:00-18:00; Mon closed'],
    'a range backwards' => ['Fri-Mon 08:00-18:00'],
    'a bad time' => ['Mon 25:00-26:00'],
    '13pm' => ['Mon 9am-13pm'],
]);

it('writes hours back as text it can read again', function () {
    $hours = HoursText::parse('Mon-Fri 08:00-18:00; Sat 09:00-14:00; Sun closed');
    $text = HoursText::format($hours);

    expect($text)->toBe('Mon-Fri 08:00-18:00; Sat 09:00-14:00; Sun closed')
        ->and(HoursText::parse($text))->toBe($hours)
        ->and(HoursText::format(HoursText::parse('Tue 10:00-12:00; Thu 10:00-12:00')))->toBe('Mon closed; Tue 10:00-12:00; Wed closed; Thu 10:00-12:00; Fri-Sun closed')
        ->and(HoursText::format([]))->toBe('Mon-Sun closed');
});
