<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Modules\Core\Actions\UpdateSetting;
use Modules\Core\Media\Media;
use Modules\Members\Actions\SubmitPayslip;
use Modules\Members\Actions\SubmitStaffNumber;
use Modules\Members\Data\PayslipProof;
use Modules\Members\Data\StaffNumberProof;
use Modules\Members\Enums\ConsentPurpose;
use Modules\Members\Enums\ConsentSource;
use Modules\Members\Enums\MemberStatus;
use Modules\Members\Enums\VerificationMethod;
use Modules\Members\Enums\VerificationResult;
use Modules\Members\Exceptions\PayslipRefused;
use Modules\Members\Exceptions\ProofRefused;
use Modules\Members\Models\Consent;
use Modules\Members\Models\Member;
use Modules\Members\Models\MemberVerification;
use Modules\Members\Support\ConsentWording;
use Modules\Orgs\Scopes\OrgScope;

beforeEach(function () {
    Storage::fake('local');
    $this->tree = $this->organisationTree();
    $this->sms = $this->fakeSms();
    $this->person = $this->member();
});

function payslipProof(array $tree, UploadedFile $file, bool $consented = true): PayslipProof
{
    return new PayslipProof($tree['union'], $tree['branch'], 'Ada', 'Okafor', $file, $consented, '102.89.4.7');
}

it('stores one private WebP and opens a review with the consent recorded', function () {
    $verification = app(SubmitPayslip::class)->handle($this->person, payslipProof($this->tree, $this->payslipUpload()));

    $member = Member::query()->withoutGlobalScope(OrgScope::class)->where('user_id', $this->person->id)->sole();
    $media = Media::query()->sole();

    expect($verification->method)->toBe(VerificationMethod::Payslip)
        ->and($verification->result)->toBe(VerificationResult::Review)
        ->and($verification->reason)->toBe('payslip')
        ->and($verification->organisation_id)->toBe($this->tree['branch']->id)
        ->and($verification->evidence_media_id)->toBe($media->id)
        ->and($member->status)->toBe(MemberStatus::Pending)
        ->and($member->surname)->toBe('Okafor')
        ->and($member->meta['first_name'])->toBe('Ada')
        ->and($member->staff_no_hash)->toBeNull()
        ->and($this->person->refresh()->name)->toBe('Ada Okafor')
        ->and($media->purpose)->toBe('payslip')
        ->and($media->mime)->toBe('image/webp')
        ->and($media->disk)->toBe('local')
        ->and($media->visibility)->toBe('private')
        ->and($media->owner_type)->toBe($verification->getMorphClass())
        ->and($media->owner_id)->toBe($verification->id)
        ->and($media->expires_at)->toBeNull()
        ->and([$media->width, $media->height])->toBe([1200, 1600])
        ->and($media->path)->toMatch('#^payslip/\d{4}/\d{2}/[0-9a-z]{26}\.webp$#')
        ->and(substr(Storage::disk('local')->get($media->path) ?? '', 8, 4))->toBe('WEBP')
        ->and(Storage::disk('local')->allFiles())->toHaveCount(1);

    $consent = Consent::query()->sole();
    expect($consent->user_id)->toBe($this->person->id)
        ->and($consent->purpose)->toBe(ConsentPurpose::Payslip)
        ->and($consent->source)->toBe(ConsentSource::Payslip)
        ->and($consent->granted)->toBeTrue()
        ->and($consent->version)->toBe(ConsentWording::version(ConsentPurpose::Payslip))
        ->and($consent->ip)->toBe('102.89.4.7');

    $this->sms->assertNothingSent();
});

it('keeps the staff number the person sent before', function () {
    $this->memberList($this->tree['union'], [['99999', 'Bello']]);
    app(SubmitStaffNumber::class)->handle($this->person, new StaffNumberProof($this->tree['union'], $this->tree['branch'], '48121', 'Ada', 'Okafor'));
    $hash = Member::query()->withoutGlobalScope(OrgScope::class)->sole()->staff_no_hash;

    app(SubmitPayslip::class)->handle($this->person, payslipProof($this->tree, $this->payslipUpload()));

    expect(Member::query()->withoutGlobalScope(OrgScope::class)->sole()->staff_no_hash)->toBe($hash)->not->toBeNull();
});

