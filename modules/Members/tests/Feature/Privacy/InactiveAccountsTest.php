<?php

declare(strict_types=1);

use App\Support\Settings\InvalidSettingValue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Core\Actions\UpdateSetting;
use Modules\Core\Audit\AuditEntry;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\User;
use Modules\Members\Enums\DataRequestStatus;
use Modules\Members\Enums\DataRequestType;
use Modules\Members\Jobs\WarnAndRemoveInactiveAccounts;
use Modules\Members\Models\DataRequest;
use Modules\Members\Notifications\InactiveAccountWarning;
use Modules\Messaging\Sms\SmsMessage;

beforeEach(function () {
    $this->sms = $this->fakeSms();
    $this->member = $this->joinedMember();
    $this->user = $this->member->user()->firstOrFail();
    $this->user->forceFill(['last_seen_at' => now()])->save();
});

function runInactiveJob(): void
{
    app()->call([new WarnAndRemoveInactiveAccounts, 'handle']);
}

function warnings(User $user): int
{
    return DB::table('notifications')->where('notifiable_id', $user->id)->where('type', InactiveAccountWarning::class)->count();
}

it('warns once at 23 months', function () {
    $this->travel(23)->months();
    $this->travel(-1)->days();
    runInactiveJob();
    expect(warnings($this->user))->toBe(0);

    $this->travel(2)->days();
    runInactiveJob();
    runInactiveJob();

    expect(warnings($this->user))->toBe(1)
        ->and($this->user->refresh()->status)->toBe(UserStatus::Active);
    $this->sms->assertSentTo((string) $this->user->phone_e164, fn (SmsMessage $message): bool => str_contains($message->text, 'you have not used your account for a long time. Sign in within 30 days or we will delete it.'));
    expect(count($this->sms->sent()))->toBe(1);
});

it('does not remove the account before 30 days after the warning', function () {
    // Never warned before 24 months: warned now, removed only 30 days later.
    $this->travel(24)->months();
    runInactiveJob();
    expect(warnings($this->user))->toBe(1);

    $this->travel(29)->days();
    runInactiveJob();

    expect($this->user->refresh()->status)->toBe(UserStatus::Active)
        ->and(DataRequest::query()->count())->toBe(0);
});

it('removes the account at 24 months once warned 30 days before', function () {
    Log::spy();
    $this->travel(23)->months();
    runInactiveJob();
    $this->travel(1)->months();
    $this->travel(1)->days();
    runInactiveJob();

    $user = User::withTrashed()->findOrFail($this->user->id);
    expect($user->status)->toBe(UserStatus::Deleted)
        ->and($user->phone_e164)->toBeNull()
        ->and($user->deleted_at)->not->toBeNull();
    $request = DataRequest::query()->sole();
    expect($request->type)->toBe(DataRequestType::Delete)
        ->and($request->status)->toBe(DataRequestStatus::Completed);
    expect(AuditEntry::query()->where('action', 'members.account.deletion_requested')->sole()->actor_label)->toBe('system')
        ->and(AuditEntry::query()->where('action', 'members.account.anonymised')->sole()->actor_label)->toBe('system');
    Log::shouldHaveReceived('info')->with('members.inactive_accounts', ['warned' => 0, 'removed' => 1])->once();

    // Safe to repeat.
    runInactiveJob();
    expect(DataRequest::query()->count())->toBe(1);
});

it('stops the removal when the member signs in after the warning', function () {
    $this->travel(23)->months();
    runInactiveJob();
    $this->travel(10)->days();
    $this->asMember($this->user);

    $this->travel(25)->days();
    runInactiveJob();

    expect($this->user->refresh()->status)->toBe(UserStatus::Active)
        ->and(DataRequest::query()->count())->toBe(0)
        ->and(warnings($this->user))->toBe(1);
});

it('never touches staff, union or partner users', function () {
    $staff = User::factory()->create(['last_seen_at' => now()]);
    $union = User::factory()->union()->create(['last_seen_at' => now()]);
    $partner = User::factory()->create(['type' => Modules\Identity\Enums\UserType::Partner, 'last_seen_at' => now()]);

    $this->travel(23)->months();
    runInactiveJob();
    $this->travel(2)->months();
    runInactiveJob();

    foreach ([$staff, $union, $partner] as $user) {
        expect(warnings($user))->toBe(0)
            ->and($user->refresh()->status)->toBe(UserStatus::Active);
    }
    expect(User::withTrashed()->findOrFail($this->user->id)->status)->toBe(UserStatus::Deleted);
});

it('uses created_at when the person has never signed in', function () {
    $this->user->forceFill(['last_seen_at' => null])->save();
    $this->travel(23)->months();
    $this->travel(1)->days();
    runInactiveJob();

    expect(warnings($this->user))->toBe(1);
});

it('refuses a removal month that is not after the warning month', function () {
    app(UpdateSetting::class)->handle('system', 'members.privacy.inactive_warn_months', 20);

    expect(fn () => app(UpdateSetting::class)->handle('system', 'members.privacy.inactive_delete_months', 20))
        ->toThrow(InvalidSettingValue::class);
    expect(fn () => app(UpdateSetting::class)->handle('system', 'members.privacy.inactive_warn_months', 24))
        ->toThrow(InvalidSettingValue::class);

    app(UpdateSetting::class)->handle('system', 'members.privacy.inactive_delete_months', 21);
    expect(setting('members.privacy.inactive_delete_months'))->toBe(21);
});
