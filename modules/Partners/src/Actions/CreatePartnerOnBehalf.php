<?php

declare(strict_types=1);

namespace Modules\Partners\Actions;

use App\Support\Phone\PhoneNumber;
use App\Support\Phone\Rules\PhoneNumberRule;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Core\Audit\Audit;
use Modules\Core\Taxonomy\Terms;
use Modules\Identity\Enums\UserType;
use Modules\Identity\Models\User;
use Modules\Orgs\Support\NigerianStates;
use Modules\Partners\Audit\PartnersAuditAction;
use Modules\Partners\Data\AssistedPartnerData;
use Modules\Partners\Enums\PartnerFlag;
use Modules\Partners\Enums\PartnerStatus;
use Modules\Partners\Http\Requests\ApplicationRequest;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerBrand;
use Modules\Partners\Policies\PartnerPolicy;
use Modules\Partners\Support\DuplicateFinder;
use Modules\Partners\Support\RestrictedCategories;

/**
 * Platform staff set up a partner on its behalf (S4.24, PTR-13, PARTNERS §14):
 * staff with partners.partners.manage; the apply form's fields and messages
 * without a password; a restricted category is refused with the apply form's
 * words; an email of another kind of account is refused. Makes a draft marked
 * `assisted` with created_by_user_id, its primary brand and its checklist rows;
 * no account is made (Invite to finish does that). Partners it may duplicate
 * (same phone, or a close name in the same state) are flagged for the
 * reviewer, as on the apply form, without the "join" choice. Audit
 * partners.partner.created_on_behalf (status, type, state; never the contact).
 */
final readonly class CreatePartnerOnBehalf
{
    public const string PERMISSION = 'partners.partners.manage';

    private const int SLUG_MAX = 80;

    public function __construct(
        private ConnectionInterface $db,
        private Audit $audit,
        private FlagPartner $flag,
        private SyncPartnerRequirements $syncRequirements,
        private DuplicateFinder $duplicates,
        private Terms $terms,
    ) {}

    /**
     * @throws AuthorizationException
     * @throws ValidationException business_name, type, category, state, locations, contact_name, phone or email
     */
    public function handle(User $staff, AssistedPartnerData $data): Partner
    {
        self::authorise($staff);
        $email = mb_strtolower(trim($data->email));
        $values = $this->validated($data, $email);
        $phone = PhoneNumber::parse($values['phone']);
        $type = $this->terms->findOrFail('partner_type', $values['type']);
        $category = $this->terms->findOrFail('partner_category', $values['category']);
        $name = trim($values['business_name']);
        $matches = $this->duplicates->match($name, $values['state'], $phone);

        return $this->db->transaction(function () use ($staff, $values, $email, $phone, $type, $category, $name, $matches): Partner {
            $partner = new Partner;
            $partner->forceFill([
                'status' => PartnerStatus::Draft,
                'trading_name' => $name,
                'type_term_id' => $type->id,
                'category_term_id' => $category->id,
                'state' => $values['state'],
                'locations_estimate' => (int) $values['locations'],
                'contact_name' => trim($values['contact_name']),
                'contact_email' => $email,
                'contact_phone_e164' => $phone->e164(),
                'contact_phone_hash' => $phone->hash(),
                'assisted' => true,
                'created_by_user_id' => $staff->id,
            ])->save();

            $slug = Str::limit(Str::slug($name), self::SLUG_MAX, '');
            (new PartnerBrand)->forceFill([
                'partner_id' => $partner->id,
                'name' => $name,
                'slug' => $slug !== '' ? $slug : 'brand',
                'is_primary' => true,
            ])->save();

            $this->syncRequirements->handle($partner);

            foreach ([DuplicateFinder::PHONE => PartnerFlag::DuplicatePhone, DuplicateFinder::NAME => PartnerFlag::DuplicateName] as $signal => $flag) {
                $matched = $matches->filter(fn (Partner $match): bool => $match->getAttribute(DuplicateFinder::SIGNAL) === $signal);
                if ($matched->isEmpty()) {
                    continue;
                }
                $detail = ['partners' => $matched->pluck('ulid')->values()->all()];
                if ($signal === DuplicateFinder::NAME) {
                    $detail['score'] = (float) $matched->max(DuplicateFinder::SCORE);
                }
                $this->flag->handle($partner, $flag, $detail);
            }
            if (RestrictedCategories::flagsName($name)) {
                $this->flag->handle($partner, PartnerFlag::RestrictedWords);
            }

            $this->audit->by($staff)->record(PartnersAuditAction::PARTNER_CREATED_ON_BEHALF, $partner, after: [
                'status' => PartnerStatus::Draft->value,
                'type' => $type->slug,
                'state' => $partner->state,
            ], meta: [
                'partner' => $partner->ulid,
            ]);

            return $partner->refresh();
        });
    }

    /**
     * @throws AuthorizationException
     */
    public static function authorise(User $staff): void
    {
        if ($staff->type !== UserType::Staff || ! $staff->can(PartnerPolicy::MANAGE)) {
            throw new AuthorizationException(__('core.errors.not_allowed'));
        }
    }

    /**
     * @return array{business_name: string, type: string, category: string, state: string, locations: string, contact_name: string, phone: string, email: string}
     *
     * @throws ValidationException
     */
    private function validated(AssistedPartnerData $data, string $email): array
    {
        $input = [
            'business_name' => trim($data->businessName),
            'type' => $data->type,
            'category' => $data->category,
            'state' => $data->state,
            'locations' => (string) $data->locations,
            'contact_name' => trim($data->contactName),
            'phone' => trim($data->phone),
            'email' => $email,
        ];
        $messages = (new ApplicationRequest)->messages();
        $validator = Validator::make($input, [
            'business_name' => ['required', 'string', 'min:2', 'max:'.ApplicationRequest::NAME_MAX],
            'type' => ['required', 'string', Rule::in(array_keys($this->terms->options('partner_type')))],
            'category' => ['required', 'string', Rule::in(array_keys($this->terms->options('partner_category')))],
            'state' => ['required', 'string', Rule::in(NigerianStates::CODES)],
            'locations' => ['required', 'integer', 'min:1', 'max:'.ApplicationRequest::LOCATIONS_MAX],
            'contact_name' => ['required', 'string', 'min:2', 'max:'.ApplicationRequest::CONTACT_MAX],
            'phone' => ['required', 'string', new PhoneNumberRule],
            'email' => ['required', 'string', 'email', 'max:'.ApplicationRequest::EMAIL_MAX],
        ], $messages);
        $validator->after(function ($validator) use ($input, $email): void {
            if (! $validator->errors()->has('category') && RestrictedCategories::refuses($input['category'])) {
                $validator->errors()->add('category', __('partners.apply.not_eligible_body', [
                    'category' => $this->terms->find('partner_category', $input['category'])?->label() ?? $input['category'],
                ]));
            }
            if (! $validator->errors()->has('email')) {
                $type = User::withTrashed()->whereRaw('lower(email) = ?', [$email])->value('type');
                if ($type !== null && $type !== UserType::Partner && $type !== UserType::Partner->value) {
                    $validator->errors()->add('email', __('partners.errors.other_account_type'));
                }
            }
        });

        /** @var array{business_name: string, type: string, category: string, state: string, locations: string, contact_name: string, phone: string, email: string} */
        return $validator->validate() + $input;
    }
}
