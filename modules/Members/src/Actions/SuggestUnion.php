<?php

declare(strict_types=1);

namespace Modules\Members\Actions;

use Illuminate\Support\Facades\Notification;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Enums\UserType;
use Modules\Identity\Models\User;
use Modules\Members\Notifications\UnionSuggested;
use Modules\Orgs\Panels\Admin\Resources\OrganisationApplicationResource;
use Spatie\Permission\Exceptions\PermissionDoesNotExist;

/**
 * "My union is not here" (S3.01): tells every active staff user who reviews union
 * applications the name and state a member typed. Who asked is never sent.
 */
final class SuggestUnion
{
    public const string REVIEW = 'orgs.applications.review';

    public function handle(string $union, ?string $state): void
    {
        Notification::send($this->reviewers(), new UnionSuggested(
            union: $union,
            state: $state,
            url: OrganisationApplicationResource::getUrl('index', panel: 'admin'),
        ));
    }

    /**
     * @return iterable<User>
     */
    private function reviewers(): iterable
    {
        try {
            return User::permission(self::REVIEW)
                ->where('type', UserType::Staff)
                ->where('status', UserStatus::Active)
                ->get();
        } catch (PermissionDoesNotExist) {
            return [];
        }
    }
}
