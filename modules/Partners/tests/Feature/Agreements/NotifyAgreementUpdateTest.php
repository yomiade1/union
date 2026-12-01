<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Modules\Partners\Jobs\NotifyAgreementUpdate;
use Modules\Partners\Models\Agreement;
use Modules\Partners\Models\AgreementAcceptance;
use Modules\Partners\Models\Partner;
use Modules\Partners\Notifications\AgreementUpdated;
use Modules\Partners\Support\PartnerRoles;

function notifyAgreement(string $version, bool $resign = true, ?CarbonImmutable $at = null, bool $published = true, string $type = 'partner'): Agreement
{
    $agreement = new Agreement;
    $agreement->forceFill([
        'type' => $type,
        'version' => $version,
        'summary' => ['en' => str_repeat('A plain summary of the terms. ', 3)],
        'body' => ['en' => 'The full terms.'],
        'changes' => ['en' => 'Fees: none for the first 3 months.'],
        'effective_at' => $at ?? CarbonImmutable::parse('2027-02-15 00:00', 'Africa/Lagos'),
        'requires_resign' => $resign,
        'published_at' => $published ? CarbonImmutable::now() : null,
    ])->save();

    return $agreement;
}

function notifySigned(Agreement $agreement, Partner $partner): void
{
    $acceptance = new AgreementAcceptance;
    $acceptance->forceFill([
        'agreement_id' => $agreement->id,
        'acceptor_type' => $partner->getMorphClass(),
        'acceptor_id' => $partner->id,
        'user_id' => test()->partnerUser($partner)->id,
        'signed_name' => 'Adebayo Okafor',
        'locale' => 'en',
        'summary_hash' => hash('sha256', 'summary'),
    ])->save();
}

it('tells the owners of partners that signed an earlier version, and nobody else', function () {
    Notification::fake();
    $old = notifyAgreement('1.0', at: CarbonImmutable::now()->subMonth());
    $signed = $this->partner(['trading_name' => 'Signed Pharmacy']);
    notifySigned($old, $signed);
    $owner = PartnerRoles::OWNER;
    $owners = [$this->partnerUser($signed, $owner), $this->partnerUser($signed, $owner)];
    $finance = $this->partnerUser($signed, PartnerRoles::FINANCE);
    $unsigned = $this->partner(['trading_name' => 'Unsigned Pharmacy']);
    $stranger = $this->partnerUser($unsigned, $owner);
    $new = notifyAgreement('2.0');
    notifySigned($new, $unsigned); // signing the new version early is not "an earlier version"

    (new NotifyAgreementUpdate($new->id))->handle();

    // Three owners at the signed partner: the two above and the one notifySigned made.
    Notification::assertSentTimes(AgreementUpdated::class, 3);
    foreach ($owners as $user) {
        Notification::assertSentTo($user, AgreementUpdated::class, fn (AgreementUpdated $n): bool => $n->partner === $signed->ulid);
    }
    Notification::assertNotSentTo([$finance, $stranger], AgreementUpdated::class);
});

it('says to sign again only when the new version requires it', function () {
    Notification::fake();
    $old = notifyAgreement('1.0', at: CarbonImmutable::now()->subMonth());
    $partner = $this->partner();
    notifySigned($old, $partner);
    $owner = $this->partnerUser($partner);

    (new NotifyAgreementUpdate(notifyAgreement('2.0', resign: true)->id))->handle();
    (new NotifyAgreementUpdate(notifyAgreement('3.0', resign: false, at: CarbonImmutable::parse('2027-03-15 00:00', 'Africa/Lagos'))->id))->handle();

    $mails = [];
    Notification::assertSentTo($owner, AgreementUpdated::class, function (AgreementUpdated $n) use ($owner, &$mails): bool {
        $mails[] = $n->toMail($owner);

        return true;
    });
    expect($mails)->toHaveCount(2);
    [$resign, $plain] = $mails[0]->subject === 'Our partner agreement is changing on 15 February 2027' ? $mails : array_reverse($mails);
    expect($resign->subject)->toBe('Our partner agreement is changing on 15 February 2027')
        ->and($resign->introLines)->toContain('Fees: none for the first 3 months.')
        ->and($resign->introLines)->toContain('Sign the new version in the partner portal before 15 February 2027 to keep your deals running.')
        ->and($plain->subject)->toBe('Our partner agreement is changing on 15 March 2027')
        ->and(implode(' ', $plain->introLines))->not->toContain('Sign the new version');
});

it('does nothing for a draft', function () {
    Notification::fake();
    $old = notifyAgreement('1.0', at: CarbonImmutable::now()->subMonth());
    notifySigned($old, $this->partner());

    (new NotifyAgreementUpdate(notifyAgreement('2.0', published: false)->id))->handle();

    Notification::assertNothingSent();
});
