<?php

declare(strict_types=1);

namespace Modules\Members\Models;

use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Members\Database\Factories\MemberListRowFactory;
use Modules\Orgs\Concerns\BelongsToOrganisation;

/**
 * One row of a processed member list (ADR-031): the staff number only as a keyed
 * hash per union, normalised names, a normalised branch name, a retired flag and
 * the mapped cells encrypted (`raw`). ProcessMemberList inserts rows in bulk, so
 * it encrypts `raw` itself with Crypt::encryptString(json_encode(...)), the same
 * format as the `encrypted:array` cast.
 *
 * @property int $id
 * @property int $member_list_id
 * @property int $organisation_id
 * @property int $row_number
 * @property string $staff_no_hash
 * @property string $surname_norm
 * @property string|null $first_name_norm
 * @property string|null $branch_ref
 * @property bool $retired
 * @property array<string, string> $raw
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read MemberList|null $memberList
 */
#[UseFactory(MemberListRowFactory::class)]
final class MemberListRow extends Model
{
    use BelongsToOrganisation;

    /** @use HasFactory<MemberListRowFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [];

    /**
     * @return BelongsTo<MemberList, $this>
     */
    public function memberList(): BelongsTo
    {
        return $this->belongsTo(MemberList::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'row_number' => 'integer',
            'retired' => 'boolean',
            'raw' => 'encrypted:array',
        ];
    }
}
