<?php

declare(strict_types=1);

use App\Support\Modules\ModuleRegistry;
use Modules\Core\Settings\Schema as CoreSchema;
use Modules\Core\Taxonomy\Terms;

it('registers the Partners module, which cannot be disabled', function () {
    $registry = app(ModuleRegistry::class);

    expect($registry->has('Partners'))->toBeTrue()
        ->and($registry->get('Partners')->key())->toBe('partners')
        ->and($registry->get('Partners')->canDisable)->toBeFalse()
        ->and($registry->get('Partners')->requires)->toBe(['Core', 'Identity', 'Messaging']);
});

it('declares every message type the module sends, the apply email-in-use notice included', function () {
    expect(app(ModuleRegistry::class)->get('Partners')->notifications)->toEqual([
        'partners.application.received', 'partners.apply.email_in_use', 'partners.access.requested', 'partners.access.declined',
        'partners.user.invited', 'partners.requirement.added', 'partners.application.submitted', 'partners.document.expiring',
        'partners.document.expired', 'partners.bank_account.changed', 'partners.agreement.updated', 'partners.agreement.signed',
        'partners.invited_to_finish', 'partners.review.assigned', 'partners.review.due_soon', 'partners.review.overdue',
        'partners.live', 'partners.review.rejected', 'partners.review.second_needed', 'partners.review.changes_requested',
        'partners.change_request.decided', 'partners.team.owner_added',
    ]);
});

it('has partner types and categories after platform:sync', function () {
    $this->artisan('platform:sync')->assertSuccessful();

    expect(app(Terms::class)->options('partner_type'))->toBe([
        'local_business' => 'Local business',
        'chain' => 'Chain',
        'national_brand' => 'National brand',
        'online_only' => 'Online only',
        'regulated' => 'Regulated business',
        'group_buy_supplier' => 'Group buy supplier',
    ]);

    $categories = app(Terms::class)->options('partner_category');
    expect($categories)->toHaveCount(15)
        ->and($categories['pharmacy'])->toBe('Pharmacy')
        ->and($categories['telecoms'])->toBe('Phone and data')
        ->and($categories['health_insurance'])->toBe('Health insurance (HMO)')
        ->and(array_key_last($categories))->toBe('other');
});

it('has a Partners lang file in every locale', function () {
    foreach (CoreSchema::LOCALES as $locale) {
        expect(base_path("modules/Partners/lang/{$locale}/partners.php"))->toBeFile();
    }
});
