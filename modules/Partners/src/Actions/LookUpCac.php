<?php

declare(strict_types=1);

namespace Modules\Partners\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Validation\ValidationException;
use LogicException;
use Modules\Core\Audit\Audit;
use Modules\Identity\Models\User;
use Modules\Partners\Audit\PartnersAuditAction;
use Modules\Partners\Checks\CheckInput;
use Modules\Partners\Checks\CheckTasks;
use Modules\Partners\Enums\CacType;
use Modules\Partners\Enums\CheckType;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerCheck;
use Modules\Partners\Support\CacNumber;
use Modules\Partners\Support\PartnerAccess;

/**
 * Looks up a CAC registration for a partner's CAC task (S4.16, PTR-03):
 * someone with partners.business.manage, while the partner is editable. The
 * number is normalised (CacNumber) and saved on the partner with its type,
 * then checked (RunCheck) and the check linked to every CAC task. Found: the
 * partner confirms or corrects with ConfirmCacLookup. Not found: the task
 * says so and offers the upload. Unavailable: the task switches to an upload.
 */
final readonly class LookUpCac
{
    public function __construct(
        private ConnectionInterface $db,
        private Audit $audit,
        private RunCheck $run,
        private CheckTasks $tasks,
    ) {}

    /**
     * @throws AuthorizationException
     * @throws LogicException when the partner cannot change its details now
     * @throws ValidationException `number`
     */
    public function handle(User $actor, Partner $partner, CacType $type, string $number): PartnerCheck
    {
        if (! PartnerAccess::allows($actor, SaveBusinessField::PERMISSION, $partner)) {
            throw new AuthorizationException(__('core.errors.not_allowed'));
        }
        CheckTasks::ensureEditable($partner);
        if (! CacNumber::valid($number, $type)) {
            throw ValidationException::withMessages(['number' => __('partners.cac.errors.number')]);
        }
        $cacNo = CacNumber::normalise($number, $type);

        if ($partner->cac_no !== $cacNo || $partner->cac_type !== $type) {
            $this->db->transaction(function () use ($actor, $partner, $cacNo, $type): void {
                $partner->forceFill(['cac_no' => $cacNo, 'cac_type' => $type])->save();
                $this->audit->by($actor)->record(PartnersAuditAction::PARTNER_UPDATED, $partner, after: [
                    'fields' => ['cac_no', 'cac_type'],
                ], meta: [
                    'partner' => $partner->ulid,
                ]);
            });
        }

        $check = $this->run->handle($actor, $partner, CheckType::Cac, new CheckInput(
            $cacNo,
            cacType: $type,
            name: $partner->legal_name ?? $partner->trading_name,
        ));

        foreach ($this->tasks->of($partner, CheckType::Cac) as $task) {
            $this->tasks->record($task['row'], $check, $cacNo);
        }

        return $check;
    }
}
