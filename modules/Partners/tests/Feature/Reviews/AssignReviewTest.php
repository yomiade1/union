<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Core\Audit\AuditEntry;
use Modules\Partners\Actions\AssignReview;
use Modules\Partners\Actions\TakeReview;
use Modules\Partners\Enums\PartnerStatus;
use Modules\Partners\Models\PartnerReview;
use Modules\Partners\Notifications\ReviewAssigned;
use Modules\Partners\Panels\Admin\Resources\ReviewResource\Pages\ListReviews;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2027-01-11 10:00', 'Africa/Lagos'));
    Notification::fake();
});

function roundOf(Modules\Partners\Models\Partner $partner): PartnerReview
{
    return PartnerReview::query()->withoutGlobalScopes()->where('partner_id', $partner->id)->sole();
}

it('spreads three submissions over three reviewers in turn', function () {
    $reviewers = collect(range(1, 3))->map(fn () => $this->staff(['core.admin.access', 'partners.applications.review']));

    $assigned = collect(range(1, 3))
        ->map(fn (int $i) => roundOf($this->submittedPartner(['trading_name' => "Shop {$i}"]))->reviewer_id)
        ->sort()->values()->all();

    expect($assigned)->toBe($reviewers->pluck('id')->sort()->values()->all());
    Notification::assertSentTo($reviewers[0], ReviewAssigned::class, fn (ReviewAssigned $n): bool => $n->business !== '' && $n->due !== '');
});

it('leaves new rounds unassigned when the setting is manual', function () {
    $this->staff(['core.admin.access', 'partners.applications.review']);
    app(Modules\Core\Actions\UpdateSetting::class)->handle('system', 'partners.review.assignment', 'manual');

    expect(roundOf($this->submittedPartner())->reviewer_id)->toBeNull();
    Notification::assertNothingSentTo(Modules\Identity\Models\User::query()->get());
});

it('lets staff with partners.reviews.assign give a round to a reviewer', function () {
    app(Modules\Core\Actions\UpdateSetting::class)->handle('system', 'partners.review.assignment', 'manual');
    $review = roundOf($this->submittedPartner());
    $reviewer = $this->staff(['core.admin.access', 'partners.applications.review']);
    $manager = $this->asStaff(['partners.applications.review', 'partners.reviews.assign']);

    Livewire::test(ListReviews::class)
        ->callTableAction('assign', $review, data: ['reviewer' => $reviewer->ulid])
        ->assertHasNoTableActionErrors();

    expect($review->refresh()->reviewer_id)->toBe($reviewer->id)->and($review->assigned_at)->not->toBeNull();
    $entry = AuditEntry::query()->where('action', 'partners.review.assigned')->sole();
    expect($entry->actor_id)->toBe($manager->id)
        ->and($entry->meta)->toEqualCanonicalizing(['review' => $review->ulid, 'user' => $reviewer->ulid]);
    Notification::assertSentTo($reviewer, ReviewAssigned::class);
});

it('refuses to assign without partners.reviews.assign, or to someone who cannot review', function () {
    app(Modules\Core\Actions\UpdateSetting::class)->handle('system', 'partners.review.assignment', 'manual');
    $review = roundOf($this->submittedPartner());
    $reviewer = $this->staff(['core.admin.access', 'partners.applications.review']);
    $notReviewer = $this->staff(['core.admin.access']);
    $plain = $this->staff(['core.admin.access', 'partners.applications.review']);
    $manager = $this->staff(['core.admin.access', 'partners.reviews.assign']);

    expect(fn () => app(AssignReview::class)->handle($plain, $review, $reviewer))->toThrow(AuthorizationException::class)
        ->and(fn () => app(AssignReview::class)->handle($manager, $review, $notReviewer))->toThrow(ValidationException::class);
    expect($review->refresh()->reviewer_id)->toBeNull();
});

it('takes the unassigned round due first and starts it', function () {
    app(Modules\Core\Actions\UpdateSetting::class)->handle('system', 'partners.review.assignment', 'manual');
    $later = $this->submittedPartner(['trading_name' => 'Later']);
    roundOf($later)->forceFill(['sla_due_at' => now()->addDays(3)])->save();
    $first = $this->submittedPartner(['trading_name' => 'First']);
    roundOf($first)->forceFill(['sla_due_at' => now()->addHour()])->save();
    $reviewer = $this->asReviewer();

    $taken = app(TakeReview::class)->handle($reviewer);

    expect($taken->partner_id)->toBe($first->id)
        ->and($taken->reviewer_id)->toBe($reviewer->id)
        ->and($taken->started_at)->not->toBeNull()
        ->and($first->refresh()->status)->toBe(PartnerStatus::InReview)
        ->and($later->refresh()->status)->toBe(PartnerStatus::Submitted)
        ->and(AuditEntry::query()->where('action', 'partners.review.started')->sole()->meta)->toEqualCanonicalizing(['review' => $taken->ulid, 'user' => $reviewer->ulid]);

    expect(app(TakeReview::class)->handle($reviewer)->partner_id)->toBe($later->id)
        ->and(app(TakeReview::class)->handle($reviewer))->toBeNull();
});

it('refuses to take a round someone else is reviewing', function () {
    $other = $this->staff(['core.admin.access', 'partners.applications.review']);
    $review = roundOf($this->submittedPartner());
    expect($review->reviewer_id)->toBe($other->id);
    $me = $this->staff(['core.admin.access', 'partners.applications.review']);

    expect(fn () => app(TakeReview::class)->handle($me, $review))->toThrow(ValidationException::class);
});
