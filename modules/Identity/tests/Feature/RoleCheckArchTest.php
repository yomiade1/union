<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;

arch('code checks permissions, not role names')
    ->expect('hasRole')
    ->not->toBeUsedIn('Modules');

it('calls no role checks on users in module code', function () {
    $offenders = [];

    foreach (File::glob(base_path('modules/*/src')) as $src) {
        foreach (File::allFiles($src) as $file) {
            if ($file->getFilename() === 'User.php' && str_contains($file->getPath(), 'Models')) {
                continue;
            }
            if (preg_match('/->has(Any|All|Exact)?Roles?\(/', $file->getContents()) === 1) {
                $offenders[] = $file->getRelativePathname();
            }
        }
    }

    expect($offenders)->toBe([]);
});
