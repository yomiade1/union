<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Core\Audit\AuditEntry;
use Modules\Core\Media\MediaPurpose;
use Modules\Core\Media\PurgeExpiredMedia;
use Modules\Core\Media\StorePrivateFile;
use Modules\Identity\Actions\CheckSignInCode;
use Modules\Identity\Actions\RequestSignInCode;
use Modules\Identity\Codes\CodeChannel;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\User;
use Modules\Members\Actions\AnonymiseAccount;
use Modules\Members\Actions\RecordConsent;
use Modules\Members\Enums\ConsentPurpose;
use Modules\Members\Enums\ConsentSource;
use Modules\Members\Enums\DataRequestStatus;
use Modules\Members\Enums\DataRequestType;
use Modules\Members\Enums\DependantStatus;
use Modules\Members\Enums\MemberStatus;
use Modules\Members\Enums\ReferralStatus;
use Modules\Members\Enums\ReferralVoid;
use Modules\Members\Jobs\AnonymiseDeletedAccounts;
use Modules\Members\Models\DataRequest;
use Modules\Members\Models\Dependant;
use Modules\Members\Models\Member;
use Modules\Members\Models\MemberVerification;
use Modules\Members\Models\Referral;
use Modules\Members\Support\MemberReauth;
use Modules\Orgs\Scopes\OrgScope;

beforeEach(function () {
    Storage::fake('local');
    $this->fakeSms();
    $this->member = $this->asJoinedMember();
    $this->user = $this->member->user()->firstOrFail();
    $this->user->forceFill(['name' => 'Amina Okafor', 'email' => 'amina.okafor@example.test', 'locale' => 'pcm', 'app_pin_hash' => 'pin-hash', 'remember_token' => 'remember-me'])->save();
    $this->phone = $this->user->phone();
    $this->member->forceFill([
        'staff_no' => 'LS-48121', 'staff_no_hash' => hash('sha256', 'LS-48121'), 'surname' => 'Okafor',
        'member_no' => 'ITU-LA-100777', 'card_no' => 'ABCDEFGHJKMNPQRS', 'referral_code' => 'ABCD2345', 'meta' => ['first_name' => 'Amina'],
    ])->save();

    // A payslip photo with a reviewer's note, and a finished export file.
    $this->verification = MemberVerification::factory()->create([
        'member_id' => $this->member->id, 'organisation_id' => $this->member->organisation_id,
        'result' => 'approved', 'reason' => 'payslip', 'method' => 'payslip', 'note' => 'Amina Okafor, LS-48121', 'decided_at' => now(),
    ]);
    $this->payslip = app(StorePrivateFile::class)->handle('payslip', 'image/webp', 'webp', MediaPurpose::PAYSLIP, $this->verification, now()->addDays(20)->toImmutable());
    $this->verification->forceFill(['evidence_media_id' => $this->payslip->id])->save();
    $this->export = DataRequest::factory()->create(['user_id' => $this->user->id, 'type' => 'export', 'status' => 'completed', 'completed_at' => now()]);
    $this->exportFile = app(StorePrivateFile::class)->handle('{"name":"Amina Okafor"}', 'application/json', 'json', MediaPurpose::DATA_EXPORT, $this->export, now()->addDays(7)->toImmutable());
    $this->export->forceFill(['file_media_id' => $this->exportFile->id])->save();
    $this->correction = DataRequest::factory()->create(['user_id' => $this->user->id, 'details' => 'My surname is Okafor', 'note' => 'Changed to Okafor']);

    app(RecordConsent::class)->handle($this->user, ConsentPurpose::Deals, true, ConsentSource::Joining, '10.1.2.3');
    app(RequestSignInCode::class)->handle($this->phone, '102.89.34.10', CodeChannel::Sms, 'en');
    DB::table('notifications')->insert([
        'id' => (string) Str::uuid(), 'type' => 'members.verified', 'notifiable_type' => $this->user->getMorphClass(),
        'notifiable_id' => $this->user->id, 'data' => '{}', 'created_at' => now(), 'updated_at' => now(),
    ]);

    // Family rows on both sides: someone the member added, and the member as someone else's family member.
    $this->added = Dependant::factory()->create(['member_id' => $this->member->id, 'name' => 'Kemi Okafor', 'status' => 'active']);
    $this->otherMember = $this->joinedMember();
    $this->asFamily = Dependant::factory()->create([
        'member_id' => $this->otherMember->id, 'user_id' => $this->user->id, 'name' => 'Amina Okafor',
        'phone_hash' => $this->phone->hash(), 'status' => 'removed', 'removed_reason' => 'joined', 'removed_at' => now(),
    ]);
    // A referral the member joined through, not yet confirmed.
    $this->referredBy = Referral::factory()->create(['referrer_member_id' => $this->otherMember->id, 'referred_user_id' => $this->user->id]);

    $this->withSession([MemberReauth::SESSION_KEY => now()->timestamp])->post('/app/me/data/delete')->assertRedirect('/welcome');
    $this->request = DataRequest::query()->where('type', DataRequestType::Delete)->sole();
});

