<?php

declare(strict_types=1);

namespace Modules\Core\Media;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * A stored file (ADR-033): disk, path, type, size, purpose, owner and expiry.
 * Files are written only by StorePrivateFile and removed by PurgeExpiredMedia.
 * A Media row makes no URLs: the route that serves a file checks its owner's
 * policy and signs its own short-lived URL.
 *
 * @property int $id
 * @property string $ulid
 * @property string $disk
 * @property string $path
 * @property string $mime
 * @property int $size
 * @property int|null $width
 * @property int|null $height
 * @property array<string, mixed> $variants
 * @property string $purpose
 * @property string|null $owner_type
 * @property int|null $owner_id
 * @property string $visibility
 * @property CarbonImmutable|null $expires_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Model|null $owner
 */
final class Media extends Model
{
    use HasUlids;

    /** storage/app/private: never served by the web server. */
    public const string PRIVATE_DISK = 'local';

    protected $table = 'media';

    /** @var list<string> */
    protected $fillable = [];

    /** @var array<string, mixed> */
    protected $attributes = [
        'variants' => '{}',
        'visibility' => 'private',
    ];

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
     * @return MorphTo<Model, $this>
     */
    public function owner(): MorphTo
    {
        return $this->morphTo();
    }

    public function contents(): string
    {
        $contents = Storage::disk($this->disk)->get($this->path);
        if ($contents === null) {
            throw new RuntimeException("The file for media [{$this->ulid}] is missing.");
        }

        return $contents;
    }

    /**
     * Removes the file. A file that is already gone is fine.
     */
    public function deleteFile(): void
    {
        Storage::disk($this->disk)->delete($this->path);
    }

    /**
     * Sets the expiry, but only when it is sooner than the one set (or none is set).
     */
    public function expireAt(CarbonImmutable $at): void
    {
        if ($this->expires_at !== null && $this->expires_at->lessThanOrEqualTo($at)) {
            return;
        }

        $this->forceFill(['expires_at' => $at])->save();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'size' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
            'owner_id' => 'integer',
            'variants' => 'array',
            'expires_at' => 'immutable_datetime',
        ];
    }
}
