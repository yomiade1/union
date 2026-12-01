<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Partners\Actions\SyncPartnerRequirements;
use Modules\Partners\Enums\RequirementStatus;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerRequirement;

beforeEach(function () {
    Storage::fake('local');
});

function documentTaskPartner(): Partner
{
    test()->requirementSet([['key' => 'menu', 'type' => 'document', 'group' => 'proof', 'label' => ['en' => 'Price list'], 'rules' => ['formats' => ['pdf'], 'max_mb' => 2]]]);
    $partner = test()->partner(['type' => 'regulated']);
    app(SyncPartnerRequirements::class)->handle($partner);

    return $partner;
}

function documentTaskUrl(Partner $partner, string $key): string
{
    return '/partner/'.$partner->ulid.'/tasks/'.$key;
}

function documentRow(Partner $partner, string $key): PartnerRequirement
{
    return PartnerRequirement::query()->where('partner_id', $partner->id)->where('requirement_key', $key)->sole();
}

it('shows a plain upload form with the types, size and an expiry date when the document expires', function () {
    $partner = documentTaskPartner();
    $this->asPartnerUser($partner);

    $html = (string) $this->get(documentTaskUrl($partner, 'licence'))->assertOk()
        ->assertSee('Business licence')
        ->assertSee('Choose a file')
        ->assertSee('PDF, JPG or PNG, up to 10 MB.')
        ->assertSee('Expiry date')
        ->assertSee('Upload')
        ->getContent();
    expect($html)->toContain('enctype="multipart/form-data"')
        ->toContain('action="'.url('/partner/'.$partner->ulid.'/tasks/licence/document').'"')
        ->toContain('accept=".pdf,application/pdf,.jpg,.jpeg,image/jpeg,.png,image/png"')
        ->toContain('name="_token"')
        ->toContain('type="date"')
        ->not->toContain('wire:model');

    $this->get(documentTaskUrl($partner, 'menu'))->assertOk()
        ->assertSee('PDF, up to 2 MB.')
        ->assertDontSee('Expiry date');
});

it('takes the file as a plain multipart post and shows what is on file', function () {
    $partner = documentTaskPartner();
    $this->asPartnerUser($partner);

    $this->post(documentTaskUrl($partner, 'licence').'/document', [
        'file' => $this->documentUpload('pdf'),
        'expires_on' => now()->addYear()->toDateString(),
    ])->assertRedirect(url(documentTaskUrl($partner, 'licence')));

    expect(documentRow($partner, 'licence')->status)->toBe(RequirementStatus::Submitted);
    $this->get(documentTaskUrl($partner, 'licence'))->assertOk()
        ->assertSee('Uploaded '.now()->setTimezone('Africa/Lagos')->format('j M Y'))
        ->assertSee('Expires '.now()->addYear()->format('j M Y'))
        ->assertSee('Download')
        ->assertSee('/documents/'.documentRow($partner, 'licence')->ulid.'?expires=', false);
});

it('shows a message for each reason a file is refused', function (string $kind, string $message) {
    $partner = documentTaskPartner();
    $this->asPartnerUser($partner);
    $file = match ($kind) {
        'not_allowed' => UploadedFile::fake()->createWithContent('a.pdf', '<html><body>x</body></html>'),
        'too_large' => $this->documentUpload('pdf', 10 * 1024 + 10),
        'too_small' => UploadedFile::fake()->image('a.jpg', 100, 100),
        'unreadable' => UploadedFile::fake()->createWithContent('a.jpg', substr((string) file_get_contents((string) ($photo = UploadedFile::fake()->image('b.jpg', 800, 800))->getRealPath()), 0, 400)),
        'no_file' => null,
        default => $this->documentUpload('pdf'),
    };

    $data = array_filter([
        'file' => $file,
        'expires_on' => $kind === 'no_expiry' ? null : now()->addYear()->toDateString(),
    ]);
    $this->post(documentTaskUrl($partner, 'licence').'/document', $data)
        ->assertRedirect(url(documentTaskUrl($partner, 'licence')))->assertSessionHasErrors();
    $this->followingRedirects()->post(documentTaskUrl($partner, 'licence').'/document', $data)
        ->assertOk()->assertSee($message)->assertSee('data-error-summary', false);

    expect(documentRow($partner, 'licence')->status)->toBe(RequirementStatus::Missing);
})->with([
    ['not_allowed', 'This file type cannot be used. Upload a PDF, JPG or PNG.'],
    ['too_large', 'The file is too large. Upload a file under 10 MB.'],
    ['too_small', 'The photo is too small to read. Take it closer.'],
    ['unreadable', 'We could not read this file. Try another one.'],
    ['no_expiry', 'Enter an expiry date after today.'],
    ['no_file', 'Choose a file to upload.'],
]);
