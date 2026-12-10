<?php

declare(strict_types=1);

namespace Modules\Partners\Reviews;

use Illuminate\Support\Facades\Cache;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Enums\UserType;
use Modules\Identity\Models\User;
use Modules\Partners\Actions\AssignReview;
use Modules\Partners\Models\PartnerReview;
use Spatie\Permission\Exceptions\PermissionDoesNotExist;

/**
 * Round robin for review rounds (S5.03, ADR-046): the next reviewer is the
 * active staff account holding partners.applications.review whose last
 * assignment is oldest (never assigned first), then the lowest id. assign()
 * picks and writes under one cache lock, so two rounds opened at the same
 * moment never go to the same person by accident.
 */
final readonly class ReviewAssigner
{
    public const string REVIEW = 'partners.applications.review';

    private const string LOCK = 'partners:review-assigner';

    public function __construct(private AssignReview $assign) {}

    public function next(): ?User
    {
        try {
            $query = User::permission(self::REVIEW);
        } catch (PermissionDoesNotExist) {
            return null;
        }

        return $query->where('type', UserType::Staff)
            ->where('status', UserStatus::Active)
            ->orderByRaw('(select max(r.assigned_at) from partner_reviews r where r.reviewer_id = users.id) asc nulls first')
            ->orderBy('users.id')
            ->first();
    }

    /**
     * Gives an unassigned open round to the next reviewer. Returns them, or null when nobody can review.
     */
    public function assign(PartnerReview $review): ?User
    {
        return Cache::lock(self::LOCK, 10)->block(5, function () use ($review): ?User {
            $fresh = PartnerReview::query()->withoutGlobalScopes()->find($review->id);
            if ($fresh === null || ! $fresh->isOpen() || $fresh->reviewer_id !== null) {
                return null;
            }
            $reviewer = $this->next();
            if ($reviewer !== null) {
                $this->assign->assign($fresh, $reviewer, 'system');
                $review->setRawAttributes($fresh->getAttributes(), true);
            }

            return $reviewer;
        });
    }
}
