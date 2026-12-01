<?php

declare(strict_types=1);

namespace Modules\Identity\Codes;

use App\Support\Phone\PhoneNumber;
use App\Support\Security\Hasher;
use Illuminate\Support\Carbon;
use Modules\Identity\Models\SignInCode;

/**
 * Uses up the latest code sent to a phone (shared by CheckSignInCode and
 * CheckPhoneCode). Run it inside a transaction: it locks the row. A wrong
 * code adds an attempt and is returned as the failure, not thrown, so the
 * caller's transaction commits the attempt before the caller throws. Codes
 * are compared in constant time and never logged.
 */
final readonly class ConsumeCode
{
    /**
     * Null when the code was right (the row is now used), else why not.
     */
    public function handle(PhoneNumber $phone, string $code, int $maxAttempts): ?CodeCheckFailed
    {
        $row = SignInCode::query()->where('phone_hash', $phone->hash())->latest('id')->lockForUpdate()->first();

        if (! $row instanceof SignInCode || $row->used_at !== null) {
            return new CodeCheckFailed(CodeFailure::NoCode);
        }
        if ($row->expires_at->isPast()) {
            return new CodeCheckFailed(CodeFailure::Expired);
        }
        if ($row->attempts >= $maxAttempts) {
            return new CodeCheckFailed(CodeFailure::TooManyAttempts, 0);
        }

        if (! hash_equals($row->code_hash, Hasher::hash($code, SignInCode::HASH_PURPOSE.$row->ulid))) {
            $row->attempts++;
            $row->save();
            $left = max(0, $maxAttempts - $row->attempts);

            return new CodeCheckFailed($left > 0 ? CodeFailure::Wrong : CodeFailure::TooManyAttempts, $left);
        }

        $row->used_at = Carbon::now();
        $row->save();

        return null;
    }
}
