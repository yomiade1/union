<?php

declare(strict_types=1);

namespace Modules\Partners\Data;

use Carbon\CarbonImmutable;
use Modules\Partners\Enums\AgreementType;

/**
 * What staff write for an agreement version (S4.22): the type, a version
 * label, the summary, full terms and "what changed" per locale, when it
 * starts and whether partners must sign it again. Checked by
 * SaveAgreementDraft.
 */
final readonly class AgreementData
{
    /**
     * @param  array<array-key, mixed>  $summary  locale => text
     * @param  array<array-key, mixed>  $body  locale => text
     * @param  array<array-key, mixed>  $changes  locale => text
     */
    public function __construct(
        public AgreementType $type,
        public string $version,
        public array $summary,
        public array $body,
        public array $changes = [],
        public ?CarbonImmutable $effectiveAt = null,
        public bool $requiresResign = true,
    ) {}
}
