<?php

declare(strict_types=1);

use Modules\Core\Actions\UpdateSetting;
use Modules\Members\Enums\RejectReason;
use Modules\Members\Models\Member;
use Modules\Members\Models\MemberVerification;

beforeEach(function () {
    $this->tree = $this->organisationTree();

    $this->rejected = function (string $reason = 'no_match', ?string $note = null, string $method = 'list_match'): Member {
        $member = $this->joinedMember('rejected', $this->tree['branch']);
        MemberVerification::factory()->create([
            'member_id' => $member->id,
            'organisation_id' => $member->organisation_id,
            'method' => $method,
            'result' => 'rejected',
            'reason' => $reason,
            'note' => $note,
            'decided_at' => now(),
        ]);
        $this->asMember($member->user()->firstOrFail());

        return $member;
    };
});

it('shows the text for each reason', function (string $reason, string $text) {
    ($this->rejected)($reason);

    $this->get('/app/join/rejected')->assertOk()
        ->assertSee('<h1 class="h1" tabindex="-1">Your union could not confirm you</h1>', false)
        ->assertSee('Reason: '.e($text).'.', false);
})->with([
    ['no_match', 'your details do not match your union\'s member list'],
    ['not_on_list', 'your union cannot find you on its member list'],
    ['details_mismatch', 'your details do not match your union\'s records'],
    ['payslip_unclear', 'your union could not read your payslip photo'],
    ['not_member', 'your union says you are no longer a member'],
    ['recheck_expired', 'your union could not confirm you\'re still a member'],
]);

it('has a text for every reject reason', function () {
    foreach (RejectReason::cases() as $reason) {
        expect(__('members.rejected.reasons.'.$reason->value))->not->toStartWith('members.');
    }
});

it('never says whether the staff number is on the list after an automatic reject', function () {
    ($this->rejected)('no_match');

    $this->get('/app/join/rejected')->assertOk()
        ->assertDontSee('cannot find you')
        ->assertDontSee('not on')
        ->assertDontSee('staff number', false);
});

it('shows the union\'s note escaped', function () {
    ($this->rejected)('details_mismatch', '<b>Come</b> to the branch office');

    $this->get('/app/join/rejected')
        ->assertSee('Your union says: &lt;b&gt;Come&lt;/b&gt; to the branch office', false)
        ->assertDontSee('<b>Come</b>', false);
});

it('lists what the person can do, with the payslip line while payslips are on', function () {
    ($this->rejected)();

    $this->get('/app/join/rejected')
        ->assertSee('What you can do')
        ->assertSeeInOrder([
            'Check the number on your payslip and try again.',
            'Send a payslip photo. A person at your union will check it.',
            'Ask your branch secretary to add you to the member list.',
        ])
        ->assertSee('You have not been charged. Joining is free.');
});

it('hides the payslip line when payslips are off', function () {
    app(UpdateSetting::class)->handle('system', 'members.verification.payslip_enabled', false, $this->tree['union']);
    ($this->rejected)();

    $this->get('/app/join/rejected')->assertOk()
        ->assertDontSee('Send a payslip photo.')
        ->assertSee('Ask your branch secretary to add you to the member list.');
});

it('has the try again and contact buttons, and the try again page opens with the union', function () {
    ($this->rejected)();

    $this->get('/app/join/rejected')
        ->assertSee('href="'.url('/app/join/prove').'"', false)
        ->assertSee('Try again with different details')
        ->assertSee('href="'.url('/app/contact').'"', false)
        ->assertSee('Contact us')
        ->assertSee('data-help="members.join.rejected"', false);

    $this->get('/app/join/prove')->assertOk()->assertSee('Medical and Health Workers Union checks this against its member list.');
});

it('is sent no-store', function () {
    ($this->rejected)();

    expect($this->get('/app/join/rejected')->headers->get('Cache-Control'))->toContain('no-store');
});

it('sends a member who is not rejected to /app', function (string $status) {
    $this->asJoinedMember($status, $this->tree['branch']);

    $this->get('/app/join/rejected')->assertRedirect('/app');
})->with(['pending', 'verified']);
