<?php

declare(strict_types=1);

namespace Modules\Orgs\Models;

use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Identity\Models\User;
use Modules\Orgs\Database\Factories\OrganisationApplicationFactory;
use Modules\Orgs\Enums\ApplicationStatus;
use Modules\Orgs\Scopes\OrgScope;

/**
 * A union's request to join (ORG-02), from the public form. Platform data: not
 * limited by OrgScope. `organisation_id` is the union made when it is approved.
 * Made only by SubmitUnionApplication; decided only by ApproveUnionApplication
 * and RejectUnionApplication.
 *
 * @property int $id
 * @property string $ulid
 * @property array{name: string, short_name: string|null, state: string, members_estimate: int|null, message: string|null} $details
 * @property string $contact_name
 * @property string|null $contact_title
 * @property string $contact_email
 * @property string|null $contact_phone_e164
 * @property ApplicationStatus $status
 * @property int|null $reviewer_id
 * @property Carbon|null $decided_at
 * @property string|null $decision_note
 * @property int|null $organisation_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User|null $reviewer
 */
#[UseFactory(OrganisationApplicationFactory::class)]
final class OrganisationApplication extends Model
{
    /** @use HasFactory<OrganisationApplicationFactory> */
    use HasFactory;

    use HasUlids;

    /** @var array<string, mixed> */
    protected $attributes = [
        'status' => 'submitted',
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
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }

    /**
     * @return BelongsTo<Organisation, $this>
     */
    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class)->withoutGlobalScope(OrgScope::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'details' => 'array',
            'status' => ApplicationStatus::class,
            'decided_at' => 'datetime',
        ];
    }
}
