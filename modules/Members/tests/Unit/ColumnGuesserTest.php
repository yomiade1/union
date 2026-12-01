<?php

declare(strict_types=1);

use Modules\Members\Lists\ColumnGuesser;

it('guesses common header names', function () {
    expect(ColumnGuesser::guess(['S/N', 'IPPIS No.', 'Last Name', 'Other Names', 'Station', 'Category']))->toBe([
        'staff_no' => 1,
        'surname' => 2,
        'first_name' => 3,
        'branch' => 4,
        'status' => 5,
    ])->and(ColumnGuesser::guess(['STAFF NUMBER', 'Family-name', 'given name', 'LGA', 'status']))->toBe([
        'staff_no' => 0,
        'surname' => 1,
        'first_name' => 2,
        'branch' => 3,
        'status' => 4,
    ])->and(ColumnGuesser::guess(['Employee No', 'Surname', 'Forenames'])['staff_no'])->toBe(0)
        ->and(ColumnGuesser::guess(['File no', 'Surname'])['staff_no'])->toBe(0)
        ->and(ColumnGuesser::guess(['PSN', 'Surname'])['staff_no'])->toBe(0);
});

it('uses each header once', function () {
    expect(ColumnGuesser::guess(['Staff no', 'Staff number', 'Surname'])['staff_no'])->toBe(0)
        ->and(ColumnGuesser::guess(['Location', 'Branch'])['branch'])->toBe(0);
});

it('gives null for unknown headers', function () {
    expect(ColumnGuesser::guess(['Column A', 'Phone', 'Grade']))->toBe([
        'staff_no' => null,
        'surname' => null,
        'first_name' => null,
        'branch' => null,
        'status' => null,
    ]);
});
