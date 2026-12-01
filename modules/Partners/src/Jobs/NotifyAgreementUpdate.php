<?php

declare(strict_types=1);

namespace Modules\Partners\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Enums\UserType;
use Modules\Identity\Models\User;
use Modules\Partners\Enums\AgreementType;
use Modules\Partners\Enums\PartnerUserStatus;
use Modules\Partners\Models\Agreement;
use Modules\Partners\Models\AgreementAcceptance;
use Modules\Partners\Models\Partner;
use Modules\Partners\Notifications\AgreementUpdated;
use Modules\Partners\Scopes\PartnerScope;
use Modules\Partners\Support\PartnerRoles;

/**
 * After a partner agreement version is published (S4.22, ADR-042): tells the
 * owners (active Partner owner accounts) of every partner that signed an
 * earlier published version, 200 partners at a time (AgreementUpdated, mail
 * and database). Drafts and other agreement types are left alone.
 */
final class NotifyAgreementUpdate implements ShouldQueue
{
    use Queueable;

    public const int CHUNK = 200;

    public int $timeout = 900;

    public function __construct(public readonly int $agreementId)
    {
        $this->onQueue('bulk');
    }

    public function handle(): void
    {
        $agreement = Agreement::query()->find($this->agreementId);
        if ($agreement === null || ! $agreement->isPublished() || $agreement->type !== AgreementType::Partner) {
            return;
        }

        $earlier = Agreement::query()->select('id')->where('type', $agreement->type->value)
            ->whereNotNull('published_at')->whereKeyNot($agreement->id);
        try {
            $owner = PartnerRoles::find(PartnerRoles::OWNER);
        } catch (ModelNotFoundException) {
            return; // no partner roles yet, so no owners to tell
        }

        Partner::query()->withoutGlobalScope(PartnerScope::class)
            ->whereIn('id', AgreementAcceptance::query()->select('acceptor_id')
                ->where('acceptor_type', (new Partner)->getMorphClass())
                ->whereIn('agreement_id', $earlier))
            ->chunkById(self::CHUNK, function (Collection $partners) use ($agreement, $owner): void {
                $users = User::query()
                    ->where('users.type', UserType::Partner)
                    ->where('users.status', UserStatus::Active)
                    ->join('partner_user', 'partner_user.user_id', '=', 'users.id')
                    ->whereIn('partner_user.partner_id', $partners->modelKeys())
                    ->where('partner_user.status', PartnerUserStatus::Active->value)
                    ->where('partner_user.role_id', $owner->id)
                    ->get(['users.*', 'partner_user.partner_id as owner_of']);

                $byPartner = $partners->keyBy('id');
                foreach ($users as $user) {
                    $partner = $byPartner->get((int) $user->getAttribute('owner_of'));
                    $user->offsetUnset('owner_of');
                    if ($partner instanceof Partner) {
                        Notification::send($user, new AgreementUpdated($agreement, $partner->ulid));
                    }
                }
            });
    }
}
