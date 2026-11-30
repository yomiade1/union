<?php

declare(strict_types=1);

namespace Modules\Members\Actions;

use Illuminate\Database\ConnectionInterface;
use InvalidArgumentException;
use Modules\Core\Audit\Audit;
use Modules\Identity\Models\User;
use Modules\Members\Audit\MembersAuditAction;
use Modules\Members\Enums\DataRequestStatus;
use Modules\Members\Enums\DataRequestType;
use Modules\Members\Exceptions\DataRequestRefused;
use Modules\Members\Models\DataRequest;

/**
 * "Ask us to correct something" (S3.20): the member's words, stored encrypted,
 * due in members.privacy.request_days. At most 3 open at once. Staff answer it
 * from Admin → Data requests. The audit entry never holds the words.
 */
final readonly class RequestCorrection
{
    public const int MAX_OPEN = 3;

    public const int MAX_LENGTH = 1000;

    public function __construct(private ConnectionInterface $db, private Audit $audit) {}

    public function handle(User $user, string $details): DataRequest
    {
        $details = trim($details);
        if ($details === '' || mb_strlen($details) > self::MAX_LENGTH) {
            throw new InvalidArgumentException('The details must be 1 to 1,000 characters.');
        }

        return $this->db->transaction(function () use ($user, $details): DataRequest {
            User::query()->whereKey($user->id)->lockForUpdate()->first();
            $open = DataRequest::query()->where('user_id', $user->id)->where('type', DataRequestType::Correct)
                ->whereIn('status', DataRequestStatus::open())->count();
            if ($open >= self::MAX_OPEN) {
                throw new DataRequestRefused(DataRequestRefused::TOO_MANY_OPEN);
            }

            $request = new DataRequest;
            $request->forceFill([
                'user_id' => $user->id,
                'type' => DataRequestType::Correct,
                'status' => DataRequestStatus::Received,
                'details' => $details,
                'due_at' => now()->addDays(RequestDataExport::requestDays()),
            ])->save();

            $this->audit->by($user)->record(MembersAuditAction::DATA_REQUEST_CREATED, $request, meta: ['type' => DataRequestType::Correct->value]);

            return $request;
        });
    }
}
