<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Notification;
use Modules\Partners\Actions\InvitePartnerUser;
use Modules\Partners\Actions\RemovePartnerUser;
use Modules\Partners\Actions\SyncPartnerRequirements;
use Modules\Partners\Checklist\Checklist;
use Modules\Partners\Enums\RequirementStatus;
use Modules\Partners\Models\PartnerRequirement;
use Modules\Partners\Models\PartnerUser;
use Modules\Partners\Support\PartnerRoles;

it('passes the optional team task while a second person is active, and never blocks', function () {
    Notification::fake();
    $partner = $this->partner();
    $owner = $this->asPartnerUser($partner);
    app(SyncPartnerRequirements::class)->handle($partner);
    $row = fn () => PartnerRequirement::query()->where('partner_id', $partner->id)->where('requirement_key', 'invite_staff')->sole();

    expect($row()->status)->toBe(RequirementStatus::Missing)
        ->and(collect(Checklist::for($partner)->blockingLeft())->contains(fn ($t) => $t->key === 'invite_staff'))->toBeFalse();

    $cashier = app(InvitePartnerUser::class)->handle($owner, $partner, 'Bola Cashier', 'bola@example.com', PartnerRoles::find(PartnerRoles::CASHIER));
    expect($row()->status)->toBe(RequirementStatus::Passed);

    app(RemovePartnerUser::class)->handle($owner, PartnerUser::query()->where('user_id', $cashier->id)->sole());
    expect($row()->status)->toBe(RequirementStatus::Missing);
});
