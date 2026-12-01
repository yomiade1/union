<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Notification;
use Modules\Core\Actions\UpdateSetting;
use Modules\Identity\Models\User;
use Modules\Partners\Enums\PartnerFlag;
use Modules\Partners\Models\Partner;
use Tests\Concerns\PartnerApplications;

uses(PartnerApplications::class);

beforeEach(function () {
    Notification::fake();
    $this->readyForPartnerApplications();
});

it('sends a restricted category to the not-eligible page and stores nothing', function () {
    $this->post('/partners/apply', $this->partnerApplication(['category' => 'betting']))
        ->assertRedirect('/partners/apply/not-eligible?category=betting');

    expect(Partner::query()->count())->toBe(0)
        ->and(User::query()->count())->toBe(0);
    $this->assertGuest();
    expect(collect(session()->all())->keys()->filter(fn (string $key): bool => str_contains($key, 'partner'))->all())->toBe([]);
    Notification::assertNothingSent();

    $this->get('/partners/apply/not-eligible?category=betting')->assertOk()
        ->assertSee('data-help="partners.apply.not_eligible"', false)
        ->assertSee('We cannot list this kind of business')
        ->assertSee('We do not list Betting businesses on '.brand('name').'. This keeps members safe.');
});

it('shows the support email when the brand has one', function () {
    app(UpdateSetting::class)->handle('system', 'brand.support_email', 'help@example.test');

    $this->get('/partners/apply/not-eligible?category=alcohol')->assertOk()
        ->assertSee('href="mailto:help@example.test"', false);
});

it('reads the restricted categories from the setting', function () {
    app(UpdateSetting::class)->handle('system', 'partners.apply.restricted_categories', ['pharmacy']);

    $this->post('/partners/apply', $this->partnerApplication(['category' => 'pharmacy']))
        ->assertRedirect('/partners/apply/not-eligible?category=pharmacy');
    $this->post('/partners/apply', $this->partnerApplication(['category' => 'betting']))
        ->assertRedirect('/partners/confirm');

    expect(Partner::query()->count())->toBe(1);
});

it('answers an unknown category with 404', function () {
    $this->get('/partners/apply/not-eligible?category=nothing-like-this')->assertNotFound();
    $this->get('/partners/apply/not-eligible')->assertNotFound();
});

it('flags a name with a restricted word and still makes the partner', function () {
    $this->post('/partners/apply', $this->partnerApplication(['business_name' => 'Lucky Bet Kiosk', 'category' => 'other']))
        ->assertRedirect('/partners/confirm');

    $partner = Partner::query()->sole();
    expect($partner->hasFlag(PartnerFlag::RestrictedWords))->toBeTrue()
        ->and($partner->flags[0]['detail'])->toBe([]);
});

it('does not flag a word inside another word', function () {
    $this->post('/partners/apply', $this->partnerApplication(['business_name' => 'Better Alphabet Books', 'category' => 'other']))
        ->assertRedirect('/partners/confirm');

    expect(Partner::query()->sole()->flags)->toBe([]);
});

it('labels the restricted categories setting with the term names, in the locale with English as fallback', function () {
    $staff = $this->asStaff(['core.settings.view', 'core.settings.manage', 'partners.settings.manage']);
    $definition = app(App\Support\Settings\SettingsRepository::class)->definition('partners.apply.restricted_categories');
    $options = fn (): array => app(Modules\Core\Panels\SettingsFormBuilder::class)->field($definition, $staff, true)->getOptions();

    expect($options())->toMatchArray(['health_insurance' => 'Health insurance (HMO)', 'telecoms' => 'Phone and data', 'betting' => 'Betting'])
        ->and(array_keys($options()))->toEqualCanonicalizing(Modules\Partners\Support\PartnerTerms::CATEGORIES);

    $betting = Modules\Core\Taxonomy\Term::query()->where('taxonomy', 'partner_category')->where('slug', 'betting')->sole();
    $betting->forceFill(['name' => ['en' => 'Betting', 'pcm' => 'Betting (pcm)']])->save();
    app()->setLocale('pcm');
    app()->forgetScopedInstances();

    expect($options())->toMatchArray(['betting' => 'Betting (pcm)', 'telecoms' => 'Phone and data']);

    app()->setLocale('en');
    $this->get('/admin/settings/partners')->assertOk()->assertSee('Health insurance (HMO)');
});
