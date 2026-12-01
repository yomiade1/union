<?php

declare(strict_types=1);

namespace Modules\Members\Data;

use App\Support\Phone\PhoneNumber;
use Modules\Members\Enums\DependantRelation;

/**
 * Who a member wants to add as a family member (S3.18): a name (1 to 80
 * characters), a Nigerian mobile number and how they are related.
 */
final readonly class FamilyInvite
{
    public const int NAME_MAX = 80;

    public function __construct(
        public string $name,
        public PhoneNumber $phone,
        public DependantRelation $relation,
    ) {}
}
