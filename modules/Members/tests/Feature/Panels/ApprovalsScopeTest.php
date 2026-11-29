<?php

declare(strict_types=1);

use Modules\Members\Models\MemberVerification;
use Modules\Members\Panels\Union\Resources\ApprovalResource;
use Modules\Orgs\Models\Organisation;
use Modules\Orgs\Support\OrgContext;

// The approvals queue's query (ApprovalResource::getEloquentQuery) under each OrgContext (ADR-028).
it('keeps the queue\'s query inside the organisation tree', function () {
    $branches = [];
    $this->assertCannotSeeAcrossScope(MemberVerification::class, function (Organisation $org) use (&$branches) {
        $branches[] = $org;
        $member = $this->joinedMember('pending', $org);

        return MemberVerification::factory()->create(['member_id' => $member->id, 'organisation_id' => $org->id, 'result' => 'review']);
    });

    // The resource's own query (open items only) adds nothing that widens it: a branch sees its own items.
    $branch = $branches[2];
    app(OrgContext::class)->tree($branch);
    try {
        expect(ApprovalResource::getEloquentQuery()->pluck('organisation_id')->unique()->values()->all())->toBe([$branch->id]);
    } finally {
        app(OrgContext::class)->none();
    }
});
