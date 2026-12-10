<?php

declare(strict_types=1);

use App\Support\Modules\ModuleRegistry;
use Database\Seeders\RolesSeeder;
use Modules\Core\Taxonomy\Term;
use Modules\Partners\Support\PartnerRoles;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

it('registers the Offers module, which cannot be turned off', function () {
    $manifest = app(ModuleRegistry::class)->get('Offers');

    expect($manifest->key())->toBe('offers')
        ->and($manifest->canDisable)->toBeFalse()
        ->and($manifest->requires)->toBe(['Core', 'Identity', 'Messaging', 'Orgs', 'Members', 'Partners']);
});

it('has the deal categories after platform:sync', function () {
    $this->artisan('platform:sync')->assertSuccessful();

    expect(Term::query()->where('taxonomy', 'offer_category')->orderBy('id')->pluck('slug')->all())->toBe([
        'medicine', 'food', 'transport', 'school', 'health', 'phone_data', 'household', 'clothing', 'services', 'union_services', 'other',
    ])
        ->and(__('offers.terms.offer_category.phone_data'))->toBe('Phone and data');
});

it('has a lang file in each of the five locales', function (string $locale) {
    expect(file_exists(base_path("modules/Offers/lang/{$locale}/offers.php")))->toBeTrue();
})->with(['en', 'pcm', 'ha', 'yo', 'ig']);

it('syncs its permissions and the partner and organisation ones', function () {
    $this->artisan('permissions:sync')->assertSuccessful();
    $manifest = app(ModuleRegistry::class)->get('Offers');

    expect(Permission::query()->where('name', 'like', 'offers.%')->count())->toBe(16)
        ->and($manifest->partnerPermissions)->toBe(['offers.deals.manage', 'offers.codes.check', 'offers.redemptions.view',
            'offers.redemptions.reverse', 'offers.reviews.reply', 'offers.enquiries.answer'])
        ->and($manifest->orgPermissions)->toBe(['offers.union_rules.manage', 'offers.services.view', 'offers.services.enquire']);
});

it('gives the role templates their deal permissions', function () {
    $this->seed(RolesSeeder::class);
    $names = fn (string $role): array => Role::findByName($role, 'web')->permissions->pluck('name')->filter(fn (string $n): bool => str_starts_with($n, 'offers.'))->sort()->values()->all();

    expect($names(PartnerRoles::CASHIER))->toBe(['offers.codes.check'])
        ->and($names(PartnerRoles::FINANCE))->toBe(['offers.redemptions.view'])
        ->and($names(PartnerRoles::MANAGER))->toHaveCount(6)
        ->and($names(PartnerRoles::OWNER))->toHaveCount(6)
        ->and($names('Partner manager'))->toBe(['offers.offers.manage', 'offers.offers.review', 'offers.offers.view', 'offers.reports.manage'])
        ->and($names('Content editor'))->toBe(['offers.featured.manage', 'offers.reviews.moderate'])
        ->and($names('Support advisor'))->toBe(['offers.reports.manage'])
        ->and($names('Union admin'))->toBe(['offers.services.enquire', 'offers.services.view', 'offers.union_rules.manage'])
        ->and($names('Branch admin'))->toBe(['offers.services.view']);
});
