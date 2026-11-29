<?php

declare(strict_types=1);

namespace Modules\Members\Data;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Modules\Members\Actions\SubmitStaffNumber;
use Modules\Members\Enums\MemberStatus;
use Modules\Members\Models\Member;

/**
 * What a member card shows (S3.14): name, union, branch (null at the union itself),
 * member ID, card number grouped for reading, valid-until date and whether the person
 * is retired. Nothing else: no phone and no staff number.
 */
final readonly class CardView
{
    public const string DATE_FORMAT = 'j M Y';

    public function __construct(
        public string $name,
        public string $union,
        public ?string $branch,
        public ?string $memberNo,
        public ?string $cardNo,
        public string $validUntil,
        public bool $hasEnd,
        public bool $retired,
    ) {}

    public static function for(Member $member): self
    {
        $union = $member->union;
        $organisation = $member->organisation;
        $branch = $organisation !== null && $union !== null && $organisation->id !== $union->id ? $organisation->name : null;
        $due = $member->recheck_due_at;

        return new self(
            name: (string) $member->user?->name,
            union: (string) ($union->name ?? $organisation?->name),
            branch: $branch,
            memberNo: $member->member_no,
            cardNo: $member->card_no,
            validUntil: $due === null
                ? (string) __('members.card.no_end')
                : self::date($due),
            hasEnd: $due !== null,
            retired: $member->status === MemberStatus::Retired,
        );
    }

    /**
     * The card number in groups of four (`K7QM 2XPA 9DRT 4WNC`), or null when none is issued.
     */
    public function cardNoGrouped(): ?string
    {
        return $this->cardNo === null ? null : implode(' ', str_split($this->cardNo, 4));
    }

    public function place(): string
    {
        return $this->branch === null ? $this->union : $this->union.' · '.$this->branch;
    }

    public static function date(DateTimeInterface $at): string
    {
        // Laravel keeps Carbon's locale in step with the app locale.
        return CarbonImmutable::instance($at)->setTimezone(SubmitStaffNumber::TIMEZONE)->translatedFormat(self::DATE_FORMAT);
    }
}
