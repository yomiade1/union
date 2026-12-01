<?php

declare(strict_types=1);

namespace Modules\Partners\Actions;

use Illuminate\Support\Facades\Log;
use Modules\Partners\Models\PartnerRequirement;

/**
 * Turns a check task into a certificate upload (S4.16, PTR-03 "no dead end"):
 * when the check service cannot answer, or when the partner chooses to upload
 * instead. Sets `fallback` and the note the checklist shows; the upload (with
 * the requirement's fallback formats and size) then marks the task sent for a
 * person to check. A later lookup that finds the number clears it again.
 * `reason` is an error code or `chosen`; it is logged, never shown.
 */
final readonly class SwitchToUpload
{
    public function handle(PartnerRequirement $row, string $reason): void
    {
        $row->forceFill([
            'fallback' => true,
            'note' => (string) __('partners.checks.fallback_note'),
        ])->save();

        Log::info('partners.checks.fallback', [
            'requirement' => $row->requirement_key,
            'reason' => mb_substr($reason, 0, 40),
        ]);
    }
}
