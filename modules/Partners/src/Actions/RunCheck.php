<?php

declare(strict_types=1);

namespace Modules\Partners\Actions;

use App\Support\Security\Hasher;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Modules\Core\Audit\Audit;
use Modules\Identity\Enums\UserType;
use Modules\Identity\Models\User;
use Modules\Partners\Audit\PartnersAuditAction;
use Modules\Partners\Checks\CheckInput;
use Modules\Partners\Checks\CheckManager;
use Modules\Partners\Checks\CheckResult;
use Modules\Partners\Checks\CheckStatus;
use Modules\Partners\Checks\NameMatch;
use Modules\Partners\Enums\CheckType;
use Modules\Partners\Enums\PartnerFlag;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerCheck;
use Modules\Partners\Scopes\PartnerScope;
use Modules\Partners\Support\PartnerAccess;
use Modules\Partners\Support\WorkingDays;
use Throwable;

/**
 * Runs one identity check for a partner and stores it (S4.14, ADR-040). The
 * actor holds partners.business.manage at the partner (or partners.bank.manage
 * for a bank account), is staff with partners.partners.manage, or is the
 * system. Past partners.checks.per_partner_per_day checks for the partner, or
 * partners.checks.per_user_per_day by the person (any partner, M4 close
 * review), in the Lagos day the driver is not called and an unavailable row
 * with error `cap` is stored. After partners.checks.not_found_flag_after
 * not-found answers the partner is flagged `checks_not_found`. A
 * tax, account or NIN name is scored against the partner's names; the cost
 * setting for the type is recorded when the provider answered. Audits and logs
 * hold no number and no name.
 */
final readonly class RunCheck
{
    public const string STAFF_PERMISSION = 'partners.partners.manage';

    public const string BANK_PERMISSION = 'partners.bank.manage';

    /** Types whose answer carries a name to score. */
    public const array SCORED = [CheckType::Tin, CheckType::BankAccount, CheckType::Nin];

    public function __construct(
        private CheckManager $checks,
        private Audit $audit,
        private Cache $cache,
        private FlagPartner $flag,
    ) {}

    /**
     * @throws AuthorizationException
     */
    public function handle(User|string $actor, Partner $partner, CheckType $type, CheckInput $input): PartnerCheck
    {
        $this->authorise($actor, $partner, $type);

        $driver = $this->checks->driver();
        $called = false;
        $started = hrtime(true);

        if (! $this->withinCap($partner, $actor)) {
            $result = CheckResult::unavailable('cap');
        } elseif (! $driver->supports($type)) {
            $result = CheckResult::unavailable('unsupported');
        } else {
            $called = true;
            try {
                $result = $driver->check($type, $input);
            } catch (Throwable) {
                // A driver must not throw; if one does, the task falls back to an upload all the same.
                $result = CheckResult::unavailable('bad_response');
            }
        }
        $ms = (int) round((hrtime(true) - $started) / 1_000_000);

        $score = null;
        $name = $result->name();
        if ($result->status === CheckStatus::Found && in_array($type, self::SCORED, true) && $name !== null) {
            $score = NameMatch::best($name, $partner);
        }

        $check = new PartnerCheck;
        $check->forceFill([
            'partner_id' => $partner->id,
            'driver' => $driver->name(),
            'type' => $type,
            'input_hash' => Hasher::hash($type->value.':'.$input->number, 'partner_check'),
            'status' => $result->status,
            'error' => $result->status === CheckStatus::Unavailable ? mb_substr((string) $result->error, 0, 40) : null,
            'result' => self::stored($type, $result),
            'name_score' => $score,
            'provider_ref' => $result->providerRef === null ? null : mb_substr($result->providerRef, 0, 100),
            'cost_kobo' => $called && $result->status !== CheckStatus::Unavailable ? self::cost($type) : 0,
            'requested_by_user_id' => $actor instanceof User ? $actor->id : null,
        ])->save();

        $this->audit->by($actor)->record(PartnersAuditAction::CHECK_RUN, $partner, meta: [
            'partner' => $partner->ulid,
            'check' => $check->ulid,
            'type' => $type->value,
            'driver' => $check->driver,
            'result' => $result->status->value,
            'score' => $score,
        ]);
        if ($result->status === CheckStatus::NotFound) {
            $this->flagRepeatedNotFound($partner);
        }

        Log::info('partners.check', [
            'driver' => $check->driver,
            'type' => $type->value,
            'status' => $result->status->value,
            'error' => $check->error,
            'ms' => $ms,
        ]);

        return $check;
    }

    /**
     * @throws AuthorizationException
     */
    private function authorise(User|string $actor, Partner $partner, CheckType $type): void
    {
        if (is_string($actor)) {
            if ($actor !== 'system') {
                throw new InvalidArgumentException("Checks run as a user or as the system, not [{$actor}].");
            }

            return;
        }

        $allowed = $actor->type === UserType::Staff
            ? $actor->can(self::STAFF_PERMISSION)
            : PartnerAccess::allows($actor, SaveBusinessField::PERMISSION, $partner)
                || ($type === CheckType::BankAccount && PartnerAccess::allows($actor, self::BANK_PERMISSION, $partner));

        if (! $allowed) {
            throw new AuthorizationException(__('core.errors.not_allowed'));
        }
    }

    /**
     * Counts a check against the partner's and the person's daily caps (Lagos day); false once either is passed.
     * System checks count against the partner only.
     */
    private function withinCap(Partner $partner, User|string $actor): bool
    {
        $partnerOk = $this->count('partners:checks:day:'.$partner->ulid, 'partners.checks.per_partner_per_day', 10);
        $userOk = ! $actor instanceof User || $this->count('partners:checks:user:'.$actor->ulid, 'partners.checks.per_user_per_day', 5);

        return $partnerOk && $userOk;
    }

    private function count(string $prefix, string $setting, int $default): bool
    {
        $cap = setting($setting);
        $cap = is_int($cap) && $cap > 0 ? $cap : $default;
        $day = CarbonImmutable::now(WorkingDays::TIMEZONE);
        $key = $prefix.':'.$day->toDateString();

        $this->cache->add($key, 0, $day->endOfDay()->addHour());
        $count = $this->cache->increment($key);

        return is_int($count) && $count <= $cap;
    }

    private function flagRepeatedNotFound(Partner $partner): void
    {
        $after = setting('partners.checks.not_found_flag_after');
        $after = is_int($after) && $after > 0 ? $after : 3;
        $count = PartnerCheck::query()->withoutGlobalScope(PartnerScope::class)
            ->where('partner_id', $partner->id)->where('status', CheckStatus::NotFound)->count();
        if ($count >= $after) {
            $this->flag->handle($partner, PartnerFlag::ChecksNotFound, ['count' => $count]);
        }
    }

    /**
     * The result to keep: the normalised data when found (a NIN keeps only that it was found), else nothing.
     *
     * @return array<string, mixed>|null
     */
    private static function stored(CheckType $type, CheckResult $result): ?array
    {
        if ($result->status !== CheckStatus::Found) {
            return null;
        }

        return $type === CheckType::Nin ? ['found' => true] : $result->data;
    }

    private static function cost(CheckType $type): int
    {
        $kobo = setting('partners.checks.cost_kobo.'.$type->value);

        return is_int($kobo) && $kobo > 0 ? $kobo : 0;
    }
}
