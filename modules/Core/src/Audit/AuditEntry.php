<?php

declare(strict_types=1);

namespace Modules\Core\Audit;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;
use Modules\Identity\Models\User;

/**
 * One audit log row. Read-only: rows are written by Audit::record() and the
 * database refuses changes.
 *
 * @property int $id
 * @property string $ulid
 * @property int|null $actor_id
 * @property string $actor_label
 * @property string $action
 * @property string|null $subject_type
 * @property string|null $subject_id
 * @property array<string, mixed> $before
 * @property array<string, mixed> $after
 * @property array<string, mixed> $meta
 * @property int|null $organisation_id
 * @property string|null $ip
 * @property string|null $ua
 * @property CarbonImmutable $created_at
 * @property string $prev_hash
 * @property string $hash
 * @property-read User|null $actor
 */
final class AuditEntry extends Model
{
    public const null UPDATED_AT = null;

    public $timestamps = false;

    protected $table = 'audit_logs';

    protected $guarded = ['*'];

    protected static function booted(): void
    {
        $refuse = static fn (): never => throw new LogicException('Audit entries are written by Audit::record() and never changed.');

        self::creating($refuse);
        self::updating($refuse);
        self::deleting($refuse);
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id')->withTrashed();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'actor_id' => 'integer',
            'organisation_id' => 'integer',
            'before' => 'array',
            'after' => 'array',
            'meta' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }
}
