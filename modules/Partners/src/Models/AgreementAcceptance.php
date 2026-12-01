<?php

declare(strict_types=1);

namespace Modules\Partners\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A signature of an agreement version (S4.22, ADR-042): the acceptor (a
 * partner), the person, the typed name, the locale, the sha256 of the summary
 * shown, the address and browser (`ua`) and the PDF copy (S4.23). Append only
 * by trigger: only pdf_media_id can be set, once.
 *
 * @property int $id
 * @property string $ulid
 * @property int $agreement_id
 * @property string $acceptor_type
 * @property int $acceptor_id
 * @property int $user_id
 * @property string $signed_name
 * @property string $locale
 * @property string $summary_hash
 * @property string|null $ip
 * @property string|null $ua
 * @property int|null $pdf_media_id
 * @property CarbonImmutable|null $created_at
 * @property-read Agreement|null $agreement
 */
final class AgreementAcceptance extends Model
{
    use HasUlids;

    public const null UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = [];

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
     * @return BelongsTo<Agreement, $this>
     */
    public function agreement(): BelongsTo
    {
        return $this->belongsTo(Agreement::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'acceptor_id' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }
}
