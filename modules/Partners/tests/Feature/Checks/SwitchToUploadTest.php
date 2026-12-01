<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Modules\Partners\Actions\LookUpCac;
use Modules\Partners\Actions\SwitchToUpload;
use Modules\Partners\Actions\SyncPartnerRequirements;
use Modules\Partners\Actions\UploadPartnerDocument;
use Modules\Partners\Enums\CacType;
use Modules\Partners\Enums\RequirementStatus;
use Modules\Partners\Exceptions\DocumentRefused;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerRequirement;
use Modules\Partners\Panels\Partner\Pages\Task;

function uploadPartner(): Partner
{
    $partner = test()->partner(['trading_name' => 'Adebayo Stores']);
    app(SyncPartnerRequirements::class)->handle($partner);

    return $partner;
}

function uploadRow(Partner $partner, string $key = 'cac'): PartnerRequirement
{
    return PartnerRequirement::query()->where('partner_id', $partner->id)->where('requirement_key', $key)->sole();
}

beforeEach(function () {
    $this->checks = $this->fakeChecks();
    Storage::fake('local');
});

it('sets fallback and the note', function () {
    $partner = uploadPartner();

    app(SwitchToUpload::class)->handle(uploadRow($partner), 'timeout');

    $row = uploadRow($partner);
    expect($row->fallback)->toBeTrue()
        ->and($row->note)->toBe("We could not check this automatically. Upload your certificate and we'll check it by hand.")
        ->and($row->status)->toBe(RequirementStatus::Missing);
});

it('lets the partner choose the upload themselves', function () {
    $partner = uploadPartner();
    $this->asPartnerUser($partner);

    Livewire::test(Task::class, ['key' => 'tax_number'])
        ->call('useUpload')
        ->assertHasNoErrors();

    expect(uploadRow($partner, 'tax_number')->fallback)->toBeTrue();
    $this->get('/partner/'.$partner->ulid.'/tasks/tax_number')->assertOk()
        ->assertSee('enctype="multipart/form-data"', false);
});

it('clears fallback after a later lookup finds the number', function () {
    $partner = uploadPartner();
    $user = $this->partnerUser($partner);

    app(LookUpCac::class)->handle($user, $partner, CacType::Rc, '1234999');
    expect(uploadRow($partner)->fallback)->toBeTrue();

    app(LookUpCac::class)->handle($user, $partner, CacType::Rc, '1234567');
    $row = uploadRow($partner);
    expect($row->fallback)->toBeFalse()
        ->and($row->note)->toBeNull();
});

it('takes the fallback formats and size for the upload', function () {
    $this->requirementSet([['key' => 'cac_strict', 'type' => 'check', 'group' => 'proof',
        'rules' => ['check' => 'cac', 'fallback_formats' => ['pdf'], 'fallback_max_mb' => 1]]]);
    $partner = test()->partner(['type' => 'regulated']);
    app(SyncPartnerRequirements::class)->handle($partner);
    $user = $this->partnerUser($partner);
    app(SwitchToUpload::class)->handle(uploadRow($partner, 'cac_strict'), 'chosen');

    expect(fn () => app(UploadPartnerDocument::class)->handle($user, uploadRow($partner, 'cac_strict'), $this->documentUpload('jpg'), null))
        ->toThrow(DocumentRefused::class);
    expect(fn () => app(UploadPartnerDocument::class)->handle($user, uploadRow($partner, 'cac_strict'), $this->documentUpload('pdf', 1100), null))
        ->toThrow(DocumentRefused::class);

    app(UploadPartnerDocument::class)->handle($user, uploadRow($partner, 'cac_strict'), $this->documentUpload('pdf', 200), null);
    expect(uploadRow($partner, 'cac_strict')->status)->toBe(RequirementStatus::Submitted);
});

it('refuses an upload on a check task that has not fallen back', function () {
    $partner = uploadPartner();
    $user = $this->partnerUser($partner);

    expect(fn () => app(UploadPartnerDocument::class)->handle($user, uploadRow($partner), $this->documentUpload('pdf'), null))
        ->toThrow(InvalidArgumentException::class);
});

it('lists a fallback upload on the Documents page with the link to upload a new one', function () {
    $partner = uploadPartner();
    $user = $this->asPartnerUser($partner);
    app(SwitchToUpload::class)->handle(uploadRow($partner), 'timeout');
    app(UploadPartnerDocument::class)->handle($user, uploadRow($partner), $this->documentUpload('pdf'), null);

    $this->get('/partner/'.$partner->ulid.'/documents')->assertOk()
        ->assertSee('CAC registration')
        ->assertSee('href="'.url('/partner/'.$partner->ulid.'/tasks/cac').'"', false);
});
