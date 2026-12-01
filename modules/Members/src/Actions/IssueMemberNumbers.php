<?php

declare(strict_types=1);

namespace Modules\Members\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Members\Models\Member;
use Modules\Orgs\Scopes\OrgScope;

/**
 * Gives a member their member number `{brand code}-{state}-{number}` and a random
 * card number, once (ADR-030). Never changes either after that: a new brand code
 * applies to new members only (docs/CONFIGURATION.md §4).
 */
final class IssueMemberNumbers
{
    public const string SEQUENCE = 'member_no_seq';

    /** Crockford base32: no I, L, O or U. */
    public const string CARD_ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

    public const int CARD_LENGTH = 16;

    public const string DEFAULT_STATE = 'NG';

    public function handle(Member $member): void
    {
        DB::transaction(function () use ($member): void {
            $row = Member::query()->withoutGlobalScope(OrgScope::class)->lockForUpdate()->findOrFail($member->id);
            if ($row->member_no !== null) {
                return;
            }

            $state = $row->organisation->state ?? $row->union->state ?? self::DEFAULT_STATE;
            $next = DB::selectOne('select nextval(?) as n', [self::SEQUENCE]);

            $row->forceFill([
                'member_no' => sprintf('%s-%s-%06d', (string) brand('code'), $state, (int) $next->n),
                'card_no' => $row->card_no ?? $this->cardNumber(),
            ])->save();
        });

        $member->refresh();
    }

    private function cardNumber(): string
    {
        do {
            $card = '';
            for ($i = 0; $i < self::CARD_LENGTH; $i++) {
                $card .= self::CARD_ALPHABET[random_int(0, strlen(self::CARD_ALPHABET) - 1)];
            }
        } while (Member::query()->withoutGlobalScope(OrgScope::class)->where('card_no', $card)->exists());

        return $card;
    }
}
