<?php

declare(strict_types=1);

use App\Support\Phone\PhoneNumber;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Modules\Messaging\Jobs\SendSms;
use Modules\Partners\Actions\InvitePartnerUser;
use Modules\Partners\Actions\SetStaffPhone;
use Modules\Partners\Models\PartnerUser;
use Modules\Partners\Support\PartnerRoles;

it('invites an eligible role by phone with no email, and texts no code', function () {
    Queue::fake();
    $partner = $this->livePartner();
    $owner = $this->asPartnerUser($partner);

    $user = app(InvitePartnerUser::class)->byPhone($owner, $partner, 'Bola Cashier', PhoneNumber::parse('0803 412 7756'), PartnerRoles::find(PartnerRoles::CASHIER));

    $row = PartnerUser::query()->where('user_id', $user->id)->sole();
    expect($user->email)->toBeNull()
        ->and($row->phone_e164)->toBe('+2348034127756')
        ->and($row->phone_hash)->toBe(PhoneNumber::parse('0803 412 7756')->hash());
    Queue::assertPushed(SendSms::class, fn (SendSms $job): bool => $job->to === '+2348034127756'
        && str_contains($job->text, 'added you to check member codes') && preg_match('/\d{6}/', $job->text) !== 1);
});

it('refuses a phone invite for a role that can do more', function () {
    $partner = $this->livePartner();
    $owner = $this->asPartnerUser($partner);

    expect(fn () => app(InvitePartnerUser::class)->byPhone($owner, $partner, 'Bola', PhoneNumber::parse('0803 412 7756'), PartnerRoles::find(PartnerRoles::MANAGER)))
        ->toThrow(ValidationException::class);
});

it('refuses the same phone twice at one partner', function () {
    Queue::fake();
    $partner = $this->livePartner();
    $owner = $this->asPartnerUser($partner);
    $phone = PhoneNumber::parse('0803 412 7756');
    app(InvitePartnerUser::class)->byPhone($owner, $partner, 'Bola', $phone, PartnerRoles::find(PartnerRoles::CASHIER));
    $other = $this->partnerUser($partner, PartnerRoles::CASHIER);

    expect(fn () => app(InvitePartnerUser::class)->byPhone($owner, $partner, 'Tunde', $phone, PartnerRoles::find(PartnerRoles::CASHIER)))
        ->toThrow(ValidationException::class)
        ->and(fn () => app(SetStaffPhone::class)->handle($owner, PartnerUser::query()->where('user_id', $other->id)->sole(), $phone))
        ->toThrow(ValidationException::class);
});
