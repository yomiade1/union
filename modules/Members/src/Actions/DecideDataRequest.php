<?php

declare(strict_types=1);

namespace Modules\Members\Actions;

use App\Support\Permissions\PlatformPermission;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use InvalidArgumentException;
use LogicException;
use Modules\Core\Audit\Audit;
use Modules\Identity\Models\User;
use Modules\Members\Audit\MembersAuditAction;
use Modules\Members\Enums\DataRequestStatus;
use Modules\Members\Enums\DataRequestType;
use Modules\Members\Models\DataRequest;
use Modules\Members\Notifications\DataRequestAnswered;

/**
 * Staff answer a correction request (S3.20): mark it in progress, complete it or
 * refuse it. Completing and refusing need a note (the reply), are audited and
 * text the member. Exports and deletions run by themselves and are not decided
 * here. Needs members.data_requests.manage (platform permission).
 */
final readonly class DecideDataRequest
{
    public const string PERMISSION = 'members.data_requests.manage';

    public function __construct(private ConnectionInterface $db, private Audit $audit) {}

    public function handle(User $actor, DataRequest $request, DataRequestStatus $status, ?string $note = null): DataRequest
    {
        if (! PlatformPermission::check($actor, self::PERMISSION)) {
            throw new AuthorizationException;
        }
        if ($request->type !== DataRequestType::Correct) {
            throw new LogicException('Only correction requests are decided by staff.');
        }
        if ($status === DataRequestStatus::Received) {
            throw new InvalidArgumentException('A request cannot be set back to received.');
        }
        $note = $note === null ? null : trim($note);
        $answers = in_array($status, [DataRequestStatus::Completed, DataRequestStatus::Refused], true);
        if ($answers && ($note === null || $note === '' || mb_strlen($note) > 1000)) {
            throw new InvalidArgumentException('A reply note of 1 to 1,000 characters is needed.');
        }

        $this->db->transaction(function () use ($actor, $request, $status, $note, $answers): void {
            $locked = DataRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
            if (! $locked->status->isOpen() || ($status === DataRequestStatus::InProgress && $locked->status === DataRequestStatus::InProgress)) {
                throw new LogicException('The request is not open for that change.');
            }

            $request->forceFill([
                'status' => $status,
                'handled_by' => $actor->id,
                'note' => $answers ? $note : $locked->note,
                'completed_at' => $answers ? now() : null,
            ])->save();

            $action = match ($status) {
                DataRequestStatus::Completed => MembersAuditAction::DATA_REQUEST_COMPLETED,
                DataRequestStatus::Refused => MembersAuditAction::DATA_REQUEST_REFUSED,
                default => MembersAuditAction::DATA_REQUEST_STARTED,
            };
            $this->audit->by($actor)->record($action, $request, meta: ['type' => $request->type->value]);
        });

        if ($answers) {
            $user = $request->user()->first();
            $user?->notify(new DataRequestAnswered($request->id));
        }

        return $request;
    }
}
