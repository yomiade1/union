<?php

declare(strict_types=1);

namespace Modules\Core\Errors;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * One error group: every occurrence of the same class at the same file and line.
 * Written by ErrorRecorder; staff only mark groups resolved.
 *
 * @property int $id
 * @property string $fingerprint
 * @property string $class
 * @property string $message
 * @property string $file
 * @property int $line
 * @property int $count
 * @property CarbonImmutable $first_seen_at
 * @property CarbonImmutable $last_seen_at
 * @property CarbonImmutable|null $resolved_at
 * @property CarbonImmutable|null $reopened_at
 * @property array<string, mixed>|null $sample
 */
final class SystemError extends Model
{
    public $timestamps = false;

    protected $table = 'system_errors';

    protected $guarded = ['*'];

    public function isResolved(): bool
    {
        return $this->resolved_at !== null;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'line' => 'integer',
            'count' => 'integer',
            'first_seen_at' => 'immutable_datetime',
            'last_seen_at' => 'immutable_datetime',
            'resolved_at' => 'immutable_datetime',
            'reopened_at' => 'immutable_datetime',
            'sample' => 'array',
        ];
    }
}
