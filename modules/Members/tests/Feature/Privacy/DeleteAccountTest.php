<?php

declare(strict_types=1);

use App\Support\Phone\PhoneNumber;
use Illuminate\Support\Str;
use Modules\Core\Audit\AuditEntry;
use Modules\Identity\Actions\CheckSignInCode;
use Modules\Identity\Actions\RequestSignInCode;
use Modules\Identity\Codes\CodeChannel;
use Modules\Identity\Codes\CodeCheckFailed;
use Modules\Identity\Codes\CodeFailure;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\Device;
use Modules\Members\Enums\DataRequestStatus;
use Modules\Members\Enums\DataRequestType;
use Modules\Members\Enums\DependantRemoval;
use Modules\Members\Enums\DependantStatus;
use Modules\Members\Enums\ReferralStatus;
use Modules\Members\Enums\ReferralVoid;
use Modules\Members\Models\DataRequest;
use Modules\Members\Models\Dependant;
use Modules\Members\Models\Referral;
use Modules\Members\Support\MemberReauth;

beforeEach(function () {
    $this->fakeSms();
    $this->member = $this->asJoinedMember();
    $this->user = $this->member->user()->firstOrFail();
    $this->fresh = [MemberReauth::SESSION_KEY => now()->timestamp];
});

it('needs the confirm step before the page or the deletion', function () {
    $back = '/app/me/confirm?back='.urlencode('/app/me/data/delete');

    $this->get('/app/me/data/delete')->assertRedirect($back);
    $this->post('/app/me/data/delete')->assertRedirect($back);

    expect($this->user->refresh()->status)->toBe(UserStatus::Active)
        ->and(DataRequest::query()->count())->toBe(0);
});

it('shows the delete page with the family line and the help key', function () {
    $page = $this->withSession($this->fresh)->get('/app/me/data/delete')->assertOk()
        ->assertSee('Delete your account?')
        ->assertSee('You will lose your member card, saved deals and wallet balance. This cannot be undone.')
        ->assertDontSee('Your family members will no longer be able to use member deals.')
        ->assertSee('data-help="members.privacy.delete"', false)
        ->assertSee('Delete account')
        ->assertSee('Keep account')
        ->assertSee('href="'.route('members.privacy').'"', false);
    expect((string) $page->headers->get('Cache-Control'))->toContain('no-store')
        ->and($page->getContent())->toContain('action="'.route('members.privacy.delete.store').'"');

    Dependant::factory()->create(['member_id' => $this->member->id, 'name' => 'Kemi Okafor', 'status' => 'active']);
    $this->withSession($this->fresh)->get('/app/me/data/delete')
        ->assertSee('Your family members will no longer be able to use member deals.');
});

it('signs out every device and this browser, records the request, audits, ends family access and voids joined referrals', function () {
    // A second phone, still signed in.
    $other = new Device;
    $other->forceFill([
        'user_id' => $this->user->id, 'device_hash' => hash('sha256', 'other'), 'token_hash' => hash('sha256', 'token'),
        'kind' => 'iphone', 'last_seen_at' => now(),
    ])->save();
    $family = Dependant::factory()->create(['member_id' => $this->member->id, 'status' => 'active']);
    $joined = Referral::factory()->create(['referrer_member_id' => $this->member->id]);
    $confirmed = Referral::factory()->create(['referrer_member_id' => $this->member->id, 'status' => 'confirmed', 'confirmed_at' => now()]);

    $this->withSession($this->fresh)->post('/app/me/data/delete')
        ->assertRedirect('/welcome')
        ->assertSessionHas('toast', 'Your account will be deleted within 30 days.');

    $this->assertGuest();
    expect($this->user->refresh()->status)->toBe(UserStatus::Deleted)
        ->and(Device::query()->where('user_id', $this->user->id)->whereNull('signed_out_at')->count())->toBe(0)
        ->and(Device::query()->where('user_id', $this->user->id)->whereNotNull('token_hash')->count())->toBe(0);

    $request = DataRequest::query()->sole();
    expect($request->user_id)->toBe($this->user->id)
        ->and($request->type)->toBe(DataRequestType::Delete)
        ->and($request->status)->toBe(DataRequestStatus::Received)
        ->and($request->due_at->toDateString())->toBe(now()->addDays(30)->toDateString());

    $audit = AuditEntry::query()->where('action', 'members.account.deletion_requested')->sole();
    expect($audit->actor_id)->toBe($this->user->id)
        ->and($audit->subject_id)->toBe((string) $this->user->id);

    expect($family->refresh()->status)->toBe(DependantStatus::Removed)
        ->and($family->removed_reason)->toBe(DependantRemoval::MemberEnded)
        ->and($joined->refresh()->status)->toBe(ReferralStatus::Void)
        ->and($joined->void_reason)->toBe(ReferralVoid::AccountDeleted)
        ->and($confirmed->refresh()->status)->toBe(ReferralStatus::Confirmed);

    // The old session no longer opens the app.
    $this->get('/app/me')->assertRedirect('/sign-in');
});

it('withdraws an open verification so the union no longer sees the photo', function () {
    $pending = $this->joinedMember('pending');
    $user = $pending->user()->firstOrFail();
    $verification = Modules\Members\Models\MemberVerification::factory()->create([
        'member_id' => $pending->id, 'organisation_id' => $pending->organisation_id,
    ]);
    $this->asMember($user);

    $this->withSession($this->fresh)->post('/app/me/data/delete')->assertRedirect('/welcome');

    expect($verification->refresh()->result)->toBe(Modules\Members\Enums\VerificationResult::Withdrawn);
});

it('refuses the deleted phone at sign-in', function () {
    $phone = $this->user->phone();
    expect($phone)->toBeInstanceOf(PhoneNumber::class);
    $this->withSession($this->fresh)->post('/app/me/data/delete');

    app(RequestSignInCode::class)->handle($phone, '102.89.34.10', CodeChannel::Sms, 'en');
    $sent = $this->fakeSms()->sent();
    preg_match('/your code is (\d+)\./', (string) end($sent)?->text, $matches);
    expect($matches)->toHaveKey(1);

    try {
        app(CheckSignInCode::class)->handle($phone, $matches[1], '102.89.34.10', 'en');
        $failure = null;
    } catch (CodeCheckFailed $e) {
        $failure = $e->reason;
    }
    expect($failure)->toBe(CodeFailure::AccountClosed);
});

it('posts the sheet on Your data and the page without JavaScript to the same route', function () {
    $action = 'action="'.route('members.privacy.delete.store').'"';

    $sheet = $this->get('/app/me/data')->assertOk()
        ->assertSee('data-sheet-open="delete"', false)
        ->assertSee('href="'.url('/app/me/data/delete').'"', false)
        ->assertSee('Delete your account?');
    expect(Str::substrCount((string) $sheet->getContent(), $action))->toBe(1);

    $page = $this->withSession($this->fresh)->get('/app/me/data/delete')->assertOk();
    expect(Str::substrCount((string) $page->getContent(), $action))->toBe(1);
});
