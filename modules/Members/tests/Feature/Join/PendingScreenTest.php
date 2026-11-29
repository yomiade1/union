<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Modules\Members\Models\Member;
use Modules\Members\Models\MemberVerification;
use Modules\Members\Support\JoinSession;

beforeEach(function () {
    $this->tree = $this->organisationTree();
    // 9:12am in Lagos.
    $this->travelTo(CarbonImmutable::parse('2026-12-14 08:12:00', 'UTC'));

    $this->waiting = function (string $method = 'list_match', ?CarbonImmutable $joinedAt = null): Member {
        $member = $this->joinedMember('pending', $this->tree['branch']);
        if ($joinedAt !== null) {
            $member->user()->firstOrFail()->forceFill(['created_at' => $joinedAt])->save();
        }
        MemberVerification::factory()->create([
            'member_id' => $member->id,
            'organisation_id' => $member->organisation_id,
            'method' => $method,
            'result' => 'review',
            'reason' => $method === 'payslip' ? 'payslip' : 'not_on_list',
        ]);
        $this->asMember($member->user()->firstOrFail());

        return $member;
    };
});

it('shows the steps with the union name and times, the change link and Look at deals', function () {
    ($this->waiting)();

    $this->get('/app/join/pending')->assertOk()
        ->assertSee('<h1 class="h1" tabindex="-1">Your union is checking</h1>', false)
        ->assertSee('This usually takes less than 24 hours. We&#039;ll text you when it&#039;s done.', false)
        ->assertSeeInOrder([
            'Phone number confirmed', 'Today, 9:12am',
            'Details sent to your union', 'Today, 9:12am',
            'Medical and Health Workers Union checks its member list', 'Usually less than 24 hours',
            'Your member card is ready',
        ])
        ->assertSee('<li class="now">', false)
        ->assertSee('While you wait')
        ->assertSee('You can look at deals now. You can use them once your union confirms you.')
        ->assertSee('Sent the wrong details?')
        ->assertSee('href="'.url('/app/join/prove').'">Change what you sent</a>', false)
        ->assertSee('href="'.url('/app/deals').'"', false)
        ->assertSee('Look at deals');
});

it('shows a date for a day that is not today', function () {
    ($this->waiting)('list_match', CarbonImmutable::parse('2026-12-10 15:30:00', 'UTC'));

    $this->get('/app/join/pending')->assertSee('10 Dec 2026, 4:30pm');
});

it('says the union checks the payslip photo for a payslip proof', function () {
    ($this->waiting)('payslip');

    $this->get('/app/join/pending')
        ->assertSee('Medical and Health Workers Union checks your payslip photo')
        ->assertDontSee('checks its member list');
});

it('lets the person change what they sent: the proof page opens with their union', function () {
    ($this->waiting)();

    $this->get('/app/join/pending')->assertOk();
    $this->get('/app/join/prove')->assertOk()->assertSee('Medical and Health Workers Union checks this against its member list.');
    expect(session(JoinSession::KEY))->toBe(['union' => $this->tree['union']->id, 'branch' => $this->tree['branch']->id]);
});

it('sends a verified or rejected member to /app', function (string $status) {
    $this->asJoinedMember($status, $this->tree['branch']);

    $this->get('/app/join/pending')->assertRedirect('/app');
})->with(['verified', 'rejected']);

it('has its help key and is sent no-store', function () {
    ($this->waiting)();

    $response = $this->get('/app/join/pending')->assertSee('data-help="members.join.pending"', false);
    expect($response->headers->get('Cache-Control'))->toContain('no-store');
});