it('refuses without consent and stores nothing', function () {
    expect(fn () => app(SubmitPayslip::class)->handle($this->person, payslipProof($this->tree, $this->payslipUpload(), consented: false)))
        ->toThrow(ValidationException::class);

    expect(Media::query()->count())->toBe(0)
        ->and(Consent::query()->count())->toBe(0)
        ->and(Member::query()->withoutGlobalScope(OrgScope::class)->count())->toBe(0)
        ->and(Storage::disk('local')->allFiles())->toBe([]);
});

it('refuses when payslips are off at the union', function () {
    app(UpdateSetting::class)->handle('system', 'members.verification.payslip_enabled', false, $this->tree['union']);

    expect(fn () => app(SubmitPayslip::class)->handle($this->person, payslipProof($this->tree, $this->payslipUpload())))
        ->toThrow(fn (ProofRefused $e) => expect($e->reason)->toBe(ProofRefused::PAYSLIP_OFF));

    expect(Media::query()->count())->toBe(0)->and(MemberVerification::query()->withoutGlobalScope(OrgScope::class)->count())->toBe(0);
});

it('refuses a file that is not a photo and stores nothing', function () {
    $pdf = UploadedFile::fake()->createWithContent('payslip.jpg', "%PDF-1.4\n%%EOF\n");

    expect(fn () => app(SubmitPayslip::class)->handle($this->person, payslipProof($this->tree, $pdf)))
        ->toThrow(fn (PayslipRefused $e) => expect($e->reason)->toBe(PayslipRefused::NOT_IMAGE));

    expect(Media::query()->count())->toBe(0)->and(Storage::disk('local')->allFiles())->toBe([]);
});

it('counts against the daily tries shared with the staff number', function () {
    app(UpdateSetting::class)->handle('system', 'members.verification.attempts_per_day', 2);
    $this->memberList($this->tree['union'], [['99999', 'Bello']]);

    app(SubmitStaffNumber::class)->handle($this->person, new StaffNumberProof($this->tree['union'], $this->tree['branch'], '48121', 'Ada', 'Okafor'));
    app(SubmitPayslip::class)->handle($this->person, payslipProof($this->tree, $this->payslipUpload()));

    expect(fn () => app(SubmitPayslip::class)->handle($this->person, payslipProof($this->tree, $this->payslipUpload())))
        ->toThrow(fn (ProofRefused $e) => expect($e->reason)->toBe(ProofRefused::TOO_MANY_TRIES));
    expect((int) Cache::get(SubmitStaffNumber::attemptKey($this->person)))->toBe(3);
});

it('withdraws the open payslip on a new proof and sets its file to expire now', function () {
    $first = app(SubmitPayslip::class)->handle($this->person, payslipProof($this->tree, $this->payslipUpload()));
    $this->travel(5)->minutes();

    $second = app(SubmitPayslip::class)->handle($this->person, payslipProof($this->tree, $this->payslipUpload('png')));

    $first->refresh();
    expect($first->result)->toBe(VerificationResult::Withdrawn)
        ->and($first->decided_at?->timestamp)->toBe(now()->timestamp)
        ->and($first->evidence?->expires_at?->timestamp)->toBe(now()->timestamp)
        ->and($second->result)->toBe(VerificationResult::Review)
        ->and($second->evidence?->expires_at)->toBeNull()
        ->and(Consent::query()->count())->toBe(1);
});

it('expires the open payslip when the person then sends a staff number', function () {
    $this->freezeTime();
    $first = app(SubmitPayslip::class)->handle($this->person, payslipProof($this->tree, $this->payslipUpload()));

    app(SubmitStaffNumber::class)->handle($this->person, new StaffNumberProof($this->tree['union'], $this->tree['branch'], '48121', 'Ada', 'Okafor'));

    expect($first->refresh()->result)->toBe(VerificationResult::Withdrawn)
        ->and($first->evidence?->expires_at?->timestamp)->toBe(now()->timestamp);
});

it('refuses a confirmed member', function () {
    $member = $this->joinedMember('verified', $this->tree['branch']);
    $user = $member->user()->firstOrFail();

    expect(fn () => app(SubmitPayslip::class)->handle($user, payslipProof($this->tree, $this->payslipUpload())))
        ->toThrow(fn (ProofRefused $e) => expect($e->reason)->toBe(ProofRefused::ALREADY_CONFIRMED));
    expect(Media::query()->count())->toBe(0)->and(Storage::disk('local')->allFiles())->toBe([]);
});
