<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Modules\Core\Actions\UpdateSetting;
use Modules\Core\Media\Media;
use Modules\Core\Media\MediaPurpose;
use Modules\Partners\Actions\SignPartnerAgreement;
use Modules\Partners\Agreements\AgreementPdf;
use Modules\Partners\Jobs\BuildAgreementPdf;
use Modules\Partners\Models\AgreementAcceptance;
use Modules\Partners\Models\Partner;
use Modules\Partners\Notifications\AgreementSignedCopy;
use Tests\Concerns\PartnerAgreements;

uses(PartnerAgreements::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-07 09:30:00', 'Africa/Lagos'));
    Storage::fake('local');
    Notification::fake();
    app(UpdateSetting::class)->handle('system', 'brand.name', 'Kudi Union');
    app(UpdateSetting::class)->handle('system', 'brand.legal_name', 'Kudi Union Benefits Limited');
    app(UpdateSetting::class)->handle('system', 'brand.address', '12 Marina, Lagos Island, Lagos');
});

/**
 * @return array{0: AgreementAcceptance, 1: Partner, 2: Modules\Identity\Models\User}
 */
function signedForPdf(string $body = "## 1. Deals\nYou honour the deals you publish."): array
{
    Queue::fake([BuildAgreementPdf::class]);
    $agreement = test()->partnerAgreement('1.2', body: $body);
    $partner = test()->agreementPartner(['contact_email' => 'office@greencross.example']);
    $owner = test()->partnerUser($partner, attributes: ['name' => 'Adebayo Okafor', 'email' => 'adebayo@greencross.example']);
    $acceptance = app(SignPartnerAgreement::class)->handle($owner, $partner, $agreement, 'Adebayo Okafor', true, '102.89.4.17', 'Walk browser', 'en');

    return [$acceptance, $partner, $owner];
}

it('stores a private PDF owned by the acceptance and sets pdf_media_id once', function () {
    [$acceptance] = signedForPdf();

    (new BuildAgreementPdf($acceptance->id))->handle(app(AgreementPdf::class), app(Modules\Core\Media\StorePrivateFile::class));
    $acceptance->refresh();

    $media = Media::query()->sole();
    expect($acceptance->pdf_media_id)->toBe($media->id)
        ->and($media->purpose)->toBe(MediaPurpose::AGREEMENT_COPY)
        ->and($media->visibility)->toBe('private')
        ->and($media->mime)->toBe('application/pdf')
        ->and($media->expires_at)->toBeNull()
        ->and($media->owner_type)->toBe($acceptance->getMorphClass())
        ->and($media->owner_id)->toBe($acceptance->id)
        ->and(substr((string) Storage::disk('local')->get($media->path), 0, 5))->toBe('%PDF-');

    // Run again (a retry): nothing new is made.
    (new BuildAgreementPdf($acceptance->id))->handle(app(AgreementPdf::class), app(Modules\Core\Media\StorePrivateFile::class));
    expect(Media::query()->count())->toBe(1)
        ->and($acceptance->refresh()->pdf_media_id)->toBe($media->id);
});

it('prints the brand, the business, the version, the signed name and the reference, and no address or browser', function () {
    [$acceptance] = signedForPdf();

    $html = app(AgreementPdf::class)->html($acceptance);

    expect($html)->toContain('Kudi Union')
        ->toContain('Kudi Union Benefits Limited')
        ->toContain('12 Marina, Lagos Island, Lagos')
        ->toContain('GreenCross Pharmacy Limited')
        ->toContain('Version 1.2')
        ->toContain('Adebayo Okafor')
        ->toContain('7 January 2027, 09:30')
        ->toContain($acceptance->ulid)
        ->toContain('You honour the deals you publish.')
        ->not->toContain('102.89.4.17')
        ->not->toContain('Walk browser');
});

it('emails the copy with the PDF attached to the signer and the contact email', function () {
    [$acceptance, $partner, $owner] = signedForPdf();

    (new BuildAgreementPdf($acceptance->id))->handle(app(AgreementPdf::class), app(Modules\Core\Media\StorePrivateFile::class));

    Notification::assertSentTo($owner, AgreementSignedCopy::class, function (AgreementSignedCopy $notice) use ($owner): bool {
        $mail = $notice->toMail($owner);

        return $mail->subject === 'Your signed Kudi Union partner agreement'
            && in_array('Here is a copy of the partner agreement you signed on 7 January 2027. Keep it for your records.', $mail->introLines, true)
            && count($mail->rawAttachments) === 1
            && $mail->rawAttachments[0]['name'] === 'partner-agreement-1.2.pdf'
            && ($mail->rawAttachments[0]['options']['mime'] ?? null) === 'application/pdf'
            && str_starts_with($mail->rawAttachments[0]['data'], '%PDF-')
            && $notice->queue === 'messages';
    });
    Notification::assertSentOnDemand(AgreementSignedCopy::class, fn (AgreementSignedCopy $n, array $channels, AnonymousNotifiable $to): bool => $to->routes['mail'] === 'office@greencross.example');
});

it('sends the contact email no second copy when the signer uses it', function () {
    [$acceptance, $partner, $owner] = signedForPdf();
    $partner->forceFill(['contact_email' => 'Adebayo@GreenCross.example'])->save();

    (new BuildAgreementPdf($acceptance->id))->handle(app(AgreementPdf::class), app(Modules\Core\Media\StorePrivateFile::class));

    Notification::assertSentTo($owner, AgreementSignedCopy::class);
    Notification::assertSentOnDemandTimes(AgreementSignedCopy::class, 0);
});

it('keeps the stored copy when the brand is renamed after signing', function () {
    [$acceptance] = signedForPdf();
    (new BuildAgreementPdf($acceptance->id))->handle(app(AgreementPdf::class), app(Modules\Core\Media\StorePrivateFile::class));
    $media = Media::query()->sole();
    $before = Storage::disk('local')->get($media->path);
    $printed = app(AgreementPdf::class)->html($acceptance->refresh());

    app(UpdateSetting::class)->handle('system', 'brand.name', 'Renamed Benefits');
    (new BuildAgreementPdf($acceptance->id))->handle(app(AgreementPdf::class), app(Modules\Core\Media\StorePrivateFile::class));

    expect(Storage::disk('local')->get($media->path))->toBe($before)
        ->and(Media::query()->count())->toBe(1)
        ->and($printed)->toContain('Kudi Union');
});

it('never fetches remote resources: an image tag in the terms is escaped text', function () {
    Http::preventStrayRequests();
    [$acceptance] = signedForPdf('See <img src="http://example.com/track.png"> here.');

    $html = app(AgreementPdf::class)->html($acceptance);
    expect($html)->toContain('&lt;img src=&quot;http://example.com/track.png&quot;&gt;')
        ->not->toContain('<img');

    $pdf = app(AgreementPdf::class)->render($acceptance);
    expect(substr($pdf, 0, 5))->toBe('%PDF-');
});

it('builds the copy when the queue runs after signing', function () {
    $agreement = $this->partnerAgreement();
    $partner = $this->agreementPartner();
    $owner = $this->partnerUser($partner);

    // The sync queue runs the job after the signing transaction commits.
    $acceptance = app(SignPartnerAgreement::class)->handle($owner, $partner, $agreement, 'Adebayo Okafor', true, '102.89.4.17', null, 'en');

    expect($acceptance->refresh()->pdf_media_id)->not->toBeNull();
    Notification::assertSentTo($owner, AgreementSignedCopy::class);
});
