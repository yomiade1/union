<?php

declare(strict_types=1);

use Modules\Members\Enums\ConsentPurpose;
use Modules\Members\Enums\ConsentSource;
use Modules\Members\Enums\VerificationResult;
use Modules\Members\Http\Controllers\Join\ConsentController;
use Modules\Members\Models\Consent;
use Modules\Members\Models\MemberVerification;
use Modules\Members\Support\ConsentWording;
use Modules\Members\Support\JoinSession;

beforeEach(function () {
    $this->tree = $this->organisationTree();
    $this->fakeSms();

    // A signed-in person whose proof just made a verification with the given result.
    $this->step = function (string $result = 'review'): MemberVerification {
        $status = ['approved' => 'verified', 'rejected' => 'rejected'][$result] ?? 'pending';
        $member = $this->joinedMember($status, $this->tree['branch']);
        $verification = MemberVerification::factory()->create([
            'member_id' => $member->id,
            'organisation_id' => $member->organisation_id,
            'result' => $result,
            'reason' => $result === 'rejected' ? 'no_match' : 'matched',
        ]);
        $this->asMember($member->user()->firstOrFail());
        // The verification key sits inside the joining session (members.join.verification).
        $this->withSession([
            JoinSession::KEY => ['union' => $this->tree['union']->id, 'branch' => $this->tree['branch']->id],
            ConsentController::SESSION_KEY => $verification->id,
        ]);

        return $verification;
    };
});

it('shows three choices with nothing ticked', function () {
    ($this->step)();

    $response = $this->get('/app/join/consent')->assertOk();
    $html = (string) $response->getContent();

    $response->assertSee('<h1 class="h1" tabindex="-1">Choose what we send you</h1>', false)
        ->assertSee('Tick what you want. You can change this at any time.')
        ->assertSee('<legend class="sr">Messages you can choose</legend>', false)
        ->assertSee('New deals and group buys')
        ->assertSee('About 2 messages a week')
        ->assertSee('News from your union')
        ->assertSee('Sent by Medical and Health Workers Union')
        ->assertSee('Programmes you can apply for')
        ->assertSee('Such as scholarships')
        ->assertSee('We always send messages about your payments and account.')
        ->assertSee('Save and continue')
        ->assertSee('Skip for now')
        ->assertSee('data-help="members.join.consent"', false);

    expect(preg_match_all('/<input type="checkbox"[^>]*>/', $html, $boxes))->toBe(3);
    foreach ($boxes[0] as $box) {
        expect($box)->not->toContain('checked');
    }
});

it('records the ticked choices with source joining and the wording versions', function () {
    $verification = ($this->step)();

    $this->post('/app/join/consent', ['deals' => '1', 'programmes' => '1'])->assertRedirect('/app/join/pending');

    $user = $verification->member?->user;
    $rows = Consent::query()->orderBy('purpose')->get();
    expect($rows)->toHaveCount(2)
        ->and($rows->pluck('purpose')->all())->toBe([ConsentPurpose::Deals, ConsentPurpose::Programmes])
        ->and($rows->every(fn (Consent $c): bool => $c->source === ConsentSource::Joining && $c->granted && $c->user_id === $user?->id))->toBeTrue()
        ->and($rows[0]->version)->toBe(ConsentWording::version(ConsentPurpose::Deals))
        ->and($rows[1]->version)->toBe(ConsentWording::version(ConsentPurpose::Programmes))
        ->and($rows[0]->version)->not->toBe($rows[1]->version)
        ->and(session(ConsentController::SESSION_KEY))->toBeNull()
        ->and(session(JoinSession::KEY))->toBeNull();
});

it('records nothing when the person skips', function () {
    ($this->step)();

    $this->post('/app/join/consent', ['deals' => '1', 'skip' => '1'])->assertRedirect('/app/join/pending');

    expect(Consent::query()->count())->toBe(0);
});

it('goes on by the result of the proof', function (string $result, string $to) {
    ($this->step)($result);

    $this->post('/app/join/consent', ['skip' => '1'])->assertRedirect($to);
})->with([
    'approved' => ['approved', '/app/join/done'],
    'review' => ['review', '/app/join/pending'],
    'rejected' => ['rejected', '/app/join/rejected'],
]);

it('sends a person with no proof in the session to the app', function () {
    $this->asMember();

    $this->get('/app/join/consent')->assertRedirect('/app');
    $this->post('/app/join/consent', ['deals' => '1'])->assertRedirect('/app');
    expect(Consent::query()->count())->toBe(0);
});

it('ignores a proof that belongs to someone else', function () {
    $other = $this->joinedMember('pending', $this->tree['branch']);
    $verification = MemberVerification::factory()->create(['member_id' => $other->id, 'organisation_id' => $other->organisation_id, 'result' => VerificationResult::Review->value, 'reason' => 'no_list']);
    $this->asMember();

    $this->withSession([ConsentController::SESSION_KEY => $verification->id])->get('/app/join/consent')->assertRedirect('/app');
});
