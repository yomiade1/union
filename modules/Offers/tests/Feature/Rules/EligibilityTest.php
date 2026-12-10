<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Models\User;
use Modules\Members\Models\Dependant;
use Modules\Offers\Contracts\RedemptionStats;
use Modules\Offers\Models\Offer;
use Modules\Offers\Rules\Eligibility;
use Modules\Offers\Rules\UseRefusal;
use Modules\Partners\Models\PartnerLocation;
use Modules\Partners\Scopes\PartnerScope;

beforeEach(function () {
    // Monday 11 January 2027, 10:00 in Lagos: the live partner's shop is open (weekdays 8am to 6pm).
    $this->travelTo(Carbon::parse('2027-01-11 10:00', 'Africa/Lagos'));
    $this->tree = $this->organisationTree();
    $this->partnerLive = $this->livePartner();
    $this->shop = PartnerLocation::query()->withoutGlobalScope(PartnerScope::class)->where('partner_id', $this->partnerLive->id)->sole();
});

function eligibleMember(string $status = 'verified', ?string $branch = null): User
{
    $member = test()->joinedMember($status, test()->tree[$branch ?? 'branch']);

    return $member->user()->firstOrFail();
}

/**
 * @return list<string>
 */
function visibleTitles(User $user): array
{
    return app(Eligibility::class)->visibleTo($user)->orderBy('offers.id')->get()->map(fn (Offer $o): string => $o->title())->all();
}

function useCheck(User $user, Offer $offer, ?PartnerLocation $at = null): ?UseRefusal
{
    return app(Eligibility::class)->usableBy($user, $offer->refresh(), $at ?? test()->shop, CarbonImmutable::now())->refusal;
}

it('shows deals by union, branch or any organisation above it, and state', function () {
    $tree = $this->tree;
    $this->offer($this->partnerLive, ['title' => ['en' => 'Everyone']]);
    $this->offer($this->partnerLive, ['title' => ['en' => 'Our union'], 'targeting' => ['unions' => [$tree['union']->ulid], 'branches' => [], 'states' => []]]);
    $this->offer($this->partnerLive, ['title' => ['en' => 'Our council'], 'targeting' => ['unions' => [], 'branches' => [$tree['council']->ulid], 'states' => []]]);
    $this->offer($this->partnerLive, ['title' => ['en' => 'Lagos'], 'targeting' => ['unions' => [], 'branches' => [], 'states' => ['LA']]]);
    $this->offer($this->partnerLive, ['title' => ['en' => 'Teachers'], 'targeting' => ['unions' => [$tree['other_union']->ulid], 'branches' => [], 'states' => []]]);
    $this->offer($this->partnerLive, ['title' => ['en' => 'Kano'], 'targeting' => ['unions' => [], 'branches' => [], 'states' => ['KN']]]);

    expect(visibleTitles(eligibleMember()))->toBe(['Everyone', 'Our union', 'Our council', 'Lagos'])
        ->and(visibleTitles(eligibleMember('verified', 'other_branch')))->toBe(['Everyone', 'Lagos', 'Teachers']);
});

it('hides the deals of a paused partner, and deals not started or ended', function () {
    $paused = $this->livePartner();
    $paused->forceFill(['status' => 'paused'])->save();
    $this->offer($paused, ['title' => ['en' => 'Paused shop']]);
    $this->offer($this->partnerLive, ['title' => ['en' => 'Later'], 'starts_at' => now()->addDay()]);
    $this->offer($this->partnerLive, ['title' => ['en' => 'Over'], 'starts_at' => now()->subDays(9), 'ends_at' => now()->subDay()]);
    $this->offer($this->partnerLive, ['title' => ['en' => 'Draft']], 'draft');
    $this->offer($this->partnerLive, ['title' => ['en' => 'Now']]);

    expect(visibleTitles(eligibleMember()))->toBe(['Now']);
});

it('hides in-store deals with no open shop, but not online deals', function () {
    $closed = $this->livePartner();
    PartnerLocation::query()->withoutGlobalScope(PartnerScope::class)->where('partner_id', $closed->id)->update(['status' => 'closed']);
    $this->offer($closed, ['title' => ['en' => 'No shop']]);
    $this->offer($closed, ['title' => ['en' => 'Online'], 'type' => 'online_code']);

    expect(visibleTitles(eligibleMember()))->toBe(['Online']);
});

