<?php

declare(strict_types=1);

namespace Modules\Members\Models;

use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Modules\Core\Media\Media;
use Modules\Core\Tabular\TableFormat;
use Modules\Identity\Models\User;
use Modules\Members\Database\Factories\MemberListFactory;
use Modules\Members\Enums\ListProblem;
use Modules\Members\Enums\MemberListStatus;
use Modules\Members\Lists\ListMapping;
use Modules\Orgs\Concerns\BelongsToOrganisation;
use Modules\Orgs\Models\Organisation;
use Modules\Orgs\Scopes\OrgScope;

/**
 * A member list uploaded by a union, council or branch (UNI-03, ADR-031). The
 * file is private media owned by the list; `errors` holds at most 50 problems as
 * {row, problem} (a ListProblem value, never a cell value). Actions write with
 * forceFill: nothing is mass assignable.
 *
 * @property int $id
 * @property string $ulid
 * @property int $organisation_id
 * @property int|null $uploaded_by
 * @property int|null $media_id
 * @property string $file_name
 * @property TableFormat $format
 * @property bool $has_header
 * @property array<string, mixed>|null $mapping
 * @property int $row_count
 * @property int $valid_count
 * @property int $error_count
 * @property list<array{row: int, problem: string}> $errors
 * @property int|null $matched
 * @property int|null $unmatched
 * @property MemberListStatus $status
 * @property \Carbon\CarbonImmutable|null $effective_at
 * @property \Carbon\CarbonImmutable|null $processed_at
 * @property \Carbon\CarbonImmutable|null $reminded_at
 * @property ListProblem|null $failure
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Organisation|null $organisation
 * @property-read User|null $uploader
 * @property-read Media|null $media
 */
#[UseFactory(MemberListFactory::class)]
final class MemberList extends Model
{
    use BelongsToOrganisation;

    /** @use HasFactory<MemberListFactory> */
    use HasFactory;

    use HasUlids;

    /** Problems kept on the list for the report. */
    public const int MAX_ERRORS = 50;

    /** @var list<string> */
    protected $fillable = [];

    /** @var array<string, mixed> */
    protected $attributes = [
        'status' => 'uploaded',
        'has_header' => true,
        'errors' => '[]',
        'row_count' => 0,
        'valid_count' => 0,
        'error_count' => 0,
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
     * @return BelongsTo<Organisation, $this>
     */
    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class)->withoutGlobalScope(OrgScope::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /**
     * @return BelongsTo<Media, $this>
     */
    public function media(): BelongsTo
    {
        return $this->belongsTo(Media::class);
    }

    /**
     * @return HasMany<MemberListRow, $this>
     */
    public function rows(): HasMany
    {
        return $this->hasMany(MemberListRow::class);
    }

    public function listMapping(): ?ListMapping
    {
        return $this->mapping === null ? null : ListMapping::fromArray($this->mapping);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'format' => TableFormat::class,
            'status' => MemberListStatus::class,
            'failure' => ListProblem::class,
            'has_header' => 'boolean',
            'mapping' => 'array',
            'errors' => 'array',
            'effective_at' => 'immutable_datetime',
            'processed_at' => 'immutable_datetime',
            'reminded_at' => 'immutable_datetime',
        ];
    }
}
