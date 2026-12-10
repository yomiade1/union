<?php

declare(strict_types=1);

use App\Support\Modules\ModuleRegistry;
use Illuminate\Support\Facades\DB;
use Modules\Core\Taxonomy\SyncTerms;
use Modules\Core\Taxonomy\Term;

function syncTerms(): int
{
    return app(SyncTerms::class)->handle(app(ModuleRegistry::class));
}

it('inserts declared terms with names in every locale', function () {
    $added = syncTerms();

    // 6 partner types, 15 partner categories and, since M5 S5.10, 11 deal categories.
    expect($added)->toBe(32);
    $pharmacy = Term::query()->where('taxonomy', 'partner_category')->where('slug', 'pharmacy')->sole();
    $locales = setting('core.locales');
    expect($locales)->toBeArray();
    /** @var list<string> $locales */
    expect(array_keys($pharmacy->name))->toEqualCanonicalizing($locales)
        ->and($pharmacy->name['en'])->toBe('Pharmacy')
        ->and($pharmacy->active)->toBeTrue()
        ->and($pharmacy->sort)->toBeGreaterThan(0);
    expect(Term::query()->where('taxonomy', 'partner_type')->count())->toBe(6)
        ->and(Term::query()->where('taxonomy', 'partner_category')->count())->toBe(15);
});

it('adds nothing when run twice', function () {
    syncTerms();
    $before = Term::query()->orderBy('id')->get()->toArray();

    expect(syncTerms())->toBe(0)
        ->and(Term::query()->orderBy('id')->get()->toArray())->toEqual($before);
});

it('does not overwrite a renamed term', function () {
    syncTerms();
    $term = Term::query()->where('taxonomy', 'partner_category')->where('slug', 'groceries')->sole();
    $term->forceFill(['name' => ['en' => 'Food shops'], 'sort' => 999, 'active' => false])->save();

    syncTerms();

    $term->refresh();
    expect($term->name)->toEqual(['en' => 'Food shops'])
        ->and($term->sort)->toBe(999)
        ->and($term->active)->toBeFalse();
});

it('keeps a term that no manifest declares', function () {
    $extra = new Term;
    $extra->forceFill(['taxonomy' => 'partner_category', 'slug' => 'bakeries', 'name' => ['en' => 'Bakeries']])->save();

    syncTerms();

    expect(Term::query()->whereKey($extra->id)->exists())->toBeTrue();
});

it('runs from platform:sync', function () {
    $this->artisan('platform:sync')
        ->expectsOutputToContain('Terms synced (32 added).')
        ->assertSuccessful();

    expect(DB::table('terms')->count())->toBe(32);

    $this->artisan('platform:sync')
        ->expectsOutputToContain('Terms synced (0 added).')
        ->assertSuccessful();
});
