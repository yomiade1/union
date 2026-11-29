<?php

declare(strict_types=1);

namespace Modules\Members\Jobs;

use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Modules\Members\Actions\CountListMatches;
use Modules\Members\Enums\MemberListStatus;
use Modules\Members\Models\MemberList;

/**
 * Runs after a list comes into use (ADR-031). S3.07 adds the re-match of people
 * waiting for the list and S3.16 the re-check of confirmed members, each before
 * the count; for now it counts how many people on the list have joined.
 */
final class RematchAfterListChange implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $timeout = 900;

    public function __construct(public readonly int $listId)
    {
        $this->onQueue('bulk');
    }

    public function uniqueId(): string
    {
        return (string) $this->listId;
    }

    public function handle(CountListMatches $count): void
    {
        $list = MemberList::query()->find($this->listId);
        if ($list === null || $list->status !== MemberListStatus::Active) {
            return;
        }

        $count->handle($list);
    }
}
