<?php

declare(strict_types=1);

namespace Modules\Members\Enums;

/**
 * Where a member list is (ADR-031): uploaded → (mapped) processing → ready or
 * failed → active (S3.05) → replaced; ready and failed lists can be discarded.
 */
enum MemberListStatus: string
{
    case Uploaded = 'uploaded';
    case Processing = 'processing';
    case Ready = 'ready';
    case Failed = 'failed';
    case Active = 'active';
    case Replaced = 'replaced';
    case Discarded = 'discarded';

    public function label(): string
    {
        return __('members.lists.status.'.$this->value);
    }

    public function colour(): string
    {
        return match ($this) {
            self::Ready, self::Active => 'success',
            self::Failed => 'danger',
            self::Processing, self::Uploaded => 'warning',
            self::Replaced, self::Discarded => 'gray',
        };
    }
}