it('shows a family member the deals of the member who added them', function () {
    $tree = $this->tree;
    $member = $this->joinedMember('verified', $tree['branch']);
    $family = $this->member(['phone_e164' => '+2348039990001']);
    Dependant::factory()->create(['member_id' => $member->id, 'user_id' => $family->id, 'status' => 'active']);
    $this->offer($this->partnerLive, ['title' => ['en' => 'Our union'], 'targeting' => ['unions' => [$tree['union']->ulid], 'branches' => [], 'states' => []]]);

    expect(visibleTitles($family))->toBe(['Our union'])
        ->and(useCheck($family, Offer::query()->withoutGlobalScopes()->sole()))->toBeNull();
});

it('lets a member still being checked see deals but not use them', function () {
    $pending = eligibleMember('pending');
    $offer = $this->offer($this->partnerLive);

    expect(visibleTitles($pending))->toBe(['15% off medicines'])
        ->and(useCheck($pending, $offer))->toBe(UseRefusal::Pending)
        ->and(useCheck($this->member(['phone_e164' => '+2348039990002']), $offer))->toBe(UseRefusal::NotMember);
});

it('gives each refusal reason', function () {
    $user = eligibleMember();
    $other = PartnerLocation::factory()->create(['partner_id' => $this->livePartner()->id]);
    $sunday = Carbon::parse('2027-01-10 10:00', 'Africa/Lagos');

    expect(useCheck($user, $this->offer($this->partnerLive, [], 'paused')))->toBe(UseRefusal::NotLive)
        ->and(useCheck($user, $this->offer($this->partnerLive, ['starts_at' => now()->addHour()])))->toBe(UseRefusal::NotStarted)
        ->and(useCheck($user, $this->offer($this->partnerLive, ['starts_at' => now()->subDays(2), 'ends_at' => now()->subMinute()])))->toBe(UseRefusal::Ended)
        ->and(useCheck($user, $this->offer($this->partnerLive), $other))->toBe(UseRefusal::NotHere)
        ->and(useCheck($user, $this->offer($this->partnerLive, ['schedule' => ['mon' => [['15:00', '17:00']]]])))->toBe(UseRefusal::ClosedNow)
        ->and(useCheck($user, $this->offer($this->partnerLive, ['meta' => ['stopped' => true]])))->toBe(UseRefusal::BudgetReached)
        ->and(useCheck($user, $this->offer($this->partnerLive)))->toBeNull();

    $this->travelTo($sunday);
    expect(useCheck($user, $this->offer($this->partnerLive)))->toBe(UseRefusal::ClosedNow);
});

it('counts the limits through the redemption stats', function () {
    $user = eligibleMember();
    $offer = $this->offer($this->partnerLive, ['limits' => ['per_member' => ['count' => 2, 'period' => 'week'], 'per_day' => 10, 'total' => 100, 'budget_kobo' => 500000]]);
    $stats = new class implements RedemptionStats
    {
        public array $counts = ['person' => 0, 'day' => 0, 'total' => 0, 'discount' => 0];

        public ?CarbonImmutable $since = null;

        public function personUses(Offer $offer, User $user, ?CarbonImmutable $since): int
        {
            $this->since = $since;

            return $this->counts['person'];
        }

        public function uses(Offer $offer, ?CarbonImmutable $since): int
        {
            return $since === null ? $this->counts['total'] : $this->counts['day'];
        }

        public function discountKobo(Offer $offer): int
        {
            return $this->counts['discount'];
        }

        public function categoryBills(int $categoryTermId, CarbonImmutable $since): array
        {
            return ['count' => 0, 'average_kobo' => 0];
        }
    };
    app()->instance(RedemptionStats::class, $stats);

    expect(useCheck($user, $offer))->toBeNull()
        ->and($stats->since?->toDateTimeString())->toBe('2027-01-11 00:00:00');
    $stats->counts['person'] = 2;
    expect(useCheck($user, $offer))->toBe(UseRefusal::MemberLimit);
    $stats->counts = ['person' => 0, 'day' => 10, 'total' => 0, 'discount' => 0];
    expect(useCheck($user, $offer))->toBe(UseRefusal::DayLimit);
    $stats->counts = ['person' => 0, 'day' => 0, 'total' => 100, 'discount' => 0];
    expect(useCheck($user, $offer))->toBe(UseRefusal::TotalLimit);
    $stats->counts = ['person' => 0, 'day' => 0, 'total' => 0, 'discount' => 500000];
    expect(useCheck($user, $offer))->toBe(UseRefusal::BudgetReached);
});

it('lists the visible deals in one query', function () {
    $user = eligibleMember();
    foreach (range(1, 5) as $i) {
        $this->offer($this->partnerLive, ['title' => ['en' => "Deal {$i}"]]);
    }
    $query = app(Eligibility::class)->visibleTo($user);

    DB::enableQueryLog();
    $found = $query->get();
    expect($found)->toHaveCount(5)->and(DB::getQueryLog())->toHaveCount(1);
});
