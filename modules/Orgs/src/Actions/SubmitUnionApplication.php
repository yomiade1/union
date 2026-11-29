<?php

declare(strict_types=1);

namespace Modules\Orgs\Actions;

use Illuminate\Support\Facades\Notification;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Enums\UserType;
use Modules\Identity\Models\User;
use Modules\Orgs\Data\UnionApplicationData;
use Modules\Orgs\Models\OrganisationApplication;
use Modules\Orgs\Notifications\UnionApplicationAcknowledged;
use Modules\Orgs\Notifications\UnionApplicationReceived;
use Modules\Orgs\Panels\Admin\Resources\OrganisationApplicationResource;
use Spatie\Permission\Exceptions\PermissionDoesNotExist;

/**
 * Stores a union's application from the public form (ORG-02), then tells the
 * reviewers (active staff with orgs.applications.review) and thanks the contact.
 */
final readonly class SubmitUnionApplication
{
    public const string REVIEW = 'orgs.applications.review';

    public function handle(UnionApplicationData $data): OrganisationApplication
    {
        $application = new OrganisationApplication;
        $application->forceFill([
            'details' => [
                'name' => $data->name,
                'short_name' => $data->shortName,
                'state' => $data->state,
                'members_estimate' => $data->membersEstimate,
                'message' => $data->message,
            ],
            'contact_name' => $data->contactName,
            'contact_title' => $data->contactTitle,
            'contact_email' => mb_strtolower(trim($data->contactEmail)),
            'contact_phone_e164' => $data->contactPhoneE164,
        ])->save();

        Notification::send($this->reviewers(), new UnionApplicationReceived(
            $application->ulid,
            $data->name,
            OrganisationApplicationResource::getUrl('view', ['record' => $application], panel: 'admin'),
        ));

        Notification::route('mail', $application->contact_email)
            ->notify(new UnionApplicationAcknowledged($data->name, self::replyDays()));

        return $application;
    }

    public static function replyDays(): int
    {
        $days = setting('orgs.applications.reply_days');

        return is_int($days) ? $days : 5;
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
            // Permissions not synced yet: nobody to tell.
            return [];
        }
    }
}
