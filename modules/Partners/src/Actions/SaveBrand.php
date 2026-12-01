<?php

declare(strict_types=1);

namespace Modules\Partners\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Modules\Core\Audit\Audit;
use Modules\Core\Settings\Schema as CoreSchema;
use Modules\Core\Taxonomy\Term;
use Modules\Identity\Models\User;
use Modules\Partners\Audit\PartnersAuditAction;
use Modules\Partners\Checklist\Handlers\BrandTask;
use Modules\Partners\Data\BrandData;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerBrand;
use Modules\Partners\Policies\PartnerBrandPolicy;
use Modules\Partners\Scopes\PartnerScope;
use Modules\Partners\Support\PartnerAccess;
use Modules\Partners\Support\RestrictedCategories;

/**
 * Adds or changes one of a partner's brands (S4.18, PTR-04, PARTNERS §14
 * multi-brand): partners.brands.manage at the partner, or staff with
 * partners.partners.manage on an assisted draft only (S4.24). Allowed while the partner is editable or live
 * (PARTNERS §11: descriptions change at once after going live). Name 2 to 150
 * characters, unique per partner ignoring case, with a slug made from it;
 * description up to 500 characters per locale (English needs 20 for the brand
 * task to pass); categories must be active partner_category terms that are not
 * restricted; at most partners.brands.max brands. A partner's first brand is
 * primary. Audit partners.brand.saved (brand ulid and the fields changed),
 * then the brand task is refreshed.
 */
