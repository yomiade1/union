<?php

declare(strict_types=1);

namespace Modules\Orgs\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Identity\Models\User;
use Modules\Orgs\Concerns\BelongsToOrganisation;
use Modules\Orgs\Scopes\OrgScope;

/**
 * A person of an organisation (a union or branch admin). Their roles there are
 * spatie roles with that organisation as the team (ADR-028). Made only by
 * AddOrgMember, removed only by RemoveOrgMember.
 *
 * @property int $id
 * @property int $organisation_id
 * @property int $user_id
 * @property string|null $title
 * @property bool $is_primary
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Organisation $organisation
 * @property-read User $user
 */
#[Fillable(['organisation_id', 'user_id', 'title', 'is_primary'])]
final class OrgUser extends Model
{
    use BelongsToOrganisation;

    protected $table = 'org_user';

    /** @var array<string, mixed> */
    protected $attributes = [
        'is_primary' => false,
    ];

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
            'is_primary' => 'boolean',
        ];
    }
}
