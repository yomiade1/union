<?php

declare(strict_types=1);

namespace Modules\Partners\Support;

use App\Support\Phone\PhoneNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Modules\Partners\Data\ApplicationData;
use Modules\Partners\Enums\PartnerStatus;
use Modules\Partners\Models\Partner;
use Modules\Partners\Scopes\PartnerScope;

/**
 * Finds partners an application may duplicate (S4.07, PARTNERS §5 Stage 1):
 * the same CONFIRMED contact phone in any state (M4 close review: an
 * unconfirmed number proves nothing), or a business name at least
 * partners.duplicates.min_similarity (pg_trgm, in hundredths) like the
 * application's in the same state. Offboarded and deleted partners are left
 * out. Every value goes in as a binding. Partner scope is lifted: the point is
 * to see other partners.
 */
final class DuplicateFinder
{
    /** Attribute set on each result: which signal matched (PHONE or NAME). */
    public const string SIGNAL = 'duplicate_signal';

    /** Attribute set on each result: the name similarity, 0 to 1. */
    public const string SCORE = 'duplicate_score';

    /** Attribute: whether the name matched as well (false = phone only, shown without a name). */
    public const string NAMED = 'duplicate_named';

    public const string PHONE = 'phone';

    public const string NAME = 'name';

    public const int MAX = 3;

    /**
     * At most three partners, phone matches first, then by similarity.
     *
     * @return Collection<int, Partner>
     */
    public function find(ApplicationData $data): Collection
    {
        return $this->match($data->businessName, $data->state, $data->phone);
    }

    /**
     * As find(), for a business name, state and contact phone (also used when staff set up a partner, S4.24).
     *
     * @return Collection<int, Partner>
     */
    public function match(string $name, string $state, PhoneNumber $phone): Collection
    {
        $phoneHash = $phone->hash();
        $threshold = ((int) setting('partners.duplicates.min_similarity')) / 100;

        $found = $this->open()
            ->select('partners.*')
            ->selectRaw('similarity(lower(trading_name), lower(?)) as '.self::SCORE, [$name])
            ->selectRaw('(contact_phone_hash = ? and contact_phone_confirmed_at is not null) as phone_match', [$phoneHash])
            ->selectRaw('(state = ? and similarity(lower(trading_name), lower(?)) >= ?) as name_match', [$state, $name, $threshold])
            ->where(function (Builder $query) use ($phoneHash, $name, $threshold, $state): void {
                $query->where(fn (Builder $query): Builder => $query->where('contact_phone_hash', $phoneHash)->whereNotNull('contact_phone_confirmed_at'))
                    ->orWhere(function (Builder $query) use ($name, $threshold, $state): void {
                        $query->where('state', $state)
                            ->whereRaw('similarity(lower(trading_name), lower(?)) >= ?', [$name, $threshold]);
                    });
            })
            ->orderByDesc('phone_match')
            ->orderByDesc(self::SCORE)
            ->orderBy('id')
            ->limit(self::MAX)
            ->get();

        return $found->each(function (Partner $partner): void {
            $partner->setAttribute(self::SIGNAL, (bool) $partner->getAttribute('phone_match') ? self::PHONE : self::NAME);
            $partner->setAttribute(self::SCORE, round((float) $partner->getAttribute(self::SCORE), 2));
            // Whether the name matched too: a phone-only match is never shown by name (M4 close review).
            $partner->setAttribute(self::NAMED, (bool) $partner->getAttribute('name_match'));
            $partner->offsetUnset('phone_match');
            $partner->offsetUnset('name_match');
        });
    }

    /**
     * Other partners in the state whose trading name is close to $name (signal NAME, with SCORE), for a partner whose
     * trading or legal name changed after it applied (M4 close review). At most MAX.
     *
     * @return Collection<int, Partner>
     */
    public function matchName(string $name, string $state, Partner $except): Collection
    {
        $threshold = ((int) setting('partners.duplicates.min_similarity')) / 100;

        return $this->open()
            ->select('partners.*')
            ->selectRaw('similarity(lower(trading_name), lower(?)) as '.self::SCORE, [$name])
            ->where('state', $state)
            ->whereKeyNot($except->id)
            ->whereRaw('similarity(lower(trading_name), lower(?)) >= ?', [$name, $threshold])
            ->orderByDesc(self::SCORE)
            ->orderBy('id')
            ->limit(self::MAX)
            ->get()
            ->each(function (Partner $partner): void {
                $partner->setAttribute(self::SIGNAL, self::NAME);
                $partner->setAttribute(self::NAMED, true);
                $partner->setAttribute(self::SCORE, round((float) $partner->getAttribute(self::SCORE), 2));
            });
    }

    /**
     * Other partners with the same CAC number (S4.16).
     *
     * @return Collection<int, Partner>
     */
    public function findByCac(string $cacNo, Partner $except): Collection
    {
        return $this->open()
            ->where('cac_no', $cacNo)
            ->whereKeyNot($except->id)
            ->orderBy('id')
            ->limit(self::MAX)
            ->get();
    }

    /**
     * @return Builder<Partner>
     */
    private function open(): Builder
    {
        return Partner::query()->withoutGlobalScope(PartnerScope::class)
            ->where('status', '!=', PartnerStatus::Offboarded->value);
    }
}
