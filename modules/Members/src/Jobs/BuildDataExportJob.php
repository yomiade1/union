<?php

declare(strict_types=1);

namespace Modules\Members\Jobs;

use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Modules\Members\Actions\BuildDataExport;
use Modules\Members\Models\DataRequest;

/**
 * Builds a member's data file (S3.20) on the bulk queue. Holds the request id only.
 */
final class BuildDataExportJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public readonly int $requestId)
    {
        $this->onQueue('bulk');
    }

    public function uniqueId(): string
    {
        return (string) $this->requestId;
    }

    public function handle(BuildDataExport $build): void
    {
        $request = DataRequest::query()->find($this->requestId);
        if ($request instanceof DataRequest) {
            $build->handle($request);
        }
    }
}
