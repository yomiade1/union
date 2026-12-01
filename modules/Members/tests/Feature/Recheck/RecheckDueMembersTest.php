<?php

declare(strict_types=1);

use Modules\Core\Actions\UpdateSetting;
use Modules\Members\Enums\VerificationMethod;
use Modules\Members\Jobs\RecheckDueMembers;
use Modules\Members\Models\Member;
use Modules\Members\Models\MemberVerification;

beforeEach(function () {
    $this->tree = $this->organisationTree();
    $this->sms = $this->fakeSms();
    $this->due = fn (string $status = 'verified', array $attributes = []): Member => $this->joinedMember($status, $this->tree['branch'], [
        'recheck_due_at' => now()->subDay(),
        ...$attributes,
    ]);
});

function rechecks(Member $member): int
{
    return MemberVerification::query()->withoutGlobalScopes()
        ->where('member_id', $member->id)->where('method', VerificationMethod::Recheck)->count();
}

it('re-checks only confirmed members whose check is due', function () {
    $due = ($this->due)();
    $retired = ($this->due)('retired');
    $notYet = ($this->due)('verified', ['recheck_due_at' => now()->addDay()]);
    $noDate = ($this->due)('verified', ['recheck_due_at' => null]);
    $pending = ($this->due)('pending');
    $lapsed = ($this->due)('lapsed');
    $open = ($this->due)();
    MemberVerification::factory()->create([
        'member_id' => $open->id, 'organisation_id' => $open->organisation_id,
        'method' => 'recheck', 'result' => 'review', 'reason' => 'recheck_due',
    ]);

    app()->call([new RecheckDueMembers, 'handle']);

    expect(rechecks($due))->toBe(1)->and(rechecks($retired))->toBe(1)
        ->and(rechecks($notYet))->toBe(0)->and(rechecks($noDate))->toBe(0)
        ->and(rechecks($pending))->toBe(0)->and(rechecks($lapsed))->toBe(0)
        ->and(rechecks($open))->toBe(1);

    // Running again the same day changes nothing (the reviews are open).
    app()->call([new RecheckDueMembers, 'handle']);
    expect(rechecks($due))->toBe(1);
    $this->sms->assertSentCount(2);
});

it('never re-checks when recheck_months is 0 at the union', function () {
    app(UpdateSetting::class)->handle('system', 'members.recheck_months', 0, $this->tree['union']);
    $member = ($this->due)();

    app()->call([new RecheckDueMembers, 'handle']);

    expect(rechecks($member))->toBe(0);
});

it('works through the members in chunks', function () {
    $members = collect(range(1, 5))->map(fn () => ($this->due)());

    app()->call([new RecheckDueMembers(chunk: 2), 'handle']);

    expect($members->every(fn (Member $member): bool => rechecks($member) === 1))->toBeTrue()
        ->and(RecheckDueMembers::CHUNK)->toBe(500);
});

it('is scheduled daily at 03:20 Lagos time on the bulk queue', function () {
    $job = new RecheckDueMembers;
    expect($job->queue)->toBe('bulk');

    $event = collect(app(Illuminate\Console\Scheduling\Schedule::class)->events())
        ->first(fn ($event): bool => str_contains((string) $event->description, 'RecheckDueMembers'));
    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('20 3 * * *')
        ->and($event->timezone)->toBe('Africa/Lagos');
});
