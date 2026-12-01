<?php

declare(strict_types=1);

namespace Modules\Partners\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use LogicException;
use Modules\Core\Audit\Audit;
use Modules\Identity\Models\User;
use Modules\Partners\Audit\PartnersAuditAction;
use Modules\Partners\Checks\CheckStatus;
use Modules\Partners\Checks\CheckTasks;
use Modules\Partners\Data\CacCorrection;
use Modules\Partners\Enums\CheckType;
use Modules\Partners\Enums\PartnerFlag;
use Modules\Partners\Enums\RequirementStatus;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerCheck;
use Modules\Partners\Models\PartnerRequirement;
use Modules\Partners\Support\DuplicateFinder;
use Modules\Partners\Support\PartnerAccess;
use Modules\Partners\Support\WorkingDays;

/**
 * The partner confirms (or corrects) what a CAC lookup found (S4.16, PTR-03,
 * PARTNERS §5). Writes the legal name, registered address and registration
 * date (the corrected values when given) and, when the owner is not given
 * yet, the first director as owner. The task passes when the requirement
 * auto-passes and nothing was corrected, else it is sent for review. Flags
 * for review: `cac_corrected`, `new_business` (registered within
 * partners.flags.new_business_months) and `duplicate_cac` (another partner,
 * not offboarded, with the same number). Audits the check ulid and whether it
 * was corrected; never the number or a name.
 */
final readonly class ConfirmCacLookup
{
    /** Owner roles for the directors' roles (partners.owner_role values). */
    private const array OWNER_ROLES = ['director' => 'director', 'proprietor' => 'owner', 'trustee' => 'director'];

    public function __construct(
        private ConnectionInterface $db,
        private Audit $audit,
        private SetRequirementStatus $status,
        private FlagPartner $flag,
        private DuplicateFinder $duplicates,
        private RefreshFieldRequirements $refresh,
        private CheckTasks $tasks,
    ) {}

    /**
     * @throws AuthorizationException
     * @throws InvalidArgumentException when the check is not this task's found CAC lookup
     * @throws LogicException when the partner cannot change its details now
     * @throws ValidationException
     */
    public function handle(User $actor, PartnerRequirement $row, PartnerCheck $check, ?CacCorrection $correction): void
    {
        $partner = CheckTasks::partnerOf($row);
        if (! PartnerAccess::allows($actor, SaveBusinessField::PERMISSION, $partner)) {
            throw new AuthorizationException(__('core.errors.not_allowed'));
        }
        CheckTasks::ensureEditable($partner);
        $requirement = $this->tasks->requirementFor($row, CheckType::Cac);
        if ($check->partner_id !== $partner->id || $row->check_id !== $check->id
            || $check->type !== CheckType::Cac || $check->status !== CheckStatus::Found) {
            throw new InvalidArgumentException('The check is not this task\'s CAC lookup.');
        }

        $found = self::found($check);
        $values = $found;
        $corrected = false;
        if ($correction !== null) {
            $values = self::validated($correction);
            $corrected = $values !== $found;
        }

        $this->db->transaction(function () use ($actor, $partner, $row, $check, $requirement, $values, $found, $corrected): void {
            $changes = [
                'legal_name' => $values['legal_name'],
                'registered_address' => $values['address'],
                'cac_registered_on' => $values['registered_on'],
            ];
            if (blank($partner->owner_name) && blank($partner->owner_role)) {
                $director = self::firstDirector($check);
                if ($director !== null) {
                    $changes['owner_name'] = $director['name'];
                    $changes['owner_role'] = $director['role'];
                }
            }
            $partner->forceFill($changes)->save();

            $this->status->handle($row, $requirement->autoPass && ! $corrected ? RequirementStatus::Passed : RequirementStatus::Submitted, $actor);

            if ($corrected) {
                $this->flag->handle($partner, PartnerFlag::CacCorrected, ['check' => $check->ulid]);
            }
            $registered = $values['registered_on'] ?? $found['registered_on'];
            if ($registered !== null && CarbonImmutable::parse($registered)->isAfter(
                CarbonImmutable::today(WorkingDays::TIMEZONE)->subMonthsNoOverflow(self::newBusinessMonths()),
            )) {
                $this->flag->handle($partner, PartnerFlag::NewBusiness, ['check' => $check->ulid]);
            }
            $others = $partner->cac_no === null ? collect() : $this->duplicates->findByCac($partner->cac_no, $partner);
            if ($others->isNotEmpty()) {
                $this->flag->handle($partner, PartnerFlag::DuplicateCac, ['partners' => $others->pluck('ulid')->all()]);
            }

            $this->refresh->handle($partner, $actor);

            $this->audit->by($actor)->record(PartnersAuditAction::CAC_CONFIRMED, $partner, meta: [
                'partner' => $partner->ulid,
                'check' => $check->ulid,
                'corrected' => $corrected,
            ]);
        });
    }

    /**
     * What the lookup found, as the values to save.
     *
     * @return array{legal_name: string|null, address: string|null, registered_on: string|null}
     */
    public static function found(PartnerCheck $check): array
    {
        $result = $check->result ?? [];
        $text = fn (string $key, int $max): ?string => is_string($result[$key] ?? null) && trim($result[$key]) !== ''
            ? mb_substr(trim($result[$key]), 0, $max) : null;

        return [
            'legal_name' => $text('legal_name', 200),
            'address' => $text('address', 300),
            'registered_on' => $text('registered_on', 10),
        ];
    }

    /**
     * The directors the lookup found, each {name, role}.
     *
     * @return list<array{name: string, role: string}>
     */
    public static function directors(PartnerCheck $check): array
    {
        $directors = [];
        foreach (is_array($check->result['directors'] ?? null) ? $check->result['directors'] : [] as $director) {
            if (is_array($director) && is_string($director['name'] ?? null) && trim($director['name']) !== '') {
                $directors[] = ['name' => trim($director['name']), 'role' => is_string($director['role'] ?? null) ? $director['role'] : 'director'];
            }
        }

        return $directors;
    }

    public static function newBusinessMonths(): int
    {
        $months = setting('partners.flags.new_business_months');

        return is_int($months) && $months > 0 ? $months : 6;
    }

    /**
     * @return array{name: string, role: string}|null
     */
    private static function firstDirector(PartnerCheck $check): ?array
    {
        $first = self::directors($check)[0] ?? null;
        if ($first === null) {
            return null;
        }

        return [
            'name' => mb_substr(mb_convert_case(mb_strtolower($first['name']), MB_CASE_TITLE), 0, 150),
            'role' => self::OWNER_ROLES[$first['role']] ?? 'director',
        ];
    }

    /**
     * @return array{legal_name: string, address: string|null, registered_on: string|null}
     *
     * @throws ValidationException
     */
    private static function validated(CacCorrection $correction): array
    {
        $values = [
            'legal_name' => trim($correction->legalName),
            'address' => $correction->address === null || trim($correction->address) === '' ? null : trim($correction->address),
            'registered_on' => $correction->registeredOn?->toDateString(),
        ];

        $validator = Validator::make($values, [
            'legal_name' => ['required', 'string', 'min:2', 'max:200'],
            'address' => ['nullable', 'string', 'max:300'],
            'registered_on' => ['required', 'date', 'before_or_equal:'.CarbonImmutable::today(WorkingDays::TIMEZONE)->toDateString()],
        ]);
        if ($validator->fails()) {
            $messages = [];
            foreach (array_keys($validator->errors()->messages()) as $field) {
                $messages[$field] = __('partners.cac.errors.'.$field);
            }

            throw ValidationException::withMessages($messages);
        }

        return $values;
    }
}
