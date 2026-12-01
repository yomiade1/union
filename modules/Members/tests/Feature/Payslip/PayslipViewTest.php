<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Modules\Core\Media\PurgeExpiredMedia;
use Modules\Members\Actions\SubmitPayslip;
use Modules\Members\Data\PayslipProof;
use Modules\Members\Http\Controllers\Union\PayslipController;
use Modules\Members\Models\MemberVerification;
use Modules\Orgs\Models\Organisation;

beforeEach(function () {
    Storage::fake('local');
    $this->tree = $this->organisationTree();
    $this->fakeSms();
    $this->verification = app(SubmitPayslip::class)->handle(
        $this->member(),
        new PayslipProof($this->tree['union'], $this->tree['branch'], 'Ada', 'Okafor', $this->payslipUpload(), true, null),
    );
});

function payslipUrl(Organisation $tenant, MemberVerification $verification, int $minutes = PayslipController::URL_MINUTES): string
{
    return URL::temporarySignedRoute('filament.union.members.payslips.show', now()->addMinutes($minutes), [
        'tenant' => $tenant->ulid,
        'verification' => $verification->ulid,
    ]);
}

it('shows the photo to an admin who can decide there, never cached', function () {
    $this->asUnionAdmin($this->tree['union'], ['members.approvals.manage']);

    $response = $this->get(payslipUrl($this->tree['union'], $this->verification));

    $response->assertOk()
        ->assertHeader('Content-Type', 'image/webp')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Content-Disposition', 'inline; filename=payslip.webp');
    expect($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and(substr($response->streamedContent(), 8, 4))->toBe('WEBP');
});

it('lets a branch admin of that branch see it', function () {
    $this->asUnionAdmin($this->tree['branch'], ['members.approvals.manage']);

    $this->get(payslipUrl($this->tree['branch'], $this->verification))->assertOk();
});

it('refuses an unsigned or expired link', function () {
    $this->asUnionAdmin($this->tree['union'], ['members.approvals.manage']);

    $this->get(route('filament.union.members.payslips.show', ['tenant' => $this->tree['union']->ulid, 'verification' => $this->verification->ulid]))
        ->assertForbidden();

    $url = payslipUrl($this->tree['union'], $this->verification);
    $this->travel(6)->minutes();
    $this->get($url)->assertForbidden();
});

it('hides it from an admin of another branch or union, and without the permission', function () {
    $this->asUnionAdmin($this->tree['other_branch'], ['members.approvals.manage']);
    $this->get(payslipUrl($this->tree['other_branch'], $this->verification))->assertNotFound();

    $this->asUnionAdmin($this->tree['other_union'], ['members.approvals.manage']);
    $this->get(payslipUrl($this->tree['other_union'], $this->verification))->assertNotFound();

    $this->asUnionAdmin($this->tree['union'], ['members.members.view']);
    $this->get(payslipUrl($this->tree['union'], $this->verification))->assertNotFound();
});

it('is gone once the photo is purged', function () {
    $this->asUnionAdmin($this->tree['union'], ['members.approvals.manage']);
    $this->verification->evidence?->expireAt(now()->subMinute()->toImmutable());

    $this->get(payslipUrl($this->tree['union'], $this->verification))->assertNotFound();

    (new PurgeExpiredMedia)->handle();
    $this->get(payslipUrl($this->tree['union'], $this->verification))->assertNotFound();
});
