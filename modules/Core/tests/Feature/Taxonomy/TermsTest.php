<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Modules\Core\Taxonomy\Term;
use Modules\Core\Taxonomy\Terms;

/**
 * @param  array<string, string>  $name
 */
function makeTerm(string $taxonomy, string $slug, array $name, int $sort = 0, bool $active = true): Term
{
    $term = new Term;
    $term->forceFill(['taxonomy' => $taxonomy, 'slug' => $slug, 'name' => $name, 'sort' => $sort, 'active' => $active])->save();

    return $term;
}

it('lists the active terms of one taxonomy by sort', function () {
    makeTerm('colour', 'red', ['en' => 'Red'], 20);
    makeTerm('colour', 'blue', ['en' => 'Blue'], 10);
    makeTerm('colour', 'amber', ['en' => 'Amber'], 20);
    makeTerm('shape', 'square', ['en' => 'Square'], 1);

    expect(app(Terms::class)->options('colour'))->toBe(['blue' => 'Blue', 'amber' => 'Amber', 'red' => 'Red']);
});

it('leaves inactive terms out', function () {
    makeTerm('colour', 'red', ['en' => 'Red']);
    makeTerm('colour', 'grey', ['en' => 'Grey'], active: false);

    expect(app(Terms::class)->options('colour'))->toBe(['red' => 'Red']);
});

it('falls back to English, then the slug', function () {
    $both = makeTerm('colour', 'red', ['en' => 'Red', 'yo' => 'Pupa']);
    $english = makeTerm('colour', 'blue', ['en' => 'Blue']);
    $none = makeTerm('colour', 'olive', []);

    expect($both->label('yo'))->toBe('Pupa')
        ->and($english->label('yo'))->toBe('Blue')
        ->and($none->label('yo'))->toBe('olive');

    app()->setLocale('yo');
    expect(app(Terms::class)->options('colour'))->toBe(['blue' => 'Blue', 'olive' => 'olive', 'red' => 'Pupa']);
});

it('finds a term by taxonomy and slug', function () {
    $red = makeTerm('colour', 'red', ['en' => 'Red']);

    expect(app(Terms::class)->find('colour', 'red')?->is($red))->toBeTrue()
        ->and(app(Terms::class)->find('shape', 'red'))->toBeNull()
        ->and(fn () => app(Terms::class)->findOrFail('colour', 'green'))->toThrow(ModelNotFoundException::class);
});

it('reads a taxonomy with one query for two calls', function () {
    makeTerm('colour', 'red', ['en' => 'Red']);

    $this->assertQueryCountBelow(2, function () {
        app(Terms::class)->options('colour');
        app(Terms::class)->options('colour');
    });
});

it('refuses the same slug twice in one taxonomy', function () {
    makeTerm('colour', 'red', ['en' => 'Red']);
    makeTerm('shape', 'red', ['en' => 'Red shape']);

    expect(fn () => makeTerm('colour', 'red', ['en' => 'Again']))->toThrow(QueryException::class);
});
