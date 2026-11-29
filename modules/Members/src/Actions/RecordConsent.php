<?php

declare(strict_types=1);

namespace Modules\Members\Actions;

use Modules\Identity\Models\User;
use Modules\Members\Enums\ConsentPurpose;
use Modules\Members\Enums\ConsentSource;
use Modules\Members\Models\Consent;
use Modules\Members\Support\ConsentWording;

/**
 * Records a consent given or withdrawn, with the current wording version
 * (SECURITY §5). Writes a row only when it changes the current value, or when
 * there is none and the consent is given: not ticking a box records nothing.
 */
final class RecordConsent
{
    public function handle(User $user, ConsentPurpose $purpose, bool $granted, ConsentSource $source, ?string $ip): ?Consent
    {
        $latest = Consent::query()
            ->where('user_id', $user->id)
            ->where('purpose', $purpose->value)
            ->orderByDesc('id')
            ->first();

        if ($latest === null ? ! $granted : $latest->granted === $granted) {
            return null;
        }

        $consent = new Consent;
        $consent->forceFill([
            'user_id' => $user->id,
            'purpose' => $purpose,
            'version' => ConsentWording::version($purpose),
            'granted' => $granted,
            'source' => $source,
            'ip' => $ip,
        ])->save();

        return $consent;
    }
}
