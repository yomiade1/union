<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Core\Actions\UpdateSetting;
use Modules\Core\Audit\AuditEntry;
use Modules\Identity\Models\User;
use Modules\Partners\Actions\RequestChanges;
use Modules\Partners\Actions\SaveBusinessField;
use Modules\Partners\Actions\SubmitPartnerForReview;
use Modules\Partners\Data\ChangeItem;
use Modules\Partners\Enums\PartnerField;
use Modules\Partners\Enums\PartnerStatus;
use Modules\Partners\Enums\RequirementStatus;
use Modules\Partners\Enums\ReviewDecision;
use Modules\Partners\Enums\ReviewStatus;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerRequirement;
use Modules\Partners\Models\PartnerReview;
use Modules\Partners\Models\PartnerUser;
use Modules\Partners\Models\ReviewRequest;
use Modules\Partners\Notifications\ChangesRequested;
use Modules\Partners\Panels\Admin\Resources\ReviewResource\Pages\ReviewPartner;
use Modules\Partners\Panels\Partner\Pages\Home;

const CHANGES_FIELDS = ['legal_name' => 'Ade Pharmacy Limited', 'owner_name' => 'Adebayo Okafor', 'owner_role' => 'owner'];

beforeEach(function () {
    $this->travelTo(Carbon::parse('2027-01-11 10:00', 'Africa/Lagos'));
    Notification::fake();
    app(UpdateSetting::class)->handle('system', 'partners.review.assignment', 'manual');
});

function changesRound(Partner $partner): PartnerReview
{
    return PartnerReview::query()->withoutGlobalScopes()->where('partner_id', $partner->id)->where('status', ReviewStatus::Open)->sole();
}

function changesOwner(Partner $partner): User
{
    return User::query()->whereKey(PartnerUser::query()->where('partner_id', $partner->id)->value('user_id'))->sole();
}

/**
 * @return array<string, array{status: string, decided_at: string|null}>
 */
function changesTaskStates(Partner $partner, array $except): array
{
    return PartnerRequirement::query()->where('partner_id', $partner->id)->whereNotIn('requirement_key', $except)->orderBy('requirement_key')->get()
        ->mapWithKeys(fn (PartnerRequirement $row): array => [$row->requirement_key => [
            'status' => $row->status->value,
            'decided_at' => $row->decided_at?->toIso8601String(),
        ]])->all();
}

it('PTR-07: asks for two fields, shows only those with notes, keeps every other task and sends again', function () {
    $partner = $this->submittedPartner(CHANGES_FIELDS);
    PartnerRequirement::query()->where('partner_id', $partner->id)->update(['decided_at' => Carbon::now()->subHour()]);
    $before = changesTaskStates($partner, ['business_details', 'owner']);
    $this->asReviewer();

    Livewire::test(ReviewPartner::class, ['record' => changesRound($partner)->ulid])
        ->callAction('request_changes', data: [
            'fields' => ['website' => true, 'owner_name' => true],
            'fields_notes' => ['website' => 'Use your shop website, not the social page.', 'owner_name' => 'Write the full name on your ID.'],
        ])
        ->assertHasNoActionErrors()
        ->assertRedirect();

    $partner->refresh();
    expect($partner->status)->toBe(PartnerStatus::ChangesRequested)
        ->and(PartnerReview::query()->withoutGlobalScopes()->where('partner_id', $partner->id)->sole()->decision)->toBe(ReviewDecision::ChangesRequested)
        ->and(ReviewRequest::openFor($partner)->pluck('key')->all())->toBe(['website', 'owner_name'])
        ->and(PartnerRequirement::query()->where('partner_id', $partner->id)->whereIn('requirement_key', ['business_details', 'owner'])->pluck('status')->map->value->unique()->all())->toBe(['failed'])
        ->and(changesTaskStates($partner, ['business_details', 'owner']))->toBe($before);

    $owner = changesOwner($partner);
    $this->actingAs($owner);
    Filament::setCurrentPanel(Filament::getPanel('partner'));
    $this->get(Home::getUrl(panel: 'partner', tenant: $partner))->assertOk()
        ->assertSee('We need a few changes before you can go live')
        ->assertSee('Use your shop website, not the social page.')
        ->assertSee('Write the full name on your ID.')
        ->assertSee(__('partners.task.fields.owner_name'))
        ->assertSee('Needs a change');

    app(SaveBusinessField::class)->handle($owner, $partner, PartnerField::Website, 'https://shop.example.org');
    app(SaveBusinessField::class)->handle($owner, $partner, PartnerField::OwnerName, 'Adebayo Chukwuemeka Okafor');
    expect(ReviewRequest::openFor($partner)->count())->toBe(0);

    app(SubmitPartnerForReview::class)->handle($owner, $partner->refresh());
    $round = changesRound($partner);
    expect($round->round)->toBe(2)
        ->and($partner->refresh()->status)->toBe(PartnerStatus::Submitted)
        ->and(changesTaskStates($partner, ['business_details', 'owner']))->toBe($before);
});