function runAnonymiseJob(): void
{
    app()->call([new AnonymiseDeletedAccounts, 'handle']);
}

it('clears every listed field and keeps the member ID and card number', function () {
    runAnonymiseJob();

    $user = User::withTrashed()->findOrFail($this->user->id);
    expect($user->name)->toBeNull()
        ->and($user->email)->toBeNull()
        ->and($user->phone_e164)->toBeNull()
        ->and($user->phone_hash)->toBeNull()
        ->and($user->getAttributes()['app_pin_hash'])->toBeNull()
        ->and($user->getAttributes()['remember_token'])->toBeNull()
        ->and($user->locale)->toBe('en')
        ->and($user->deleted_at)->not->toBeNull()
        ->and($user->status)->toBe(UserStatus::Deleted);

    $member = Member::query()->withoutGlobalScope(OrgScope::class)->findOrFail($this->member->id);
    expect($member->staff_no)->toBeNull()
        ->and($member->staff_no_hash)->toBeNull()
        ->and($member->surname)->toBeNull()
        ->and($member->referral_code)->toBeNull()
        ->and($member->meta)->toBe([])
        ->and($member->status)->toBe(MemberStatus::Lapsed)
        ->and($member->member_no)->toBe('ITU-LA-100777')
        ->and($member->card_no)->toBe('ABCDEFGHJKMNPQRS');

    expect($this->verification->refresh()->note)->toBeNull()
        ->and($this->correction->refresh()->getAttributes()['details'])->toBeNull()
        ->and($this->correction->note)->toBeNull()
        ->and($this->referredBy->refresh()->status)->toBe(ReferralStatus::Void)
        ->and($this->referredBy->void_reason)->toBe(ReferralVoid::AccountDeleted);
});

it('purges the payslip and export files with the media job afterwards', function () {
    runAnonymiseJob();

    expect($this->payslip->refresh()->expires_at?->isFuture())->toBeFalse()
        ->and($this->exportFile->refresh()->expires_at?->isFuture())->toBeFalse();

    $this->travel(1)->seconds();
    app()->call([new PurgeExpiredMedia, 'handle']);

    expect(DB::table('media')->count())->toBe(0)
        ->and(Storage::disk('local')->allFiles())->toBe([]);
});

it('deletes devices, sign-in codes, notifications and consents', function () {
    runAnonymiseJob();

    expect(DB::table('devices')->where('user_id', $this->user->id)->count())->toBe(0)
        ->and(DB::table('sign_in_codes')->where('user_id', $this->user->id)->orWhere('phone_hash', $this->phone->hash())->count())->toBe(0)
        ->and(DB::table('notifications')->where('notifiable_id', $this->user->id)->where('notifiable_type', $this->user->getMorphClass())->count())->toBe(0)
        ->and(DB::table('consents')->where('user_id', $this->user->id)->count())->toBe(0);
});

