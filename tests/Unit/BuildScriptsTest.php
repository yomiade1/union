<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Process;

function runNode(string ...$args): Illuminate\Contracts\Process\ProcessResult
{
    return Process::path(base_path())->run(['node', ...$args]);
}

it('passes the sprite check when every icon is used and every used icon exists', function () {
    $result = runNode('scripts/build-sprite.mjs', '--check', '--root', base_path('tests/Fixtures/sprite/ok'));

    expect($result->exitCode())->toBe(0)->and($result->output())->toContain('2 icons ok');
});

it('fails the sprite check for an icon nobody uses', function () {
    $result = runNode('scripts/build-sprite.mjs', '--check', '--root', base_path('tests/Fixtures/sprite/unused'));

    expect($result->exitCode())->toBe(1)->and($result->errorOutput())->toContain('icon "home" is not used');
});

it('fails the sprite check for a used icon with no file', function () {
    $result = runNode('scripts/build-sprite.mjs', '--check', '--root', base_path('tests/Fixtures/sprite/missing'));

    expect($result->exitCode())->toBe(1)->and($result->errorOutput())->toContain('icon "bell" is used in modules/Demo');
});

it('passes the real sprite check', function () {
    expect(runNode('scripts/build-sprite.mjs', '--check')->exitCode())->toBe(0);
});

it('passes the budget when under, without counting the Filament theme', function () {
    $result = runNode(
        'scripts/budget.mjs',
        '--manifest', base_path('tests/Fixtures/budget/build/manifest.json'),
        '--budgets', base_path('tests/Fixtures/budget/under.json'),
        '--fonts', base_path('tests/Fixtures/budget/fonts'),
    );

    expect($result->exitCode())->toBe(0)
        ->and($result->output())->toContain('resources/js/app.js')
        ->not->toContain('filament');
});

it('fails the budget when over', function () {
    $result = runNode(
        'scripts/budget.mjs',
        '--manifest', base_path('tests/Fixtures/budget/build/manifest.json'),
        '--budgets', base_path('tests/Fixtures/budget/over.json'),
        '--fonts', base_path('tests/Fixtures/budget/fonts'),
    );

    expect($result->exitCode())->toBe(1)->and($result->output())->toContain('OVER');
});

it('keeps the budgets from the plan', function () {
    expect(json_decode((string) file_get_contents(base_path('budgets.json')), true))
        ->toBe(['js' => 61440, 'css' => 25600, 'font_latin' => 40960]);
});
