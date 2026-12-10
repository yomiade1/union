<?php

declare(strict_types=1);

namespace Modules\Offers\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Models\User;
use Modules\Offers\Enums\OfferStatus;
use Modules\Offers\Models\Offer;
use Modules\Offers\Notifications\OfferDecided;
use Modules\Offers\Policies\OfferPolicy;
use Modules\Partners\Models\Partner;
use Modules\Partners\Policies\PartnerPolicy;
use Modules\Partners\Support\PartnerOwners;

/**
 * What the staff review actions share (S5.14): offers.offers.review, a deal in
 * review, the note rule, and the email to the people who manage the deals.
 */
final class DecideOffer
{
    public const string PERMISSION = 'offers.offers.review';

    public const int NOTE_MIN = 5;

    public const int NOTE_MAX = 500;

    /**
     * @throws AuthorizationException
     * @throws ValidationException `offer` when it is not in review
     */
    public static function check(User $staff, Offer $offer): Partner
    {
        if (! $staff->can(self::PERMISSION)) {
            throw new AuthorizationException(__('core.errors.not_allowed'));
        }
        if ($offer->status !== OfferStatus::InReview) {
            throw ValidationException::withMessages(['offer' => __('offers.admin.errors.not_in_review')]);
        }

        return PartnerPolicy::owner($offer->partner_id) ?? throw ValidationException::withMessages(['offer' => __('offers.admin.errors.not_in_review')]);
    }

    /**
     * @throws ValidationException `note`
     */
    public static function note(?string $note): string
    {
        $note = trim((string) $note);
        if (mb_strlen($note) < self::NOTE_MIN || mb_strlen($note) > self::NOTE_MAX) {
            throw ValidationException::withMessages(['note' => __('offers.admin.errors.note', ['min' => self::NOTE_MIN, 'max' => self::NOTE_MAX])]);
        }

        return $note;
    }

    public static function tell(Partner $partner, Offer $offer, string $decision): void
    {
        $people = PartnerOwners::withPermission($partner, OfferPolicy::MANAGE);
        if ($people !== []) {
            Notification::send($people, new OfferDecided($partner->ulid, $offer->ulid, $offer->title(), $decision,
                $offer->starts_at?->toIso8601String(), $decision === 'live' || $decision === 'scheduled' ? null : $offer->review_note));
        }
    }
}
