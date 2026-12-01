<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Modules\Partners\Actions\PublishAgreement;
use Modules\Partners\Actions\SignPartnerAgreement;
use Modules\Partners\Checklist\Checklist;
use Modules\Partners\Enums\RequirementStatus;
use Modules\Partners\Jobs\BuildAgreementPdf;
use Modules\Partners\Jobs\ResyncAgreementTasks;
use Modules\Partners\Models\Agreement;
use Modules\Partners\Models\Partner;
use Tests\Concerns\PartnerAgreements;

uses(PartnerAgreements::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-07 09:00:00', 'Africa/Lagos'));
    Queue::fake([BuildAgreementPdf::class]);
    Notification::fake();
});

function resignSign(Partner $partner, Agreement $agreement): void
{
    app(SignPartnerAgreement::class)->handle(test()->partnerUser($partner), $partner, $agreement, 'Adebayo Okafor', true, '102.89.4.17', null, 'en');
}

/**
 * A draft written straight to the table and published through PublishAgreement (which resyncs the tasks).
 */
function resignPublish(string $version, string $start, bool $resign): Agreement
{
    $draft = test()->partnerAgreement($version, CarbonImmutable::parse($start, 'Africa/Lagos'), $resign, ['en' => 'Fees: none for the first 3 months.'], published: false);

    return app(PublishAgreement::class)->handle(test()->asStaff(['partners.agreements.manage']), $draft);
}

it('asks for the new version: a note before its start, then the task to do with a due date, and signing it passes the task', function () {
    $partner = $this->agreementPartner();
    resignSign($partner, $this->partnerAgreement('1.0', CarbonImmutable::now()->subMonth()));
    expect($this->agreementRow($partner)->status)->toBe(RequirementStatus::Passed);

    $new = resignPublish('2.0', '2027-02-15 00:00', true);

    $row = $this->agreementRow($partner);
    expect($row->status)->toBe(RequirementStatus::Passed)
        ->and($row->note)->toBe('Sign the new version by 15 February 2027.')
        ->and($row->due_at)->toBeNull();

    // The day it starts: the daily run puts the task back to do, due on the start date, so it blocks.
    $this->travelTo(CarbonImmutable::parse('2027-02-15 00:20', 'Africa/Lagos'));
    (new ResyncAgreementTasks)->handle();
    $row = $this->agreementRow($partner);
    expect($row->status)->toBe(RequirementStatus::Missing)
        ->and($row->due_at?->equalTo($new->effective_at))->toBeTrue()
        ->and(Checklist::for($partner)->find('agreement')?->blocksNow())->toBeTrue();

    resignSign($partner, $new);
    $row = $this->agreementRow($partner);
    expect($row->status)->toBe(RequirementStatus::Passed)
        ->and($row->note)->toBeNull()
        ->and($row->due_at)->toBeNull();
});

it('passes the task early when the partner signs the upcoming version before it starts', function () {
    $partner = $this->agreementPartner();
    resignSign($partner, $this->partnerAgreement('1.0', CarbonImmutable::now()->subMonth()));
    $new = resignPublish('2.0', '2027-02-15 00:00', true);

    resignSign($partner, $new);
    expect($this->agreementRow($partner)->note)->toBeNull();

    $this->travelTo(CarbonImmutable::parse('2027-02-15 00:20', 'Africa/Lagos'));
    (new ResyncAgreementTasks)->handle();
    expect($this->agreementRow($partner)->status)->toBe(RequirementStatus::Passed);
});

it('leaves the task passed for a version that does not need signing again', function () {
    $partner = $this->agreementPartner();
    resignSign($partner, $this->partnerAgreement('1.0', CarbonImmutable::now()->subMonth()));

    resignPublish('1.1', '2027-02-15 00:00', false);
    expect($this->agreementRow($partner)->note)->toBeNull();

    $this->travelTo(CarbonImmutable::parse('2027-02-16 00:20', 'Africa/Lagos'));
    (new ResyncAgreementTasks)->handle();
    $row = $this->agreementRow($partner);
    expect($row->status)->toBe(RequirementStatus::Passed)
        ->and($row->due_at)->toBeNull();
});

it('leaves a waived agreement task alone', function () {
    $partner = $this->agreementPartner();
    resignSign($partner, $this->partnerAgreement('1.0', CarbonImmutable::now()->subMonth()));
    $row = $this->agreementRow($partner);
    $row->forceFill(['status' => RequirementStatus::Waived])->save();

    resignPublish('2.0', '2027-02-15 00:00', true);
    $this->travelTo(CarbonImmutable::parse('2027-02-15 00:20', 'Africa/Lagos'));
    (new ResyncAgreementTasks)->handle();

    expect($this->agreementRow($partner)->status)->toBe(RequirementStatus::Waived);
});

it('runs the resync every day at 00:20 Lagos on the bulk queue', function () {
    expect((new ResyncAgreementTasks)->queue)->toBe('bulk');

    $event = collect(app(Illuminate\Console\Scheduling\Schedule::class)->events())
        ->first(fn ($event): bool => str_contains((string) $event->description, 'ResyncAgreementTasks'));
    expect($event?->expression)->toBe('20 0 * * *')
        ->and($event?->timezone)->toBe('Africa/Lagos')
        ->and($event?->onOneServer)->toBeTrue();
});
