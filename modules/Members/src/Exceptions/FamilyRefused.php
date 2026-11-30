<?php

declare(strict_types=1);

namespace Modules\Members\Exceptions;

use RuntimeException;

/**
 * A family member who cannot be added (S3.18). `reason` is one of the constants;
 * the message is the reason too (never personal data, never whose phone it is).
 * Screen text: members.family.refused.{reason}.
 */
final class FamilyRefused extends RuntimeException
{
    public const string FAMILY_OFF = 'family_off';

    public const string LIMIT_REACHED = 'limit_reached';

    public const string OWN_PHONE = 'own_phone';

    public const string PHONE_IS_MEMBER = 'phone_is_member';

    public const string PHONE_TAKEN = 'phone_taken';

    public const string TOO_MANY_ADDS = 'too_many_adds';

    public function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }

    /**
     * The form field the refusal belongs to: the phone, or the form as a whole.
     */
    public function field(): string
    {
        return in_array($this->reason, [self::OWN_PHONE, self::PHONE_IS_MEMBER, self::PHONE_TAKEN], true) ? 'phone' : 'family';
    }
}
