<?php

declare(strict_types=1);

namespace App\Support\Phone;

use App\Support\Security\Hasher;
use App\Support\Security\Mask;
use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumberType;
use libphonenumber\PhoneNumberUtil;
use Propaganistas\LaravelPhone\PhoneNumber as LibPhone;

/**
 * A valid phone number. The only code that parses, formats, masks or hashes
 * phone numbers (M2 S2.02). Stored as phone_e164, looked up by phone_hash.
 */
final readonly class PhoneNumber
{
    public const string HASH_PURPOSE = 'phone';

    public const string DEFAULT_REGION = 'NG';

    private string $e164;

    private string $region;

    private function __construct(private LibPhone $number)
    {
        $this->e164 = $number->formatE164();
        $this->region = (string) $number->getCountry();
    }

    /**
     * Accepts spaces, dashes and brackets, with or without the country code:
     * 0803 412 7756, 8034127756, 2348034127756 and +234 (0) 803 412 7756 are one number.
     *
     * @throws InvalidPhoneNumber
     */
    public static function parse(string $input, string $defaultRegion = self::DEFAULT_REGION): self
    {
        $input = trim($input);
        if ($input === '' || preg_match('/[0-9]/', $input) !== 1) {
            throw InvalidPhoneNumber::make();
        }

        $number = new LibPhone($input, $defaultRegion);

        try {
            $valid = $number->isValid() && $number->getCountry() !== null;
        } catch (NumberParseException) {
            $valid = false;
        }

        if (! $valid) {
            throw InvalidPhoneNumber::make();
        }

        return new self($number);
    }

    public static function tryParse(string $input, string $defaultRegion = self::DEFAULT_REGION): ?self
    {
        try {
            return self::parse($input, $defaultRegion);
        } catch (InvalidPhoneNumber) {
            return null;
        }
    }

    /**
     * @throws InvalidPhoneNumber when the value is not a valid number in E.164 form
     */
    public static function fromE164(string $e164): self
    {
        if (preg_match('/^\+[1-9][0-9]{7,14}$/', $e164) !== 1) {
            throw InvalidPhoneNumber::make();
        }

        $phone = self::parse($e164);
        if ($phone->e164() !== $e164) {
            throw InvalidPhoneNumber::make();
        }

        return $phone;
    }

    public function e164(): string
    {
        return $this->e164;
    }

    /**
     * 0803 412 7756 (ui-copy.md §5).
     */
    public function national(): string
    {
        return $this->number->formatNational();
    }

    /**
     * +234 803 412 7756.
     */
    public function international(): string
    {
        return $this->number->formatInternational();
    }

    /**
     * National form at home, international form for numbers from other countries.
     */
    public function display(): string
    {
        return $this->region() === self::DEFAULT_REGION ? $this->national() : $this->international();
    }

    /**
     * The calling code people type before a number from $region, such as +234.
     */
    public static function callingCode(string $region = self::DEFAULT_REGION): string
    {
        return '+'.PhoneNumberUtil::getInstance()->getCountryCodeForRegion($region);
    }

    public function region(): string
    {
        return $this->region;
    }

    public function isMobile(): bool
    {
        return $this->number->isOfType([PhoneNumberType::MOBILE, PhoneNumberType::FIXED_LINE_OR_MOBILE]);
    }

    public function hash(): string
    {
        return Hasher::hash($this->e164(), self::HASH_PURPOSE);
    }

    /**
     * 0803****756.
     */
    public function masked(): string
    {
        return Mask::phone((string) preg_replace('/\s+/', '', $this->national()));
    }

    public function equals(self $other): bool
    {
        return $this->e164() === $other->e164();
    }
}
