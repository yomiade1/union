<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Modules\Core\Actions\UpdateSetting;

beforeEach(function () {
    $this->tree = $this->organisationTree();
});

function offlineMember(Tests\TestCase $test, string $status = 'verified'): void
{
    $tree = (fn () => $this->tree)->call($test);
    $member = (fn () => $this->joinedMember($status, $tree['branch'], [
        'member_no' => 'XX-LA-000042',
        'card_no' => 'K7QM2XPA9DRT4WNC',
        'recheck_due_at' => CarbonImmutable::parse('2027-10-30 10:00:00', 'UTC'),
    ]))->call($test);
    (fn () => $this->asMember($member->user()->firstOrFail()))->call($test);
}

it('gives a confirmed member the card with both headers and the saved line', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 09:30:00', 'Africa/Lagos'));
    offlineMember($this);

    $response = $this->get('/app/card/offline')->assertOk()
        ->assertHeader('X-Card-Cacheable', '1')
        ->assertSee('class="mcard"', false)
        ->assertSee('K7QM 2XPA 9DRT 4WNC')
        ->assertSee('Saved 16 Dec 2026. Open the app with data to update it.')
        ->assertDontSee('Ready to show');

    expect((int) $response->headers->get('X-Card-Expires'))->toBe(now()->addDays(30)->getTimestamp());
});

it('sets the expiry from members.card.offline_days', function () {
    // Frozen clock: the expiry header and the expectation must read the same second.
    $this->travelTo(CarbonImmutable::parse('2026-12-16 09:30:00', 'Africa/Lagos'));
    app(UpdateSetting::class)->handle('system', 'members.card.offline_days', 7);
    offlineMember($this);

    $response = $this->get('/app/card/offline')->assertOk();
    expect((int) $response->headers->get('X-Card-Expires'))->toBe(now()->addDays(7)->getTimestamp());
});

it('is 404 without the headers for anyone not confirmed', function (string $status) {
    offlineMember($this, $status);

    $response = $this->get('/app/card/offline')->assertNotFound();
    expect($response->headers->has('X-Card-Cacheable'))->toBeFalse()
        ->and($response->headers->has('X-Card-Expires'))->toBeFalse();
})->with(['pending', 'rejected', 'lapsed']);
