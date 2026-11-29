<?php

declare(strict_types=1);

namespace Modules\Members\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Core\Media\Media;
use Modules\Identity\Models\User;
use Modules\Members\Database\Factories\MemberVerificationFactory;
use Modules\Members\Enums\VerificationMethod;
use Modules\Members\Enums\VerificationResult;
use Modules\Orgs\Concerns\BelongsToOrganisation;
use Modules\Orgs\Models\Organisation;
use Modules\Orgs\Scopes\OrgScope;

/**
 * One attempt to prove membership and its decision (ADR-030). `organisation_id`
 * is the member's organisation when they sent it; `reason` is a MatchReason or
 * RejectReason value. Actions write with forceFill: nothing is mass assignable.
 *
 * @property int $id
 * @property string $ulid
 * @property int $member_id
 * @property int $organisation_id
 * @property VerificationMethod $method
 * @property VerificationResult $result
 * @property string|null $reason
 * @property int|null $member_list_row_id
 * @property int|null $evidence_media_id
 * @property int|null $reviewer_id
 * @property string|null $note
 * @property CarbonImmutable|null $decided_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Member|null $member
 * @property-read Organisation|null $organisation
 * @property-read MemberListRow|null $row
 * @property-read Media|null $evidence
 * @property-read User|null $reviewer
 */
#[UseFactory(MemberVerificationFactory::class)]
final class MemberVerification extends Model
{
    use BelongsToOrganisation;

    /** @use HasFactory<MemberVerificationFactory> */
    use HasFactory;

    use HasUlids;

    /** @var list<string> */
    protected $fillable = [];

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
     * @return BelongsTo<Member, $this>
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class)->withoutGlobalScope(OrgScope::class);
    }

    /**
     * @return BelongsTo<Organisation, $this>
     */
    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class)->withoutGlobalScope(OrgScope::class);
    }

    /**
     * @return BelongsTo<MemberListRow, $this>
     */
    public function row(): BelongsTo
    {
        return $this->belongsTo(MemberListRow::class, 'member_list_row_id')->withoutGlobalScope(OrgScope::class);
    }

    /**
     * @return BelongsTo<Media, $this>
     */
    public function evidence(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'evidence_media_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }

    /**
     * Withdraws the member's open verification, if any, and sets its evidence file
     * to expire now (a new proof replaces it). Call inside the proof's transaction.
     */
    public static function withdrawOpenFor(int $memberId): void
    {
        $now = CarbonImmutable::now();
        $open = self::query()->withoutGlobalScope(OrgScope::class)
            ->where('member_id', $memberId)->where('result', VerificationResult::Review)
            ->lockForUpdate()->get();

        foreach ($open as $verification) {
            $verification->forceFill(['result' => VerificationResult::Withdrawn, 'decided_at' => $now])->save();
            $verification->evidence?->expireAt($now);
        }
    }

    public function isOpen(): bool
    {
        return $this->result === VerificationResult::Review;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'method' => VerificationMethod::class,
            'result' => VerificationResult::class,
            'decided_at' => 'immutable_datetime',
        ];
    }
}
