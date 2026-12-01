<?php

declare(strict_types=1);

namespace Modules\Members\Actions;

use Illuminate\Database\ConnectionInterface;
use Modules\Core\Audit\Audit;
use Modules\Identity\Models\User;
use Modules\Members\Audit\MembersAuditAction;
use Modules\Members\Enums\DataRequestStatus;
use Modules\Members\Enums\DataRequestType;
use Modules\Members\Exceptions\DataRequestRefused;
use Modules\Members\Jobs\BuildDataExportJob;
use Modules\Members\Models\DataRequest;

/**
 * "Download my data" (S3.20, ADR-036): records an export request due in
 * members.privacy.request_days and queues the file (bulk). One a day. The
 * controller asks for a fresh code check (MemberReauth) before calling this.
 */
final readonly class RequestDataExport
{
    public const int HOURS_BETWEEN = 24;

    public function __construct(private ConnectionInterface $db, private Audit $audit) {}

    public function handle(User $user): DataRequest
    {
        $request = $this->db->transaction(function () use ($user): DataRequest {
            // One at a time per person: lock their user row while counting.
            User::query()->whereKey($user->id)->lockForUpdate()->first();
            $recent = DataRequest::query()->where('user_id', $user->id)->where('type', DataRequestType::Export)
                ->where('created_at', '>', now()->subHours(self::HOURS_BETWEEN))->exists();
            if ($recent) {
                throw new DataRequestRefused(DataRequestRefused::EXPORT_RECENT);
            }

            $request = new DataRequest;
            $request->forceFill([
                'user_id' => $user->id,
                'type' => DataRequestType::Export,
                'status' => DataRequestStatus::Received,
                'due_at' => now()->addDays(self::requestDays()),
            ])->save();

            $this->audit->by($user)->record(MembersAuditAction::DATA_REQUEST_CREATED, $request, meta: ['type' => DataRequestType::Export->value]);

            return $request;
        });

        BuildDataExportJob::dispatch($request->id)->afterCommit();

        return $request;
    }

    public static function requestDays(): int
    {
        $days = setting('members.privacy.request_days');

        return is_int($days) && $days > 0 ? $days : 30;
    }
}
