<?php

declare(strict_types=1);

namespace Modules\Partners\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Identity\Models\User;
use Modules\Partners\Concerns\BelongsToPartner;
use Modules\Partners\Database\Factories\PartnerReviewFactory;
use Modules\Partners\Enums\RejectReason;
use Modules\Partners\Enums\ReviewDecision;
use Modules\Partners\Enums\ReviewItemResult;
use Modules\Partners\Enums\ReviewStatus;
use Modules\Partners\Reviews\ResolvedReviewItem;
use Modules\Partners\Reviews\ReviewChecklist;
use Modules\Partners\Scopes\PartnerScope;

/**
 * One review round of a partner (S5.01, ADR-046): opened each time the partner
 * is sent for review, with its due time, reviewer, checklist answers (item key
 * => {result, note, by, at}) and decision. At most one open round per partner.
 * Written with forceFill by the review actions.
 *
 * @property int $id
 * @property string $ulid
 * @property int $partner_id
 * @property int $round
 * @property ReviewStatus $status
 * @property int|null $reviewer_id
 * @property CarbonImmutable|null $assigned_at
 * @property CarbonImmutable|null $started_at
 * @property CarbonImmutable $sla_due_at
 * @property CarbonImmutable|null $reminded_at
 * @property array<string, array{result: string|null, note: string|null, by: string|null, at: string|null}> $checklist
 * @property ReviewDecision|null $decision
 * @property RejectReason|null $reason
 * @property string|null $message
 * @property int|null $first_approved_by
 * @property CarbonImmutable|null $first_approved_at
 * @property int|null $decided_by
 * @property CarbonImmutable|null $decided_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Partner|null $partner
 * @property-read User|null $reviewer
 */
#[UseFactory(PartnerReviewFactory::class)]
final class PartnerReview extends Model
{
    use BelongsToPartner;

    /** @use HasFactory<PartnerReviewFactory> */
    use HasFactory;

    use HasUlids;

    /** @var list<string> */
    protected $fillable = [];

    /** @var array<string, mixed> */
    protected $attributes = [
        'status' => 'open',
        'checklist' => '{}',
    ];

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    /**
     * @return BelongsTo<Partner, $this>
     */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class)->withoutGlobalScope(PartnerScope::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }

    public function isOpen(): bool
    {
        return $this->status === ReviewStatus::Open;
    }

    public function isOverdue(): bool
    {
        return $this->isOpen() && $this->sla_due_at->isPast();
    }

    /**
     * The partner's checklist items with this round's answers, in checklist order.
     * Keys answered in the round but no longer on the checklist are left out.
     *
     * @return list<array{item: ResolvedReviewItem, result: ReviewItemResult|null, note: string|null}>
     */
    public function items(): array
    {
        $partner = $this->partner;
        if ($partner === null) {
            return [];
        }

        $items = [];
        foreach (ReviewChecklist::for($partner) as $item) {
            $answer = $this->checklist[$item->key] ?? null;
            $result = is_array($answer) && is_string($answer['result'] ?? null) ? ReviewItemResult::tryFrom($answer['result']) : null;
            $note = is_array($answer) && is_string($answer['note'] ?? null) ? $answer['note'] : null;
            $items[] = ['item' => $item, 'result' => $result, 'note' => $note];
        }

        return $items;
    }

    public function allAnswered(): bool
    {
        foreach ($this->items() as $row) {
            if ($row['result'] === null) {
                return false;
            }
        }

        return true;
    }

    public function allPassed(): bool
    {
        foreach ($this->items() as $row) {
            if ($row['result'] !== ReviewItemResult::Pass) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'round' => 'integer',
            'status' => ReviewStatus::class,
            'assigned_at' => 'immutable_datetime',
            'started_at' => 'immutable_datetime',
            'sla_due_at' => 'immutable_datetime',
            'reminded_at' => 'immutable_datetime',
            'checklist' => 'array',
            'decision' => ReviewDecision::class,
            'reason' => RejectReason::class,
            'first_approved_at' => 'immutable_datetime',
            'decided_at' => 'immutable_datetime',
        ];
    }
}
