<?php

declare(strict_types=1);

namespace Modules\Members\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Modules\Identity\Models\User;
use Modules\Members\Actions\AnonymiseAccount;
use Modules\Members\Enums\DataRequestStatus;
use Modules\Members\Enums\DataRequestType;
use Modules\Members\Models\DataRequest;

/**
 * Daily (S3.21, ADR-036): every `delete` request still `received`, whatever
 * its age, has its account anonymised (AnonymiseAccount completes the
 * request). The 30 days are a promise; the job runs every day. Logs the count
 * only. Safe to repeat.
 */
final class AnonymiseDeletedAccounts implements ShouldQueue
{
    use Queueable;

    public const int CHUNK = 100;

    public int $timeout = 1800;

    public function __construct()
    {
        $this->onQueue('bulk');
    }

    public function handle(AnonymiseAccount $anonymise): void
    {
        $count = 0;

        DataRequest::query()
            ->where('type', DataRequestType::Delete)
            ->where('status', DataRequestStatus::Received)
            ->chunkById(self::CHUNK, function (Collection $requests) use ($anonymise, &$count): void {
                foreach ($requests as $request) {
                    /** @var DataRequest $request */
                    $user = User::withTrashed()->find($request->user_id);
                    if ($user instanceof User) {
                        $anonymise->handle($user);
                    }
                    // A second request for an account already anonymised is closed too.
                    DataRequest::query()->whereKey($request->id)->where('status', DataRequestStatus::Received)
                        ->update(['status' => DataRequestStatus::Completed, 'completed_at' => now(), 'updated_at' => now()]);
                    $count++;
                }
            });

        Log::info('members.anonymised', ['count' => $count]);
    }
}
