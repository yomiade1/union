<?php

declare(strict_types=1);

namespace Modules\Partners\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Modules\Partners\Enums\AgreementType;

/**
 * One version of an agreement (S4.22, PTR-06, ADR-042): summary, body and
 * "what changed" per locale (English always), the date it starts and whether
 * it must be signed again. Frozen by a database trigger once published.
 * Written only by SaveAgreementDraft and PublishAgreement.
 *
 * @property int $id
 * @property string $ulid
 * @property AgreementType $type
 * @property string $version
 * @property array<string, string> $summary
 * @property array<string, string> $body
 * @property array<string, string> $changes
 * @property CarbonImmutable $effective_at
 * @property bool $requires_resign
 * @property CarbonImmutable|null $published_at
 * @property int|null $published_by
 * @property int|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read int|null $acceptances_count
 */
final class Agreement extends Model
{
    use HasUlids;

    /** @var list<string> */
    protected $fillable = [];

    /** @var array<string, mixed> */
    protected $attributes = [
        'changes' => '{}',
        'requires_resign' => true,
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

    public function isPublished(): bool
    {
        return $this->published_at !== null;
    }

    /**
     * @return HasMany<AgreementAcceptance, $this>
     */
    public function acceptances(): HasMany
    {
        return $this->hasMany(AgreementAcceptance::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => AgreementType::class,
            'summary' => 'array',
            'body' => 'array',
            'changes' => 'array',
            'effective_at' => 'immutable_datetime',
            'requires_resign' => 'boolean',
            'published_at' => 'immutable_datetime',
        ];
    }
}
