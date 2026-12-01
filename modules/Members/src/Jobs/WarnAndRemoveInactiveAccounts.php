<?php

declare(strict_types=1);

namespace Modules\Members\Jobs;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Enums\UserType;
use Modules\Identity\Models\User;
use Modules\Members\Actions\AnonymiseAccount;
use Modules\Members\Actions\DeleteMemberAccount;
use Modules\Members\Notifications\InactiveAccountWarning;

/**
 * Daily (S3.21, SECURITY §6, ADR-036): active member accounts unused for
 * members.privacy.inactive_warn_months get InactiveAccountWarning once; those
 * unused for members.privacy.inactive_delete_months and warned at least
 * WARNING_DAYS ago are closed and anonymised at once, audited as `system`.
 * Unused since = last_seen_at (set at every sign-in), or created_at. "Warned"
 * means a warning stored after that time, so signing in again needs a new
 * warning. Staff, union and partner users are never touched. Safe to repeat.
 */
final class WarnAndRemoveInactiveAccounts implements ShouldQueue
{
    use Queueable;

    public const int CHUNK = 500;

    /** The warning text promises this many days ("Sign in within 30 days"). */
    public const int WARNING_DAYS = 30;

    public int $timeout = 3600;

    public function __construct()
    {
        $this->onQueue('bulk');
    }

    public function handle(DeleteMemberAccount $delete, AnonymiseAccount $anonymise): void
    {
        $now = CarbonImmutable::now();
        $warnMonths = self::months('members.privacy.inactive_warn_months', 23);
        // The settings refuse a removal month at or before the warning month; this guards old values.
        $deleteMonths = max(self::months('members.privacy.inactive_delete_months', 24), $warnMonths + 1);
        $warned = 0;
        $removed = 0;

        $lastWarning = DB::table('notifications')->selectRaw('max(created_at)')
            ->where('notifiable_type', (new User)->getMorphClass())
            ->whereColumn('notifiable_id', 'users.id')
            ->where('type', InactiveAccountWarning::class);

        User::query()
            ->select('users.*')
            ->selectSub($lastWarning, 'last_warned_at')
            ->where('type', UserType::Member)
            ->where('status', UserStatus::Active)
            ->whereRaw('coalesce(last_seen_at, created_at) <= ?', [$now->subMonthsNoOverflow($warnMonths)])
            ->chunkById(self::CHUNK, function (Collection $users) use ($delete, $anonymise, $now, $deleteMonths, &$warned, &$removed): void {
                foreach ($users as $user) {
                    /** @var User $user */
                    $since = CarbonImmutable::make($user->last_seen_at ?? $user->created_at) ?? $now;
                    $raw = $user->getAttributes()['last_warned_at'] ?? null;
                    $warning = is_string($raw) ? CarbonImmutable::parse($raw) : null;

                    if ($warning === null || $warning->lessThanOrEqualTo($since)) {
                        InactiveAccountWarning::send($user);
                        $warned++;

                        continue;
                    }

                    if ($since->lessThanOrEqualTo($now->subMonthsNoOverflow($deleteMonths))
                        && $warning->lessThanOrEqualTo($now->subDays(self::WARNING_DAYS))) {
                        $delete->close($user, 'system', DeleteMemberAccount::REASON_INACTIVE);
                        $anonymise->handle($user);
                        $removed++;
                    }
                }
            }, 'users.id', 'id');

        Log::info('members.inactive_accounts', ['warned' => $warned, 'removed' => $removed]);
    }

    private static function months(string $key, int $default): int
    {
        $months = setting($key);

        return is_int($months) && $months > 0 ? $months : $default;
    }
}
