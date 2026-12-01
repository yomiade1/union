<?php

declare(strict_types=1);

namespace Modules\Partners\Data;

use App\Support\Phone\PhoneNumber;
use Modules\Core\Taxonomy\Term;

/**
 * What a business fills in on the partner application form, already validated
 * (S4.05). The password arrives hashed: the plain password never reaches the
 * action, a job or the session.
 */
final readonly class ApplicationData
{
    public function __construct(
        public string $businessName,
        public Term $type,
        public Term $category,
        public string $state,
        public int $locations,
        public string $contactName,
        public PhoneNumber $phone,
        public string $email,
        public string $passwordHash,
        public string $locale,
        public string $ip,
    ) {}
}