final readonly class SaveBrand
{
    public const int NAME_MIN = 2;

    public const int NAME_MAX = 150;

    public function __construct(
        private ConnectionInterface $db,
        private Audit $audit,
        private BrandTask $task,
    ) {}

    /**
     * @throws AuthorizationException
     * @throws InvalidArgumentException when $brand belongs to another partner
     * @throws ValidationException `name`, `description.{locale}`, `categories` or `brands` (the limit)
     */
    public function handle(User $actor, Partner $partner, ?PartnerBrand $brand, BrandData $data): PartnerBrand
    {
        self::authorise($actor, $partner);
        if ($brand !== null && $brand->partner_id !== $partner->id) {
            throw new InvalidArgumentException('The brand belongs to another partner.');
        }

        $name = trim((string) preg_replace('/\s+/u', ' ', $data->name));
        $length = mb_strlen($name);
        if ($length < self::NAME_MIN || $length > self::NAME_MAX) {
            throw ValidationException::withMessages(['name' => __('partners.brands.errors.name', ['min' => self::NAME_MIN, 'max' => self::NAME_MAX])]);
        }
        $description = self::description($data->description);
        $categories = self::categories($data->categories);

        $saved = $this->db->transaction(function () use ($actor, $partner, $brand, $name, $description, $categories): PartnerBrand {
            // One writer per partner at a time: the name check and the brand limit hold.
            Partner::query()->withoutGlobalScopes()->whereKey($partner->id)->lockForUpdate()->first();
            $brands = PartnerBrand::query()->withoutGlobalScope(PartnerScope::class)->where('partner_id', $partner->id);

            $taken = (clone $brands)->whereRaw('lower(name) = ?', [mb_strtolower($name)])
                ->whereKeyNot($brand->id ?? 0)->exists();
            if ($taken) {
                throw ValidationException::withMessages(['name' => __('partners.brands.errors.name_taken')]);
            }
            $count = (clone $brands)->count();
            if ($brand === null && $count >= self::max()) {
                throw ValidationException::withMessages(['brands' => __('partners.brands.errors.max', ['max' => self::max()])]);
            }

            $record = $brand ?? new PartnerBrand;
            $before = ['name' => $brand?->name, 'description' => $brand?->description, 'categories' => $brand?->category_term_ids];
            $record->forceFill([
                'partner_id' => $partner->id,
                'name' => $name,
                'slug' => self::slug($partner, $name, $brand),
                'description' => $description,
                'category_term_ids' => $categories,
            ]);
            if ($brand === null) {
                $record->forceFill(['is_primary' => $count === 0]);
            }
            $record->save();

            $after = ['name' => $name, 'description' => $description, 'categories' => $categories];
            $fields = [];
            foreach ($after as $key => $value) {
                if ($brand === null || ! self::same($before[$key], $value)) {
                    $fields[] = $key;
                }
            }

            $this->audit->by($actor)->record(PartnersAuditAction::BRAND_SAVED, $partner, meta: [
                'partner' => $partner->ulid,
                'brand' => $record->ulid,
                'fields' => $fields,
            ]);

            return $record;
        });

        $this->task->refreshPartner($partner);

        return $saved;
    }

    /**
     * @throws AuthorizationException
     */
    public static function authorise(User $actor, Partner $partner): void
    {
        // Partner people with the permission; staff only on an assisted draft (S4.24, PARTNERS §14).
        if (! PartnerAccess::allows($actor, PartnerBrandPolicy::MANAGE, $partner) && ! SaveBusinessField::staffMay($actor, $partner)) {
            throw new AuthorizationException(__('core.errors.not_allowed'));
        }
        if (! $partner->isEditable() && ! $partner->isLive()) {
            throw ValidationException::withMessages(['brands' => __('partners.task.read_only')]);
        }
    }

    public static function max(): int
    {
        $max = setting('partners.brands.max');

        return is_int($max) && $max > 0 ? $max : 20;
    }

    /**
     * The description per supported locale, trimmed, empty ones dropped.
     *
     * @param  array<string, string|null>  $input
     * @return array<string, string>
     *
     * @throws ValidationException
     */
    private static function description(array $input): array
    {
        $out = [];
        foreach (CoreSchema::LOCALES as $locale) {
            $text = trim((string) ($input[$locale] ?? ''));
            if ($text === '') {
                continue;
            }
            if (mb_strlen($text) > PartnerBrand::DESCRIPTION_MAX) {
                throw ValidationException::withMessages(["description.{$locale}" => __('partners.brands.errors.description', ['max' => PartnerBrand::DESCRIPTION_MAX])]);
            }
            $out[$locale] = $text;
        }

        return $out;
    }

    /**
     * Active partner_category term ids that are not restricted, in the order given, once each.
     *
     * @param  list<int>  $ids
     * @return list<int>
     *
     * @throws ValidationException
     */
    private static function categories(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if ($ids === []) {
            return [];
        }

        $terms = Term::query()->where('taxonomy', 'partner_category')->where('active', true)->whereIn('id', $ids)->get()->keyBy('id');
        foreach ($ids as $id) {
            $term = $terms->get($id);
            if (! $term instanceof Term || RestrictedCategories::refuses($term->slug)) {
                throw ValidationException::withMessages(['categories' => __('partners.brands.errors.category')]);
            }
        }

        return $ids;
    }

    /**
     * Whether two saved values are the same (a jsonb object may come back with its keys in another order).
     */
    private static function same(mixed $a, mixed $b): bool
    {
        if (is_array($a) && is_array($b) && ! array_is_list($a) && ! array_is_list($b)) {
            ksort($a);
            ksort($b);
        }

        return $a === $b;
    }

    /**
     * A slug from the name, unique within the partner (a number is added when two names make the same slug).
     */
    private static function slug(Partner $partner, string $name, ?PartnerBrand $brand): string
    {
        $base = Str::limit(Str::slug($name), 72, '');
        $base = $base === '' ? 'brand' : $base;
        $taken = PartnerBrand::query()->withoutGlobalScope(PartnerScope::class)->where('partner_id', $partner->id)
            ->where('slug', 'like', $base.'%')
            ->whereKeyNot($brand->id ?? 0)
            ->pluck('slug')->all();

        $slug = $base;
        $i = 2;
        while (in_array($slug, $taken, true)) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}
