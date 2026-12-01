<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Modules\Core\Actions\UpdateSetting;
use Modules\Core\Audit\AuditEntry;
use Modules\Partners\Actions\SyncPartnerRequirements;
use Modules\Partners\Actions\UploadPartnerDocument;
use Modules\Partners\Enums\RequirementStatus;
use Modules\Partners\Jobs\RemindExpiringDocuments;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerRequirement;
use Modules\Partners\Notifications\DocumentExpired;
use Modules\Partners\Notifications\DocumentExpiring;
use Modules\Partners\Support\PartnerRoles;

beforeEach(function () {
    Storage::fake('local');
    Notification::fake();
    $this->travelTo(CarbonImmutable::parse('2027-02-01 09:00', 'Africa/Lagos'));
    $this->owned = $this->partner(['type' => 'regulated']);
    app(SyncPartnerRequirements::class)->handle($this->owned);
    $this->owner = $this->partnerUser($this->owned);
    $this->manager = $this->partnerUser($this->owned, PartnerRoles::MANAGER);
    $this->cashier = $this->partnerUser($this->owned, PartnerRoles::CASHIER);
    $this->row = PartnerRequirement::query()->where('partner_id', $this->owned->id)->where('requirement_key', 'licence')->sole();
});

function uploadLicence(PartnerRequirement $row, Partner $partner, int $daysLeft): void
{
    $user = test()->partnerUser($partner);
    app(UploadPartnerDocument::class)->handle($user, $row, test()->documentUpload('pdf'), CarbonImmutable::today('Africa/Lagos')->addDays($daysLeft));
}

function runReminders(): void
{
    (new RemindExpiringDocuments)->handle();
}

it('reminds the people who manage the business 30, 14 and 3 days before, once each', function () {
    uploadLicence($this->row, $this->owned, 30);

    runReminders();
    Notification::assertSentTo([$this->owner, $this->manager], DocumentExpiring::class, fn (DocumentExpiring $n): bool => $n->partner === $this->owned->ulid
        && $n->label === 'Business licence' && $n->date === CarbonImmutable::today('Africa/Lagos')->addDays(30)->toDateString());
    Notification::assertNotSentTo($this->cashier, DocumentExpiring::class);
    expect($this->row->refresh()->reminded_days)->toBe(30);

    $this->travel(1)->day();
    runReminders();
    $this->travel(15)->days();
    runReminders();
    expect($this->row->refresh()->reminded_days)->toBe(14);
    Notification::assertSentToTimes($this->owner, DocumentExpiring::class, 2);

    $this->travel(11)->days();
    runReminders();
    Notification::assertSentToTimes($this->owner, DocumentExpiring::class, 3);
    expect($this->row->refresh()->reminded_days)->toBe(3);
});

it('sends one reminder when it runs twice on the same day', function () {
    uploadLicence($this->row, $this->owned, 14);

    runReminders();
    runReminders();

    Notification::assertSentToTimes($this->owner, DocumentExpiring::class, 1);
});

it('marks the document expired the day after, with a note, a notice and an audit by the system', function () {
    uploadLicence($this->row, $this->owned, 3);

    $this->travel(3)->days();
    runReminders();
    expect($this->row->refresh()->status)->toBe(RequirementStatus::Submitted);
    Notification::assertNotSentTo($this->owner, DocumentExpired::class);

    $this->travel(1)->day();
    runReminders();
    runReminders();

    $row = $this->row->refresh();
    expect($row->status)->toBe(RequirementStatus::Expired)
        ->and($row->note)->toBe('This document expired on 4 Feb 2027. Upload a new one.');
    Notification::assertSentToTimes($this->owner, DocumentExpired::class, 1);
    Notification::assertSentTo($this->manager, DocumentExpired::class);
    Notification::assertNotSentTo($this->cashier, DocumentExpired::class);

    $entry = AuditEntry::query()->where('action', 'partners.requirement.status_changed')->latest('id')->first();
    expect($entry?->actor_id)->toBeNull()
        ->and($entry?->actor_label)->toBe('system')
        ->and($entry?->meta)->toMatchArray(['requirement' => 'licence', 'old' => 'submitted', 'new' => 'expired']);
});

it('starts the reminders again after a new upload', function () {
    uploadLicence($this->row, $this->owned, 14);
    runReminders();
    expect($this->row->refresh()->reminded_days)->toBe(14);

    uploadLicence($this->row->refresh(), $this->owned, 14);
    expect($this->row->refresh()->reminded_days)->toBeNull();
    runReminders();

    Notification::assertSentToTimes($this->owner, DocumentExpiring::class, 2);
});

it('skips rows that no longer apply and rows still to do', function () {
    uploadLicence($this->row, $this->owned, 14);
    $this->row->refresh()->forceFill(['applies' => false])->save();
    $missing = $this->partner(['type' => 'regulated']);
    app(SyncPartnerRequirements::class)->handle($missing);
    PartnerRequirement::query()->where('partner_id', $missing->id)->where('requirement_key', 'licence')->update(['expires_at' => CarbonImmutable::today('Africa/Lagos')->addDays(14)->toDateString()]);

    runReminders();

    Notification::assertNothingSent();
});

it('reads the reminder days from the setting', function () {
    app(UpdateSetting::class)->handle('system', 'partners.documents.remind_days', [7]);
    uploadLicence($this->row, $this->owned, 14);
    runReminders();
    Notification::assertNothingSent();

    $this->travel(7)->days();
    runReminders();
    Notification::assertSentTo($this->owner, DocumentExpiring::class);
});

it('logs counts only', function () {
    Log::spy();
    uploadLicence($this->row, $this->owned, 30);

    runReminders();

    Log::shouldHaveReceived('info')->with('partners.documents.reminded', ['reminded' => 1, 'expired' => 0])->once();
});

it('writes the mail with the document, the date and a link to the partner portal', function () {
    $mail = (new DocumentExpiring($this->owned->ulid, 'Business licence', '2027-03-03'))->toMail($this->owner);

    expect($mail->subject)->toBe('Action needed: your Business licence expires on 3 March 2027')
        ->and($mail->introLines[0])->toBe('Upload a new one in the partner portal so your deals keep running.')
        ->and($mail->actionText)->toBe('Open the partner portal')
        ->and($mail->actionUrl)->toBe(url('/partner/'.$this->owned->ulid));
    expect((new DocumentExpired($this->owned->ulid, 'Business licence', '2027-03-03'))->toMail($this->owner)->subject)
        ->toBe('Action needed: your Business licence has expired');
});

it('runs daily at 07:20 Lagos time on the bulk queue', function () {
    expect((new RemindExpiringDocuments)->queue)->toBe('bulk');

    $event = collect(app(Illuminate\Console\Scheduling\Schedule::class)->events())
        ->first(fn ($event): bool => str_contains((string) $event->description, 'RemindExpiringDocuments'));
    expect($event?->expression)->toBe('20 7 * * *')
        ->and($event?->timezone)->toBe('Africa/Lagos')
        ->and($event?->onOneServer)->toBeTrue();
});
