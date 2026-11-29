<?php

declare(strict_types=1);

namespace Modules\Identity\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Identity\Enums\DeviceKind;

/**
 * A browser a member has signed in on (docs/DATA-MODEL.md, ADR-026). device_hash
 * and token_hash are keyed hashes of the `device` and `device_token` cookies;
 * the cookie values are never stored. `last_ip` is never shown to people.
 *
 * @property int $id
 * @property string $ulid
 * @property int $user_id
 * @property string $device_hash
 * @property string|null $token_hash
 * @property DeviceKind $kind
 * @property string|null $label
 * @property string|null $last_ip
 * @property string|null $last_place
 * @property Carbon|null $trusted_until
 * @property Carbon $last_seen_at
 * @property Carbon|null $signed_out_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class Device extends Model
{
    use HasUlids;

    protected $table = 'devices';

    protected $hidden = ['device_hash', 'token_hash', 'last_ip'];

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

    /** The model name ("TECNO KI5k"), or the kind ("Android phone"). */
    public function displayName(): string
    {
        return $this->label ?? $this->kind->label();
    }

    public function isSignedOut(): bool
    {
        return $this->signed_out_at !== null;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => DeviceKind::class,
            'trusted_until' => 'datetime',
            'last_seen_at' => 'datetime',
            'signed_out_at' => 'datetime',
        ];
    }
}