it('needs a note on every ticked item', function () {
    $partner = $this->submittedPartner(CHANGES_FIELDS);
    $this->asReviewer();

    Livewire::test(ReviewPartner::class, ['record' => changesRound($partner)->ulid])
        ->callAction('request_changes', data: ['tasks' => ['cac' => true], 'tasks_notes' => ['cac' => '']])
        ->assertHasActionErrors(['tasks_notes.cac']);
    expect(fn () => app(RequestChanges::class)->handle($this->asReviewer(), changesRound($partner), [ChangeItem::task('cac', 'No')]))
        ->toThrow(ValidationException::class, 'Write a note of 5 to 500 characters.');
    expect(fn () => app(RequestChanges::class)->handle($this->asReviewer(), changesRound($partner), []))
        ->toThrow(ValidationException::class);
    expect($partner->refresh()->status)->toBe(PartnerStatus::Submitted);
});

it('refuses a task or field the business does not have', function () {
    $partner = $this->submittedPartner(CHANGES_FIELDS);
    $reviewer = $this->asReviewer();

    expect(fn () => app(RequestChanges::class)->handle($reviewer, changesRound($partner), [ChangeItem::task('licence', 'Upload the licence.')]))
        ->toThrow(ValidationException::class, 'This task or detail is not part of this business.');
    expect(fn () => app(RequestChanges::class)->handle($reviewer, changesRound($partner), [ChangeItem::field('favourite_colour', 'Pick a colour.')]))
        ->toThrow(ValidationException::class, 'This task or detail is not part of this business.');
    expect(ReviewRequest::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('refuses staff without partners.reviews.decide', function () {
    $partner = $this->submittedPartner(CHANGES_FIELDS);
    $plain = $this->staff(['core.admin.access', 'partners.applications.review']);

    expect(fn () => app(RequestChanges::class)->handle($plain, changesRound($partner), [ChangeItem::task('cac', 'Upload the full certificate.')]))
        ->toThrow(AuthorizationException::class);
});

it('audits the keys and field names, never the notes', function () {
    $partner = $this->submittedPartner(CHANGES_FIELDS);
    app(RequestChanges::class)->handle($this->asReviewer(), changesRound($partner), [
        ChangeItem::task('cac', 'Upload the full certificate, all pages.'),
        ChangeItem::field('website', 'Use your shop website.'),
    ], 'Thanks, nearly there.');

    $entry = AuditEntry::query()->where('action', 'partners.review.changes_requested')->sole();
    expect($entry->meta)->toEqualCanonicalizing(['partner' => $partner->ulid, 'round' => 1, 'tasks' => ['cac'], 'fields' => ['website'], 'note_set' => true])
        ->and(json_encode($entry->toArray()))->not->toContain('full certificate')->not->toContain('shop website')->not->toContain('nearly there');
});

it('emails the labels of what to change and not the notes', function () {
    $partner = $this->submittedPartner(CHANGES_FIELDS);
    app(RequestChanges::class)->handle($this->asReviewer(), changesRound($partner), [
        ChangeItem::task('cac', 'Upload the full certificate, all pages.'),
        ChangeItem::field('website', 'Use your shop website.'),
    ]);

    $owner = changesOwner($partner);
    Notification::assertSentTo($owner, ChangesRequested::class, function (ChangesRequested $n) use ($owner): bool {
        $html = (string) $n->toMail($owner)->render();

        return $n->toMail($owner)->subject === 'We need a few changes before you can go live' && str_contains($html, 'Website')
            && str_contains($html, 'Open the partner portal to see what to change.') && ! str_contains($html, 'full certificate')
            && ! str_contains($html, 'shop website');
    });
    expect(PartnerRequirement::query()->where('partner_id', $partner->id)->where('requirement_key', 'cac')->sole()->status)->toBe(RequirementStatus::Failed);
});
