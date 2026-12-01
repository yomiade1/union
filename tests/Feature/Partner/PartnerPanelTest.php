<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Modules\Core\Actions\UpdateSetting;
use Modules\Identity\Enums\UserType;
use Modules\Identity\Models\User;
use Modules\Partners\Enums\PartnerUserStatus;
use Modules\Partners\Models\PartnerUser;
use Modules\Partners\Support\PartnerRoles;

function partnerHome(Modules\Partners\Models\Partner $partner): string
{
    return '/partner/'.$partner->ulid;
}

it('sends a guest to the partner sign-in page', function () {
    $this->get('/partner')->assertRedirect('/partner/login');
    $this->get('/partner/login')->assertOk()->assertSee('data-help="identity.signin.form"', false);
});

it('lands a partner user with an authenticator app on Home', function () {
    $partner = $this->partner(['trading_name' => 'GreenCross Pharmacy']);
    $user = $this->asPartnerUser($partner);

    $this->get('/partner')->assertRedirect(partnerHome($partner));
    $this->get(partnerHome($partner))->assertOk()
        ->assertSee('<h1', false)
        ->assertSee('Home')
        ->assertSee('GreenCross Pharmacy')
        ->assertSee((string) $user->name)
        ->assertSee('Your setup checklist will show here.')
        ->assertSee('data-help="partners.portal.home"', false)
        ->assertSee('fi-tenant-menu', false);
    expect($partner->getCurrentTenantLabel())->toBe('Business')
        ->and($partner->getFilamentName())->toBe('GreenCross Pharmacy');
});

it('sends a partner user without an authenticator app to set one up while the setting is on', function () {
    $partner = $this->partner();
    $user = $this->partnerUser($partner);
    $user->forceFill(['app_authentication_secret' => null])->save();
    $this->actingAs($user);

    $this->get(partnerHome($partner))->assertRedirect('/partner/multi-factor-authentication/set-up');

    app(UpdateSetting::class)->handle('system', 'partners.portal.mfa_required', false);
    $this->get(partnerHome($partner))->assertOk()->assertSee('Your setup checklist will show here.');
});

it('refuses member, union and staff accounts', function () {
    $partner = $this->partner();

    foreach ([
        $this->member(),
        User::factory()->union()->withMfa()->create(),
        $this->staff(['core.admin.access', 'partners.partners.view', 'partners.partners.manage', 'partners.portal.access']),
    ] as $user) {
        $this->actingAs($user)->get(partnerHome($partner))->assertForbidden();
    }
    expect(User::factory()->make(['type' => UserType::Partner])->canAccessPanel(Filament::getPanel('partner')))->toBeTrue()
        ->and(User::factory()->suspended()->make(['type' => UserType::Partner])->canAccessPanel(Filament::getPanel('partner')))->toBeFalse();
});

it('refuses another partner', function () {
    $partner = $this->partner();
    $other = $this->partner(['trading_name' => 'Mama Put Kitchen']);
    $this->asPartnerUser($partner);

    $this->get(partnerHome($other))->assertNotFound();
});

it('lists only the person\'s partners in the tenant menu', function () {
    $partner = $this->partner(['trading_name' => 'GreenCross Pharmacy']);
    $second = $this->partner(['trading_name' => 'Ade Stores']);
    $other = $this->partner(['trading_name' => 'Mama Put Kitchen']);
    $user = $this->asPartnerUser($partner);
    (new PartnerUser)->forceFill(['partner_id' => $second->id, 'user_id' => $user->id, 'role_id' => PartnerRoles::find(PartnerRoles::CASHIER)->id])->save();

    expect($user->getTenants(Filament::getPanel('partner'))->pluck('id')->all())->toBe([$second->id, $partner->id]);

    $this->get(partnerHome($partner))->assertOk()
        ->assertSee('Ade Stores')
        ->assertDontSee('Mama Put Kitchen');
});

it('takes access away on the next request once the row is removed', function () {
    $partner = $this->partner();
    $user = $this->asPartnerUser($partner);
    $this->get(partnerHome($partner))->assertOk();

    PartnerUser::query()->where('user_id', $user->id)->update(['status' => PartnerUserStatus::Removed->value]);

    $this->get(partnerHome($partner))->assertNotFound();
});

it('serves Home with the CSP and a nonce on every script', function () {
    $partner = $this->partner();
    $this->asPartnerUser($partner);

    $response = $this->get(partnerHome($partner))->assertOk();
    $policy = (string) $response->headers->get('Content-Security-Policy');
    preg_match("/'nonce-([^']+)'/", $policy, $match);
    preg_match_all('/<script\b[^>]*>/i', (string) $response->getContent(), $tags);
    $nonces = array_map(fn (string $tag): ?string => preg_match('/\snonce="([^"]+)"/', $tag, $m) === 1 ? $m[1] : null, $tags[0]);

    expect($policy)->toContain("script-src 'self' 'nonce-")->not->toContain('unsafe-eval')
        ->and($nonces)->not->toBeEmpty()->each->toBe($match[1]);
});
