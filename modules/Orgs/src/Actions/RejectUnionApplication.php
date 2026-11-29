<?php

declare(strict_types=1);

namespace Modules\Orgs\Actions;

use App\Support\Permissions\PlatformPermission;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use LogicException;
use Modules\Core\Audit\Audit;
use Modules\Identity\Models\User;
use Modules\Orgs\Audit\OrgsAuditAction;
use Modules\Orgs\Enums\ApplicationStatus;
use Modules\Orgs\Models\OrganisationApplication;
use Modules\Orgs\Notifications\UnionApplicationRejected;

/**
 * Turns a union application down with a note, which is emailed to the contact.
 * Needs orgs.applications.review.
 */
final readonly class RejectUnionApplication
{
    public function __construct(private ConnectionInterface $db, private Audit $audit) {}

    /**
     * @throws AuthorizationException without orgs.applications.review
     * @throws ValidationException without a note
     * @throws LogicException when the application is already decided
     */
    public function handle(User $actor, OrganisationApplication $application, string $note): void
    {
        if (! PlatformPermission::check($actor, SubmitUnionApplication::REVIEW)) {
            throw new AuthorizationException(__('core.errors.not_allowed'));
        }
        $note = trim($note);
        if ($note === '') {
            throw ValidationException::withMessages(['note' => __('orgs.errors.note_required')]);
        }

        $application = $this->db->transaction(function () use ($actor, $application, $note): OrganisationApplication {
            $application = OrganisationApplication::query()->lockForUpdate()->findOrFail($application->id);
            if ($application->status !== ApplicationStatus::Submitted) {
                throw new LogicException("Application [{$application->ulid}] is already {$application->status->value}.");
            }

            $application->forceFill([
                'status' => ApplicationStatus::Rejected,
                'reviewer_id' => $actor->id,
                'decided_at' => Carbon::now(),
                'decision_note' => $note,
            ])->save();

            $this->audit->by($actor)->record(OrgsAuditAction::APPLICATION_REJECTED, $application,
                ['status' => ApplicationStatus::Submitted->value],
                ['status' => ApplicationStatus::Rejected->value, 'note' => $note],
            );

            return $application;
        });

        Notification::route('mail', $application->contact_email)
            ->notify(new UnionApplicationRejected($application->details['name'], $note));
    }
}
