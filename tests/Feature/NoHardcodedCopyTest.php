<?php

declare(strict_types=1);

use Tests\Support\BladeCopyScanner;

it('finds no copy typed into Blade views', function () {
    $directories = [base_path('resources/views'), ...glob(base_path('modules/*/resources/views')) ?: []];

    // Copies of package views are pinned to the package's own markup (ADR-023).
    $problems = (new BladeCopyScanner)->scanDirectories($directories, ['/resources/views/vendor/']);

    expect($problems)->toBe([]);
});

it('reports literal text with its file and line', function () {
    $problems = (new BladeCopyScanner)->scanFile(base_path('tests/Fixtures/copy/literal.blade.php'));

    expect($problems)->toBe([
        'tests/Fixtures/copy/literal.blade.php:4: Welcome back',
        'tests/Fixtures/copy/literal.blade.php:5: placeholder="Your email"',
    ]);
});