it('clears family rows on both sides', function () {
    runAnonymiseJob();

    $added = $this->added->refresh();
    expect($added->name)->toBe('')
        ->and($added->status)->toBe(DependantStatus::Removed);
    $asFamily = $this->asFamily->refresh();
    expect($asFamily->user_id)->toBeNull()
        ->and($asFamily->status)->toBe(DependantStatus::Removed)
        ->and($asFamily->name)->toBe('')
        ->and($asFamily->phone_hash)->not->toBe($this->phone->hash());
});

it('completes the delete request, audits without personal data and keeps the audit chain valid', function () {
    Log::spy();
    runAnonymiseJob();

    $request = $this->request->refresh();
    expect($request->status)->toBe(DataRequestStatus::Completed)
        ->and($request->completed_at)->not->toBeNull();

    $entry = AuditEntry::query()->where('action', 'members.account.anonymised')->sole();
    expect($entry->actor_label)->toBe('system')
        ->and($entry->subject_id)->toBe((string) $this->user->id);

    $all = json_encode(AuditEntry::query()->get()->map->getAttributes(), JSON_THROW_ON_ERROR);
    foreach (['Amina', 'Okafor', 'LS-48121', 'amina.okafor', $this->phone->e164(), ltrim($this->phone->e164(), '+'), $this->phone->national()] as $needle) {
        expect($all)->not->toContain($needle);
    }

    $this->artisan('audit:verify')->assertExitCode(0);
    Log::shouldHaveReceived('info')->with('members.anonymised', ['count' => 1])->once();
});

it('leaves nothing identifying in the tables ADR-036 lists', function () {
    runAnonymiseJob();

    $needles = ['Amina', 'Okafor', 'LS-48121', 'amina.okafor', hash('sha256', 'LS-48121'), $this->phone->hash(), $this->phone->e164(), 'ABCD2345'];
    foreach (['users', 'members', 'member_verifications', 'data_requests', 'dependants', 'consents', 'devices', 'sign_in_codes', 'notifications', 'referrals', 'audit_logs'] as $table) {
        $rows = json_encode(DB::table($table)->get(), JSON_THROW_ON_ERROR);
        foreach ($needles as $needle) {
            expect(str_contains($rows, $needle))->toBeFalse("{$table} still holds {$needle}");
        }
    }
});

it('is safe to run again', function () {
    runAnonymiseJob();
    runAnonymiseJob();

    expect(AuditEntry::query()->where('action', 'members.account.anonymised')->count())->toBe(1);
    app(AnonymiseAccount::class)->handle(User::withTrashed()->findOrFail($this->user->id));
    expect(AuditEntry::query()->where('action', 'members.account.anonymised')->count())->toBe(1);
});

it('lets the same phone sign up again as a new member', function () {
    runAnonymiseJob();

    app(RequestSignInCode::class)->handle($this->phone, '102.89.34.10', CodeChannel::Sms, 'en');
    $sent = $this->fakeSms()->sent();
    preg_match('/your code is (\d+)\./', (string) end($sent)?->text, $matches);
    $fresh = app(CheckSignInCode::class)->handle($this->phone, $matches[1], '102.89.34.10', 'en');

    expect($fresh->id)->not->toBe($this->user->id)
        ->and($fresh->status)->toBe(UserStatus::Active)
        ->and($fresh->phone_hash)->toBe($this->phone->hash());
});

it('unlinks the verifications from the union\'s list row and deletes stored sessions', function () {
    $list = $this->memberList($this->member->organisation()->firstOrFail(), [['LS-48121', 'Okafor', 'Amina']]);
    $row = $list->rows()->firstOrFail();
    $this->verification->forceFill(['member_list_row_id' => $row->id])->save();
    DB::table('sessions')->insert(['id' => Str::random(40), 'user_id' => $this->user->id, 'ip_address' => '102.89.34.10', 'ua' => 'Phone', 'payload' => '', 'last_activity' => now()->timestamp]);

    runAnonymiseJob();

    // The list row (the union's data) stays, but nothing leads from the anonymised member back to it.
    expect($this->verification->refresh()->member_list_row_id)->toBeNull()
        ->and(DB::table('member_list_rows')->where('id', $row->id)->exists())->toBeTrue()
        ->and(DB::table('sessions')->where('user_id', $this->user->id)->count())->toBe(0);
});
