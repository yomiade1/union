<?php

declare(strict_types=1);

namespace Modules\Partners\Data;

/**
 * One item a reviewer asks a partner to change (S5.06): a task (`task`, its
 * requirement key) or a business field (`field`, a PartnerField value), with
 * the note the partner sees. Checked by RequestChanges.
 */
final readonly class ChangeItem
{
    public const string TASK = 'task';

    public const string FIELD = 'field';

    public function __construct(
        public string $target,
        public string $key,
        public string $note,
    ) {}

    public static function task(string $key, string $note): self
    {
        return new self(self::TASK, $key, $note);
    }

    public static function field(string $key, string $note): self
    {
        return new self(self::FIELD, $key, $note);
    }
}
