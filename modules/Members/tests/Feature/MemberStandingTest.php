<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Modules\Core\Actions\UpdateSetting;
use Modules\Members\Enums\MemberStanding;
use Modules\Members\Support\MemberAccess;

it('has no standing without a member row', function () {
    $user = $this->member();

    expect(MemberAccess::standing($user))->toBe(MemberStanding::None)
        ->and(MemberAccess::member($user))->toBeNull();
});

it('maps each status to a standing', function (string $status, MemberStanding $standing) {
    $member = $this->joinedMember($status, $this->organisationTree()['branch']);
    $user = $member->user()->firstOrFail();

    expect(MemberAccess::standing($user))->toBe($standing)
        ->and(MemberAccess::member($user)?->is($member))->toBeTrue();
})->with([
    'pending' => ['pending', MemberStanding::Pending],
    'rejected' => ['rejected', MemberStanding::Rejected],
    'verified' => ['verified', MemberStanding::Verified],
    'lapsed' => ['lapsed', MemberStanding::Lapsed],
    'retired' => ['retired', MemberStanding::Verified],
]);

it('treats retired members as lapsed when the union turns retired access off', function () {
    $tree = $this->organisationTree();
    $member = $this->joinedMember('retired', $tree['branch']);
    $other = $this->joinedMember('retired', $tree['other_branch']);
    app(UpdateSetting::class)->handle('system', 'members.retired_access', false, $tree['union']);

    expect(MemberAccess::standing($member->user()->firstOrFail()))->toBe(MemberStanding::Lapsed)
        ->and(MemberAccess::standing($other->user()->firstOrFail()))->toBe(MemberStanding::Verified);
});

it('asks the database once per request', function () {
    $member = $this->joinedMember('verified', $this->organisationTree()['branch']);
    $user = $member->user()->firstOrFail();
    $this->app->instance('request', Request::create('/app'));
    MemberAccess::standing($user);

    $this->assertQueryCountBelow(0, function () use ($user): void {
        MemberAccess::standing($user);
        MemberAccess::member($user);
        MemberAccess::standing($user);
    });
});

it('asks again on a new request', function () {
    $member = $this->joinedMember('pending', $this->organisationTree()['branch']);
    $user = $member->user()->firstOrFail();
    $this->app->instance('request', Request::create('/app'));
    expect(MemberAccess::standing($user))->toBe(MemberStanding::Pending);

    $member->forceFill(['status' => 'verified'])->save();
    $this->app->instance('request', Request::create('/app'));

    expect(MemberAccess::standing($user))->toBe(MemberStanding::Verified);
});
