<?php

declare(strict_types=1);

namespace Modules\Partners\Actions;

use App\Support\Permissions\PlatformPermission;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use LogicException;
use Modules\Identity\Models\User;
use Modules\Partners\Enums\BankAccountStatus;
use Modules\Partners\Enums\RequirementStatus;
use Modules\Partners\Enums\RequirementType;
use Modules\Partners\Enums\ReviewStatus;
use Modules\Partners\Models\BankAccount;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerRequirement;
use Modules\Partners\Models\PartnerReview;
use Modules\Partners\Models\Requirement;
use Modules\Partners\Reviews\ReviewAccess;
use Modules\Partners\Reviews\ReviewAssigner;
use Modules\Partners\Scopes\PartnerScope;

/**
 * A reviewer passes or fails a task waiting for a person (S5.04): a fallback
 * upload, a document, a bank account in review. Only a `submitted` row. Fail
 * needs a note (5–500, shown to the partner). Written through
 * SetRequirementStatus (audited there); a bank account task also sets the
 * current bank account verified (with verified_at) or failed. While the
 * partner has an open round, only someone who may work on it decides.
 */
final readonly class DecideTask
{
    public function __construct(
        private ConnectionInterface $db,
        private SetRequirementStatus $status,
    ) {}

    /**
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function handle(User $reviewer, PartnerRequirement $row, bool $ok, ?string $note): void
    {
        $note = $note === null ? '' : trim($note);
        if (! $ok && (mb_strlen($note) < AnswerReviewItem::NOTE_MIN || mb_strlen($note) > AnswerReviewItem::NOTE_MAX)) {
            throw ValidationException::withMessages(['note' => __('partners.admin.review.errors.note', ['min' => AnswerReviewItem::NOTE_MIN, 'max' => AnswerReviewItem::NOTE_MAX])]);
        }
        if (! PlatformPermission::check($reviewer, ReviewAssigner::REVIEW)) {
            throw new AuthorizationException(__('core.errors.not_allowed'));
        }

        $this->db->transaction(function () use ($reviewer, $row, $ok, $note): void {
            $locked = PartnerRequirement::query()->withoutGlobalScope(PartnerScope::class)->whereKey($row->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== RequirementStatus::Submitted) {
                throw new LogicException('Only a task waiting for review can be decided.');
            }
            $open = PartnerReview::query()->withoutGlobalScopes()->where('partner_id', $locked->partner_id)
                ->where('status', ReviewStatus::Open)->first();
            if ($open !== null && ! ReviewAccess::mayWork($reviewer, $open)) {
                throw new AuthorizationException(__('partners.admin.review.not_yours'));
            }

            $this->status->handle($locked, $ok ? RequirementStatus::Passed : RequirementStatus::Failed, $reviewer, $ok ? '' : $note);

            $type = $locked->requirement_id === null ? null : Requirement::query()->whereKey($locked->requirement_id)->toBase()->value('type');
            if ($type === RequirementType::BankAccount->value) {
                $partner = Partner::query()->withoutGlobalScope(PartnerScope::class)->findOrFail($locked->partner_id);
                $account = BankAccount::query()->where('owner_type', $partner->getMorphClass())->where('owner_id', $partner->id)
                    ->whereIn('status', BankAccountStatus::CURRENT)->lockForUpdate()->first();
                $account?->forceFill($ok
                    ? ['status' => BankAccountStatus::Verified, 'verified_at' => Carbon::now()]
                    : ['status' => BankAccountStatus::Failed])->save();
            }

            $row->setRawAttributes($locked->getAttributes(), true);
        });
    }
}
