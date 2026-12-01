<?php

declare(strict_types=1);

namespace Modules\Partners\Exceptions;

use Modules\Partners\Support\DocumentFile;
use RuntimeException;

/**
 * A document upload was refused (S4.12). The reason is one of the constants;
 * message() gives the line to show, with the size limit and the allowed types.
 */
final class DocumentRefused extends RuntimeException
{
    public const string NOT_ALLOWED = 'not_allowed';

    public const string TOO_LARGE = 'too_large';

    public const string TOO_SMALL = 'too_small';

    public const string UNREADABLE = 'unreadable';

    /**
     * @param  list<string>  $formats  the formats the task takes (RequirementRules::FORMATS)
     */
    public function __construct(
        public readonly string $reason,
        public readonly int $maxMb = 0,
        public readonly array $formats = [],
    ) {
        parent::__construct($reason);
    }

    public function message(): string
    {
        return (string) __('partners.documents.errors.'.$this->reason, [
            'mb' => $this->maxMb,
            'types' => DocumentFile::typeNames($this->formats),
        ]);
    }
}
