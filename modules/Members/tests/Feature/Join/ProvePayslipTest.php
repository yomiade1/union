<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Core\Actions\UpdateSetting;
use Modules\Core\Media\Media;
use Modules\Members\Enums\ConsentPurpose;
use Modules\Members\Enums\VerificationMethod;
use Modules\Members\Enums\VerificationResult;
use Modules\Members\Models\Consent;
use Modules\Members\Models\MemberVerification;
use Modules\Members\Support\JoinSession;
use Modules\Orgs\Scopes\OrgScope;

beforeEach(function () {
    Storage::fake('local');
    $this->tree = $this->organisationTree();
    $this->fakeSms();
    $this->person = $this->asMember();
    $this->join = [JoinSession::KEY => ['union' => $this->tree['union']->id, 'branch' => $this->tree['branch']->id]];
});

function payslipForm(?UploadedFile $file, bool $consent = true): array
{
    return array_filter([
        'first_name' => 'Ada',
        'surname' => 'Okafor',
        'payslip' => $file,
        'consent' => $consent ? '1' : null,
    ], fn ($value): bool => $value !== null);
}

it('shows the photo input, the consent box not ticked and the time line', function () {
    $response = $this->withSession($this->join)->get('/app/join/prove/payslip')->assertOk();
    $html = (string) $response->getContent();

    $response->assertSee('<label for="payslip">Take a photo of your payslip</label>', false)
        ->assertSee('It must show your union dues. You can cover your pay.')
        ->assertSee('Take photo or choose file')
        ->assertSee('Your union usually checks a photo within 24 hours.')
        ->assertSee('We delete the photo 30 days after your union decides.')
        ->assertSee('data-help="members.join.payslip"', false)
        ->assertSee('enctype="multipart/form-data"', false);

    preg_match('/<input[^>]*type="file"[^>]*>/', $html, $file);
    preg_match('/<input[^>]*id="consent"[^>]*>/', $html, $consent);
    expect($file[0])->toContain('accept="image/jpeg,image/png,image/webp"')->toContain('capture="environment"')->toContain('id="payslip"')
        ->and($consent[0])->toContain('type="checkbox"')->not->toContain('checked')
        ->and($html)->toContain('I agree that my union and ');
});

it('hides the payslip link when payslips are off at the branch', function () {
    $visible = (string) $this->withSession($this->join)->get('/app/join/prove')->getContent();
    expect($visible)->toContain('Payslip photo');

    app(UpdateSetting::class)->handle('system', 'members.verification.payslip_enabled', false, $this->tree['union']);

    $hidden = (string) $this->get('/app/join/prove')->getContent();
    expect($hidden)->not->toContain('Payslip photo');
    $this->get('/app/join/prove/payslip')->assertRedirect('/app/join/prove');
});

it('refuses an upload without consent', function () {
    $this->withSession($this->join)->from('/app/join/prove/payslip')
        ->post('/app/join/prove/payslip', payslipForm($this->payslipUpload(), consent: false))
        ->assertRedirect('/app/join/prove/payslip');

    expect(Media::query()->count())->toBe(0);
    $html = (string) $this->get('/app/join/prove/payslip')->assertSee('<a href="#consent">Tick the box to say we can show the photo to your union</a>', false)->getContent();
    preg_match('/<input[^>]*id="consent"[^>]*>/', $html, $consent);
    expect($consent[0])->toContain('aria-describedby="consent-e"');
});

it('refuses a PDF with the message', function () {
    $pdf = UploadedFile::fake()->createWithContent('payslip.jpg', "%PDF-1.4\n%%EOF\n");

    $this->withSession($this->join)->from('/app/join/prove/payslip')
        ->post('/app/join/prove/payslip', payslipForm($pdf))->assertRedirect('/app/join/prove/payslip');

    $this->get('/app/join/prove/payslip')
        ->assertSee('Send a photo (JPG, PNG or WebP). Other files cannot be checked.');
    expect(Media::query()->count())->toBe(0);
});

it('asks for a photo when none is chosen', function () {
    $this->withSession($this->join)->post('/app/join/prove/payslip', payslipForm(null))
        ->assertSessionHasErrors(['payslip' => 'Choose a photo of your payslip']);
});

it('stores a JPEG as WebP, opens a review item and records the consent', function () {
    $this->withSession($this->join)->post('/app/join/prove/payslip', payslipForm($this->payslipUpload()))
        ->assertRedirect('/app/join/consent');

    $verification = MemberVerification::query()->withoutGlobalScope(OrgScope::class)->sole();
    expect($verification->method)->toBe(VerificationMethod::Payslip)
        ->and($verification->result)->toBe(VerificationResult::Review)
        ->and(Media::query()->sole()->mime)->toBe('image/webp')
        ->and(Consent::current($this->person, ConsentPurpose::Payslip))->toBeTrue()
        ->and(Consent::query()->sole()->ip)->toBe('127.0.0.1');
});

it('lets the camera work on the payslip page only', function () {
    expect($this->withSession($this->join)->get('/app/join/prove/payslip')->headers->get('Permissions-Policy'))->toContain('camera=(self)')
        ->and($this->get('/app/join/prove')->headers->get('Permissions-Policy'))->toContain('camera=()')
        ->and($this->get('/app/join/union')->headers->get('Permissions-Policy'))->toContain('camera=()');
});
