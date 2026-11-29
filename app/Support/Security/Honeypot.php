<?php

declare(strict_types=1);

namespace App\Support\Security;

use DateTimeInterface;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Spam check for public forms without a third-party captcha: a hidden `website`
 * input people never see (so never fill), and the encrypted time the form was
 * shown (`started`), which must be at least core.forms.min_fill_seconds ago.
 * A form that fails acts as if it worked and stores nothing, so a bot learns nothing.
 */
final readonly class Honeypot
{
    public const string TRAP = 'website';

    public const string STARTED = 'started';

    public function __construct(private Encrypter $encrypter) {}

    /**
     * The hidden field values for a form shown at $shownAt (now by default).
     *
     * @return array{website: string, started: string}
     */
    public function fields(?DateTimeInterface $shownAt = null): array
    {
        $time = ($shownAt === null ? Carbon::now() : Carbon::instance($shownAt))->getTimestamp();

        return [
            self::TRAP => '',
            self::STARTED => $this->encrypter->encryptString((string) $time),
        ];
    }

    public function passes(Request $request): bool
    {
        if ($request->string(self::TRAP)->trim()->toString() !== '') {
            return false;
        }

        try {
            $started = $this->encrypter->decryptString($request->string(self::STARTED)->toString());
        } catch (DecryptException) {
            return false;
        }

        if (! ctype_digit($started)) {
            return false;
        }

        $minimum = setting('core.forms.min_fill_seconds');

        return Carbon::now()->getTimestamp() - (int) $started >= (is_int($minimum) ? $minimum : 3);
    }
}
