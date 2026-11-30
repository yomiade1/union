<?php

declare(strict_types=1);

namespace Modules\Members\Models;

use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Core\Media\Media;
use Modules\Identity\Models\User;
use Modules\Members\Database\Factories\DataRequestFactory;
use Modules\Members\Enums\DataRequestStatus;
use Modules\Members\Enums\DataRequestType;

/**
 * One data request (MEM-08, SECURITY §5, ADR-036): an export, deletion or
 * correction, with the date it must be answered by. Platform data: no
 * organisation, no OrgScope. Read by its owner and by staff with
 * members.data_requests.manage only. Nothing is mass assignable.
 *
 * @property int $id
 * @property string $ulid
 * @property int $user_id
 * @property DataRequestType $type
 * @property DataRequestStatus $status
 * @property string|null $details
 * @property \Carbon\CarbonImmutable $due_at
 * @property \Carbon\CarbonImmutable|null $completed_at
 * @property int|null $handled_by
 * @property string|null $note
 * @property int|null $file_media_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User|null $user
 * @property-read User|null $handler
 * @property-read Media|null $file
 */
#[UseFactory(DataRequestFactory::class)]
final class DataRequest extends Model
{
    /** @use HasFactory<DataRequestFactory> */
    use HasFactory;

    use HasUlids;

    /** @var list<string> */
    protected $fillable = [];

    /** @var array<string, mixed> */
    protected $attributes = [
        'status' => 'received',
    ];

    /** @var list<string> */
    protected $hidden = ['details'];

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }

    /**
     * @return BelongsTo<Media, $this>
     */
    public function file(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'file_media_id');
    }

    /** Open and past its due date. */
    public function isOverdue(): bool
    {
        return $this->status->isOpen() && $this->due_at->isPast();
    }

    /** A finished export whose file is still there. */
    public function readyFile(): ?Media
    {
        if ($this->type !== DataRequestType::Export || $this->status !== DataRequestStatus::Completed) {
            return null;
        }
        $file = $this->file;

        return $file instanceof Media && ($file->expires_at === null || $file->expires_at->isFuture()) ? $file : null;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => DataRequestType::class,
            'status' => DataRequestStatus::class,
            'details' => 'encrypted',
            'due_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
        ];
    }
}
