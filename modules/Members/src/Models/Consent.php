<?php

declare(strict_types=1);

namespace Modules\Members\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Identity\Models\User;
use Modules\Members\Enums\ConsentPurpose;
use Modules\Members\Enums\ConsentSource;

/**
 * One consent given or withdrawn, with the wording version shown (SECURITY §5).
 * Append only (a database trigger refuses updates): write only with RecordConsent.
 *
 * @property int $id
 * @property int $user_id
 * @property ConsentPurpose $purpose
 * @property string $version
 * @property bool $granted
 * @property ConsentSource $source
 * @property string|null $ip
 * @property CarbonImmutable|null $created_at
 * @property-read User|null $user
 */
final class Consent extends Model
{
    public const null UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = [];

    /**
     * Whether the person's latest row for the purpose grants it (false when there is none).
     */
    public static function current(User $user, ConsentPurpose $purpose): bool
    {
        return (bool) self::query()
            ->where('user_id', $user->id)
            ->where('purpose', $purpose->value)
            ->orderByDesc('id')
            ->value('granted');
    }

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
            'purpose' => ConsentPurpose::class,
            'source' => ConsentSource::class,
            'granted' => 'boolean',
            'created_at' => 'immutable_datetime',
        ];
    }
}
