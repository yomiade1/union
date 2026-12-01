<?php

declare(strict_types=1);

namespace Modules\Partners\Jobs;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Modules\Identity\Enums\RoleContext;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Enums\UserType;
use Modules\Identity\Models\User;
use Modules\Identity\Support\Roles;
use Modules\Partners\Actions\SaveBusinessField;
use Modules\Partners\Actions\SetRequirementStatus;
use Modules\Partners\Enums\PartnerStatus;
use Modules\Partners\Enums\PartnerUserStatus;
use Modules\Partners\Enums\RequirementStatus;
use Modules\Partners\Enums\RequirementType;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerRequirement;
use Modules\Partners\Notifications\DocumentExpired;
use Modules\Partners\Notifications\DocumentExpiring;
use Modules\Partners\Requirements\ResolvedRequirement;
use Modules\Partners\Scopes\PartnerScope;
use Modules\Partners\Support\WorkingDays;

/**
 * Daily at 07:20 Lagos (S4.13, ARCHITECTURE §8 "document expiry reminders"):
 * for each applying document task (and check task switched to an upload) that
 * is sent, done or waived and has an expiry date, reminds the people who
 * manage the business when the days left are one of
 * partners.documents.remind_days (once per value: reminded_days), and marks
 * the task expired by the system the day after the date, telling them again.
 * Logs counts only.
 */
final class RemindExpiringDocuments implements ShouldQueue
{
    use Queueable;

    public const int CHUNK = 500;

    /** @var list<int> */
    public const array DEFAULT_DAYS = [30, 14, 3];

    /** @var array<int, Collection<int, User>> partner id => people to tell */
    private array $owners = [];

    public function __construct()
    {
        $this->onQueue('bulk');
    }

    public function handle(): void
    {
        $today = CarbonImmutable::today(WorkingDays::TIMEZONE)->toDateString();
        $days = self::remindDays();
        $status = app(SetRequirementStatus::class);
        $reminded = 0;
        $expired = 0;

        PartnerRequirement::query()->withoutGlobalScope(PartnerScope::class)
            ->join('requirements', 'requirements.id', '=', 'partner_requirements.requirement_id')
            ->where('partner_requirements.applies', true)
            ->whereNotNull('partner_requirements.expires_at')
            ->whereIn('partner_requirements.status', [RequirementStatus::Submitted->value, RequirementStatus::Passed->value, RequirementStatus::Waived->value])
            ->where(fn ($query) => $query->where('requirements.type', RequirementType::Document->value)
                ->orWhere(fn ($check) => $check->where('requirements.type', RequirementType::Check->value)->where('partner_requirements.fallback', true)))
            ->select(['partner_requirements.*', 'requirements.label as requirement_label'])
            ->chunkById(self::CHUNK, function (Collection $rows) use ($today, $days, $status, &$reminded, &$expired): void {
                $partners = Partner::query()->withoutGlobalScope(PartnerScope::class)
                    ->whereIn('id', $rows->pluck('partner_id')->unique()->all())
                    ->where('status', '!=', PartnerStatus::Offboarded->value)
                    ->get()->keyBy('id');

                /** @var PartnerRequirement $row */
                foreach ($rows as $row) {
                    $partner = $partners->get($row->partner_id);
                    if (! $partner instanceof Partner || $row->expires_at === null) {
                        continue;
                    }

                    $date = $row->expires_at->toDateString();
                    $left = (int) CarbonImmutable::parse($today)->diffInDays(CarbonImmutable::parse($date), false);
                    $label = self::label($row);

                    if ($left < 0) {
                        $note = __('partners.documents.expired_note', ['date' => CarbonImmutable::parse($date)->format('j M Y')]);
                        $status->handle($row, RequirementStatus::Expired, null, $note);
                        Notification::send($this->ownersOf($partner), new DocumentExpired($partner->ulid, $label, $date));
                        $expired++;
                    } elseif (in_array($left, $days, true) && $row->reminded_days !== $left) {
                        Notification::send($this->ownersOf($partner), new DocumentExpiring($partner->ulid, $label, $date));
                        $row->forceFill(['reminded_days' => $left])->save();
                        $reminded++;
                    }
                }
            }, 'partner_requirements.id', 'id');

        Log::info('partners.documents.reminded', ['reminded' => $reminded, 'expired' => $expired]);
    }

    /**
     * partners.documents.remind_days as whole numbers.
     *
     * @return list<int>
     */
    public static function remindDays(): array
    {
        $value = setting('partners.documents.remind_days');
        if (! is_array($value)) {
            return self::DEFAULT_DAYS;
        }

        return array_values(array_unique(array_map('intval', array_filter($value, 'is_numeric'))));
    }

    /**
     * The task's label from the requirement row selected with it.
     */
    private static function label(PartnerRequirement $row): string
    {
        $raw = $row->getAttribute('requirement_label');
        $texts = is_string($raw) ? json_decode($raw, true) : null;

        return ResolvedRequirement::textFor($row->requirement_key, is_array($texts) ? $texts : [], 'label');
    }

    /**
     * Active partner accounts holding partners.business.manage at the partner (one query per partner).
     *
     * @return Collection<int, User>
     */
    private function ownersOf(Partner $partner): Collection
    {
        return $this->owners[$partner->id] ??= User::query()
            ->where('type', UserType::Partner)
            ->where('status', UserStatus::Active)
            ->whereIn('id', fn ($query) => $query->select('partner_user.user_id')->from('partner_user')
                ->join('roles', 'roles.id', '=', 'partner_user.role_id')
                ->join('role_has_permissions', 'role_has_permissions.role_id', '=', 'roles.id')
                ->join('permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')
                ->where('partner_user.partner_id', $partner->id)
                ->where('partner_user.status', PartnerUserStatus::Active->value)
                ->where('roles.context', RoleContext::Partner->value)
                ->where('permissions.guard_name', Roles::GUARD)
                ->where('permissions.name', SaveBusinessField::PERMISSION))
            ->get();
    }
}
