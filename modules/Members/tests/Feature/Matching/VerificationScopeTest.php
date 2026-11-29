<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Members\Models\MemberVerification;
use Modules\Orgs\Models\Organisation;

it('keeps verifications inside their organisation tree', function () {
    $this->assertCannotSeeAcrossScope(MemberVerification::class, function (Organisation $org) {
        $member = $this->joinedMember('pending', $org);

        return MemberVerification::factory()->create(['member_id' => $member->id, 'organisation_id' => $org->id]);
    });
});

it('allows one open review per member', function () {
    $member = $this->joinedMember('pending');
    MemberVerification::factory()->create(['member_id' => $member->id, 'organisation_id' => $member->organisation_id, 'result' => 'review']);
    MemberVerification::factory()->create(['member_id' => $member->id, 'organisation_id' => $member->organisation_id, 'result' => 'withdrawn']);

    expect(fn () => MemberVerification::factory()->create(['member_id' => $member->id, 'organisation_id' => $member->organisation_id, 'result' => 'review']))
        ->toThrow(QueryException::class);
});

it('refuses a result or reason it does not know', function (array $values) {
    $member = $this->joinedMember('pending');

    expect(fn () => DB::table('member_verifications')->insert([
        'ulid' => (string) Str::ulid(), 'member_id' => $member->id, 'organisation_id' => $member->organisation_id,
        'method' => 'list_match', 'result' => 'review', 'reason' => 'matched', ...$values,
    ]))->toThrow(QueryException::class);
})->with([
    'result' => [['result' => 'maybe']],
    'reason' => [['reason' => 'lucky']],
    'method' => [['method' => 'guess']],
]);
