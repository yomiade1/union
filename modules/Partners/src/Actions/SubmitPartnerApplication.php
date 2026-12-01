<?php

declare(strict_types=1);

namespace Modules\Partners\Actions;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Modules\Core\Audit\Audit;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Enums\UserType;
use Modules\Identity\Models\User;
use Modules\Partners\Audit\PartnersAuditAction;
use Modules\Partners\Data\ApplicationData;
use Modules\Partners\Enums\PartnerFlag;
use Modules\Partners\Enums\PartnerStatus;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerBrand;
use Modules\Partners\Notifications\PartnerApplicationReceived;
use Modules\Partners\Support\PartnerRoles;
use Modules\Partners\Support\RestrictedCategories;
use Spatie\Permission\Exceptions\PermissionDoesNotExist;

/**
 * Makes a partner account, a draft partner, its primary brand and the owner's
 * partner_user row in one transaction (S4.05, PTR-01). The account never takes
 * users.phone_e164, which stays unique to member sign-in (ADR-038): the contact
 * phone lives on the partner. After the commit, staff who review applications
 * are told, with the partner's ulid, name, type and state only.
 */
final readonly class SubmitPartnerApplication
{
    public const string REVIEW = 'partners.applications.review';

    private const int SLUG_MAX = 80;

    public function __construct(
        private ConnectionInterface $db,
        private Audit $audit,
        private AddPartnerUser $addPartnerUser,
        private FlagPartner $flagPartner,
        private SyncPartnerRequirements $syncRequirements,
    ) {}

    /**
     * @return array{0: User, 1: Partner}
     */
    public function handle(ApplicationData $data): array
    {
        [$user, $partner] = $this->db->transaction(function () use ($data): array {
            $user = new User;
            $user->forceFill([
                'type' => UserType::Partner,
                'status' => UserStatus::Active,
                'name' => $data->contactName,
                'email' => mb_strtolower(trim($data->email)),
                'locale' => $data->locale,
                'email_verified_at' => null,
            ]);
            // Already hashed: set the stored value as it is, so the cast does not see it.
            $user->setRawAttributes(['password' => $data->passwordHash] + $user->getAttributes());
            $user->save();

            $partner = new Partner;
            $partner->forceFill([
                'status' => PartnerStatus::Draft,
                'trading_name' => $data->businessName,
                'type_term_id' => $data->type->id,
                'category_term_id' => $data->category->id,
                'state' => $data->state,
                'locations_estimate' => $data->locations,
                'contact_name' => $data->contactName,
                'contact_email' => mb_strtolower(trim($data->email)),
                'contact_phone_e164' => $data->phone->e164(),
                'contact_phone_hash' => $data->phone->hash(),
            ])->save();

            $slug = Str::limit(Str::slug($data->businessName), self::SLUG_MAX, '');
            (new PartnerBrand)->forceFill([
                'partner_id' => $partner->id,
                'name' => $data->businessName,
                'slug' => $slug !== '' ? $slug : 'brand',
                'is_primary' => true,
            ])->save();

            $this->addPartnerUser->handle(AddPartnerUser::SYSTEM, $partner, $user, PartnerRoles::find(PartnerRoles::OWNER));

            // The setup checklist rows (S4.10).
            $this->syncRequirements->handle($partner);

            if (RestrictedCategories::flagsName($data->businessName)) {
                $this->flagPartner->handle($partner, PartnerFlag::RestrictedWords);
            }

            $this->audit->by($user)->record(PartnersAuditAction::PARTNER_APPLIED, $partner, after: [
                'status' => PartnerStatus::Draft->value,
                'type' => $data->type->slug,
                'state' => $data->state,
            ]);

            return [$user, $partner];
        });

        Notification::send($this->reviewers(), new PartnerApplicationReceived(
            $partner->ulid,
            $partner->trading_name,
            $data->type->slug,
            $partner->state,
        ));

        return [$user, $partner];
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
