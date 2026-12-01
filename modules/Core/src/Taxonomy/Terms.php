<?php

declare(strict_types=1);

namespace Modules\Core\Taxonomy;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Reads taxonomy terms (S4.01). Each taxonomy's active terms are read once per
 * request (or job), whatever the locale.
 */
final class Terms
{
    /**
     * Active terms of the taxonomy: slug => label in the current locale, by sort, then label (ignoring case).
     *
     * @return array<string, string>
     */
    public function options(string $taxonomy): array
    {
        $terms = $this->active($taxonomy)->all();
        $locale = app()->getLocale();
        usort($terms, fn (Term $a, Term $b): int => [$a->sort, mb_strtolower($a->label($locale))] <=> [$b->sort, mb_strtolower($b->label($locale))]);

        $options = [];
        foreach ($terms as $term) {
            $options[$term->slug] = $term->label($locale);
        }

        return $options;
    }

    public function find(string $taxonomy, string $slug): ?Term
    {
        return Term::query()->where('taxonomy', $taxonomy)->where('slug', $slug)->first();
    }

    /**
     * @throws ModelNotFoundException<Term>
     */
    public function findOrFail(string $taxonomy, string $slug): Term
    {
        return $this->find($taxonomy, $slug)
            ?? throw (new ModelNotFoundException)->setModel(Term::class, [$taxonomy.'.'.$slug]);
    }

    /**
     * @return Collection<int, Term>
     */
    private function active(string $taxonomy): Collection
    {
        return once(fn (): Collection => Term::query()->where('taxonomy', $taxonomy)->where('active', true)->get());
    }
}
