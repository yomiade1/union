<?php

declare(strict_types=1);

namespace Modules\Partners\Database\Factories;

use App\Support\Modules\ModuleRegistry;
use App\Support\Phone\PhoneNumber;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Core\Taxonomy\SyncTerms;
use Modules\Core\Taxonomy\Term;
use Modules\Partners\Models\Partner;
use RuntimeException;

/**
 * For test data only. Real partners are made by the apply flow (S4.05) or by
 * staff (S4.24). Adds the default terms when they are missing.
 *
 * @extends Factory<Partner>
 */
final class PartnerFactory extends Factory
{
    protected $model = Partner::class;

    private static int $phones = 0;

    public function definition(): array
    {
        $phone = PhoneNumber::fromE164('+2348066'.str_pad((string) (++self::$phones % 1000000), 6, '0', STR_PAD_LEFT));

        return [
            'trading_name' => $this->faker->unique()->company(),
            'type_term_id' => fn (): int => self::term('partner_type', 'local_business')->id,
            'category_term_id' => fn (): int => self::term('partner_category', 'pharmacy')->id,
            'state' => 'LA',
            'contact_name' => $this->faker->name(),
            'contact_email' => $this->faker->unique()->safeEmail(),
            'contact_phone_e164' => $phone->e164(),
            'contact_phone_hash' => $phone->hash(),
            // An established partner: the contact phone was confirmed at sign-up (S4.06).
            'contact_phone_confirmed_at' => now(),
        ];
    }

    /**
     * A partner whose contact phone is not confirmed yet, as straight after applying.
     */
    public function unconfirmed(): static
    {
        return $this->state(['contact_phone_confirmed_at' => null]);
    }

    /**
     * The term with this taxonomy and slug, adding the default terms first when it is missing.
     */
    public static function term(string $taxonomy, string $slug): Term
    {
        $find = fn (): ?Term => Term::query()->where('taxonomy', $taxonomy)->where('slug', $slug)->first();

        $term = $find();
        if ($term === null) {
            app(SyncTerms::class)->handle(app(ModuleRegistry::class));
            $term = $find();
        }

        return $term ?? throw new RuntimeException("No term [{$taxonomy}.{$slug}] is declared.");
    }
}
