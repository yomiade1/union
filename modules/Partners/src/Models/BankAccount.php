<?php

declare(strict_types=1);

namespace Modules\Partners\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;
use Modules\Partners\Enums\BankAccountStatus;

/**
 * A bank account money is paid into (S4.17, ADR-043), owned by a partner
 * (owner morph). The number is encrypted, with a keyed hash
 * (Hasher purpose `bank_account_no`) and the last 4 digits beside it: only the
 * last 4 are ever shown, logged, audited or mailed. Not scoped by PartnerScope
 * (the owner is a morph): read it through Partner::bankAccount() (current)
 * or latestFor() inside the tenant. Written only by SaveBankAccount and
 * UploadBankLetter; nothing is mass assignable.
 *
 * @property int $id
 * @property string $ulid
 * @property string $owner_type
 * @property int $owner_id
 * @property string|null $bank_code
 * @property string $bank_name
 * @property string $account_no
 * @property string $account_no_hash
 * @property string $account_no_last4
 * @property string|null $account_name
 * @property int|null $name_score
 * @property BankAccountStatus $status
 * @property CarbonImmutable|null $verified_at
 * @property int|null $check_id
 * @property int|null $media_id
 * @property string|null $provider_recipient_ref
 * @property int|null $created_by_user_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class BankAccount extends Model
{
    use HasUlids;

    /** @var list<string> */
    protected $fillable = [];

    /** @var list<string> */
    protected $hidden = ['account_no', 'account_no_hash'];

    /** @var array<string, mixed> */
    protected $attributes = [
        'status' => 'pending',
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

    /**
     * The owner's newest account that was not replaced (current, or failed), if any.
     */
    public static function latestFor(Model $owner): ?self
    {
        return self::query()
            ->where('owner_type', $owner->getMorphClass())
            ->where('owner_id', $owner->getKey())
            ->where('status', '!=', BankAccountStatus::Replaced->value)
            ->latest('id')
            ->first();
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeCurrent(Builder $query): Builder
    {
        return $query->whereIn('status', BankAccountStatus::CURRENT);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'account_no' => 'encrypted',
            'status' => BankAccountStatus::class,
            'name_score' => 'integer',
            'verified_at' => 'immutable_datetime',
        ];
    }
}
