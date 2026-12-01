<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Storage;
use Modules\Core\Actions\UpdateSetting;
use Modules\Core\Media\Media;
use Modules\Core\Media\PurgeExpiredMedia;
use Modules\Members\Actions\ApproveMember;
use Modules\Members\Actions\RejectMember;
use Modules\Members\Actions\SubmitPayslip;
use Modules\Members\Data\PayslipProof;
use Modules\Members\Enums\RejectReason;
use Modules\Members\Models\MemberVerification;

beforeEach(function () {
    Storage::fake('local');
    $this->tree = $this->organisationTree();
    $this->fakeSms();
    $this->verification = app(SubmitPayslip::class)->handle(
        $this->member(),
        new PayslipProof($this->tree['union'], $this->tree['branch'], 'Ada', 'Okafor', $this->payslipUpload(), true, null),
    );
    $this->admin = $this->orgUser($this->tree['union'], ['members.approvals.manage']);
});

it('sets the photo to expire 30 days after an approval', function () {
    app(ApproveMember::class)->handle($this->admin, $this->verification);

    $this->verification->refresh();
    expect($this->verification->evidence?->expires_at?->timestamp)->toBe($this->verification->decided_at?->addDays(30)->timestamp);
});

it('sets the photo to expire after a rejection, by the setting', function () {
    app(UpdateSetting::class)->handle('system', 'members.verification.payslip_retention_days', 7);

    app(RejectMember::class)->handle($this->admin, $this->verification, RejectReason::PayslipUnclear);

    $this->verification->refresh();
    expect($this->verification->evidence?->expires_at?->timestamp)->toBe($this->verification->decided_at?->addDays(7)->timestamp);
});

it('deletes the photo once it expires and keeps the verification', function () {
    app(ApproveMember::class)->handle($this->admin, $this->verification);
    $path = Media::query()->sole()->path;

    $this->travel(29)->days();
    (new PurgeExpiredMedia)->handle();
    Storage::disk('local')->assertExists($path);

    $this->travel(2)->days();
    (new PurgeExpiredMedia)->handle();

    Storage::disk('local')->assertMissing($path);
    expect(Media::query()->count())->toBe(0)
        ->and(MemberVerification::query()->withoutGlobalScope(Modules\Orgs\Scopes\OrgScope::class)->find($this->verification->id)?->evidence_media_id)->toBeNull();
});
