<?php

declare(strict_types=1);

namespace Modules\Identity\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Identity\Codes\CodeChannel;

/**
 * One sign-in code (docs/DATA-MODEL.md). code_hash is
 * Hasher::hash($code, 'sign_in_code:'.$ulid); the code itself is never stored.
 * Only RequestSignInCode and CheckSignInCode write rows.
 *
 * @property int $id
 * @property string $ulid
 * @property string $phone_hash
 * @property int|null $user_id
 * @property string $code_hash
 * @property CodeChannel $channel
 * @property int $attempts
 * @property string|null $ip
 * @property Carbon $expires_at
 * @property Carbon|null $used_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class SignInCode extends Model
{
    /** The Hasher purpose prefix; the row's ulid follows it. */
    public const string HASH_PURPOSE = 'sign_in_code:';

    protected $table = 'sign_in_codes';

    protected $hidden = ['code_hash'];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'channel' => CodeChannel::class,
            'attempts' => 'integer',
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
        ];
    }
}
