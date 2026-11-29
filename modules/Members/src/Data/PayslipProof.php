<?php

declare(strict_types=1);

namespace Modules\Members\Data;

use Illuminate\Http\UploadedFile;
use Modules\Orgs\Models\Organisation;

/**
 * What a person sends to prove membership with a payslip photo: the union and
 * branch they chose, their names, the photo, whether they agreed to the union
 * seeing it, and the request address (kept with the consent).
 */
final readonly class PayslipProof
{
    public function __construct(
        public Organisation $union,
        public ?Organisation $branch,
        public string $firstName,
        public string $surname,
        public UploadedFile $file,
        public bool $consented,
        public ?string $ip,
    ) {}
}
