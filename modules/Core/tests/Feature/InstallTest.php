<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Modules\Core\Actions\CompleteInstall;
use Modules\Core\Audit\AuditAction;
use Modules\Core\Audit\AuditEntry;
use Modules\Core\Install\InstallWizard;
use Modules\Core\Install\Steps\Brand;
use Modules\Core\Install\Steps\Owner;
use Modules\Core\Jobs\SchedulerHeartbeat;
use Modules\Core\Notifications\TestEmail;
use Modules\Identity\Models\User;
use Modules\Identity\Support\Roles;
use Spatie\Permission\Models\Permission;

const INSTALL_CODE = 'a-setup-code-that-is-long-enough-1234';

beforeEach(function () {
    $this->notInstalled();
    config(['platform.install_token' => INSTALL_CODE]);
    Cache::forever(SchedulerHeartbeat::KEY, now()->getTimestamp());
});

function wizard(): Testable
{
    return Livewire::test(InstallWizard::class);
}

function pastToken(): Testable
{
    return wizard()->set('token', INSTALL_CODE)->call('submitToken')->assertHasNoErrors()->assertSet('step', 'environment');
}

function pastOwner(): Testable
{
    return pastToken()->call('next')->assertSet('step', 'owner')
        ->set('ownerName', 'Ada Obi')
        ->set('ownerEmail', 'Ada@Example.test')
        ->set('password', 'correct-horse-42')
        ->set('password_confirmation', 'correct-horse-42')
        ->call('saveOwner')
        ->assertHasNoErrors()
        ->assertSet('step', 'brand');
}

function fillBrand(Testable $wizard, array $values = []): Testable
{
    $values += ['brandName' => 'Lagos Market Workers', 'shortName' => 'LMW', 'supportEmail' => 'help@example.test', 'locale' => 'en'];
    foreach ($values as $field => $value) {
        $wizard->set($field, $value);
    }

    return $wizard;
}

it('sends a fresh app to the installer', function () {
    $this->get('/')->assertRedirect('/install');
    $this->get('/admin/login')->assertRedirect('/install');
    $this->get('/up')->assertOk();
    $this->get('/install')->assertOk()->assertSee(__('core.install.token.label'));
});

it('stops when INSTALL_TOKEN is missing or short', function (?string $token) {
    config(['platform.install_token' => $token]);

    $this->get('/install')->assertOk()
        ->assertSee(__('core.install.token.missing'))
        ->assertDontSee('wire:submit="submitToken"', false);

    wizard()->set('token', (string) $token)->call('submitToken')->assertSet('step', 'token');
})->with([null, 'too-short']);

it('rejects a wrong setup code and locks after five', function () {
    $wizard = wizard();
    foreach (range(1, 4) as $try) {
        $wizard->set('token', 'wrong-'.$try)->call('submitToken')
            ->assertHasErrors(['token'])
            ->assertSee(__('core.install.token.wrong'))
            ->assertSet('step', 'token');
    }

    $wizard->set('token', 'wrong-5')->call('submitToken')->assertSee(__('core.install.token.locked'));

    // The sixth try is refused even with the right code.
    wizard()->assertSee(__('core.install.token.locked'))
        ->set('token', INSTALL_CODE)->call('submitToken')
        ->assertHasErrors(['token'])
        ->assertSet('step', 'token');
});

it('does not keep the setup code in the form', function () {
    pastToken()->assertSet('token', '');
    expect(json_encode(session()->all()))->not->toContain(INSTALL_CODE);
});

it('counts installer actions against the install limiter', function () {
    $wizard = wizard();
    foreach (range(1, 10) as $try) {
        $wizard->set('token', 'x')->call('submitToken');
    }

    $wizard->call('submitToken')->assertSee(trans_choice('core.errors.too_many_tries', 1));
});

it('blocks Next while an environment check fails', function () {
    config(['platform.hash_key' => 'short']);

    pastToken()
        ->assertSee(__('core.install.environment.hash_key_bad'))
        ->call('next')
        ->assertHasErrors(['form'])
        ->assertSet('step', 'environment');
});

it('fails the worker check when no worker runs the heartbeat', function () {
    Queue::fake();
    Sleep::fake();

    pastToken()
        ->assertSee(__('core.install.environment.worker_missing', ['queues' => 'critical, default, messages, bulk']))
        ->call('next')
        ->assertSet('step', 'environment');
});

it('shows a missing scheduler as a warning only', function () {
    Cache::forget(SchedulerHeartbeat::KEY);

    pastToken()->assertSee(__('core.install.environment.scheduler_note'))->call('next')->assertSet('step', 'owner');
});

it('needs the setup code before any later step', function () {
    wizard()->call('saveOwner')->assertSet('step', 'token');
    wizard()->call('next')->assertSet('step', 'token');
    expect(User::query()->count())->toBe(0);
});

it('runs the whole setup', function () {
    Notification::fake();

    $wizard = fillBrand(pastOwner())->call('saveBrand')->assertHasNoErrors()->assertSet('step', 'mail')
        ->call('sendTestMail')
        ->assertSee(__('core.install.mail.sent', ['email' => 'ada@example.test']))
        ->call('confirmMail')
        ->assertSet('step', 'sms')
        ->call('confirmSms', false)
        ->assertSet('step', 'finish')
        ->call('finish')
        ->assertHasNoErrors()
        ->assertRedirect('/admin/login');

    $owner = User::query()->sole();
    Notification::assertSentTo($owner, TestEmail::class);
    expect($owner->email)->toBe('ada@example.test')
        ->and($owner->hasRole(Roles::OWNER))->toBeTrue()
        ->and($owner->email_verified_at)->not->toBeNull()
        ->and($owner->getAllPermissions()->pluck('name')->sort()->values()->all())
        ->toBe(Permission::query()->pluck('name')->sort()->values()->all())
        ->and(setting('brand.name'))->toBe('Lagos Market Workers')
        ->and(setting('brand.short_name'))->toBe('LMW')
        ->and(setting('brand.code'))->toBe('LMW')
        ->and(setting('brand.support_email'))->toBe('help@example.test')
        ->and(setting('core.installed_at'))->toBeString()
        ->and(setting('core.mail.test_skipped'))->toBeFalse()
        ->and(setting('messaging.sms.test_skipped'))->toBeTrue()
        ->and(session('core.install'))->toBeNull();

    $actions = AuditEntry::query()->pluck('action')->all();
    expect($actions)->toContain(AuditAction::INSTALL_OWNER_SAVED, AuditAction::INSTALL_COMPLETED, AuditAction::SETTING_UPDATED);
    $completed = AuditEntry::query()->where('action', AuditAction::INSTALL_COMPLETED)->sole();
    expect($completed->actor_label)->toBe('installer')
        ->and(json_encode($completed->getAttributes()))->not->toContain(INSTALL_CODE);
});

it('keeps a warning when the test email is skipped', function () {
    fillBrand(pastOwner())->call('saveBrand')->call('skipMail')->assertSet('step', 'sms')->call('confirmSms', false)->assertSet('step', 'finish')->call('finish');

    expect(setting('core.mail.test_skipped'))->toBeTrue()
        ->and(app(Modules\Core\Health\Checks\Mail::class)->run()->message)->toBe('core.health.messages.mail_unconfirmed');
});

it('checks the brand step and shows the name on the sign-in page', function () {
    $wizard = pastOwner();

    fillBrand($wizard, ['brandName' => ''])->set('code', 'LMW')->call('saveBrand')->assertHasErrors(['brandName'])->assertSet('step', 'brand');
    foreach (['L', 'lmw', 'ABCDE', 'L1W'] as $code) {
        fillBrand($wizard)->set('code', $code)->call('saveBrand')->assertHasErrors(['code'])->assertSet('step', 'brand');
    }

    // Past the install limiter's minute.
    $this->travel(61)->seconds();

    fillBrand($wizard, ['brandName' => 'Ikeja Traders Union'])->set('code', 'ITU')->call('saveBrand')->assertHasNoErrors()
        ->call('skipMail')->call('confirmSms', false)->call('finish');

    $this->get('/admin/login')->assertOk()->assertSee('<title>', false)->assertSee('Ikeja Traders Union');
});

it('suggests a code from the name', function () {
    expect(Brand::suggestCode('Lagos Market Workers'))->toBe('LMW')
        ->and(Brand::suggestCode('Nigeria Union of Road Transport Workers'))->toBe('NUOR')
        ->and(Brand::suggestCode('Ọ̀ṣun traders'))->toBe('OT')
        ->and(Brand::suggestCode('Lagos'))->toBe('LAG')
        ->and(Brand::suggestCode('1 2 3'))->toBe('');

    pastOwner()->set('brandName', 'Lagos Market Workers')->assertSet('code', 'LMW')
        ->set('code', 'LAG')->set('brandName', 'Kano Traders')->assertSet('code', 'LAG');
});

it('goes back without losing the owner', function () {
    pastOwner()->call('back')->assertSet('step', 'owner')->assertSet('ownerEmail', 'ada@example.test')->assertSet('password', '');

    // A reload carries on where this session got to.
    wizard()->assertSet('step', 'brand');
});

it('is gone after setup', function () {
    fillBrand(pastOwner())->call('saveBrand')->call('skipMail')->call('confirmSms', false)->call('finish');

    $this->get('/install')->assertNotFound();
    $this->get('/')->assertOk();
    wizard()->assertNotFound();
});

it('creates one owner when two windows finish at once', function () {
    $wizard = pastToken()->call('next');
    $other = Cache::lock(Owner::LOCK, Owner::LOCK_SECONDS);
    expect($other->get())->toBeTrue();

    $wizard->set('ownerName', 'Ada Obi')->set('ownerEmail', 'ada@example.test')
        ->set('password', 'correct-horse-42')->set('password_confirmation', 'correct-horse-42')
        ->call('saveOwner')
        ->assertSee(__('core.install.errors.busy'))
        ->assertSet('step', 'owner');
    expect(User::query()->count())->toBe(0);

    $other->release();
    $wizard->set('password', 'correct-horse-42')->set('password_confirmation', 'correct-horse-42')
        ->call('saveOwner')->assertHasNoErrors();

    // A second window (another browser, so another session) with another email address cannot make a second owner.
    session()->forget('core.install');
    pastToken()->call('next')
        ->set('ownerName', 'Bola')->set('ownerEmail', 'bola@example.test')
        ->set('password', 'correct-horse-42')->set('password_confirmation', 'correct-horse-42')
        ->call('saveOwner')
        ->assertHasErrors(['ownerEmail']);
    expect(User::role(Roles::OWNER)->count())->toBe(1);

    // Finishing while another window holds the lock does nothing.
    $owner = User::query()->sole();
    $other = Cache::lock(Owner::LOCK, Owner::LOCK_SECONDS);
    $other->get();
    expect(fn () => app(CompleteInstall::class)->handle($owner, true))->toThrow(Illuminate\Validation\ValidationException::class)
        ->and(setting('core.installed_at'))->toBeNull();
    $other->release();
});

it('asks the owner to set up an authenticator app at first sign-in', function () {
    fillBrand(pastOwner())->call('saveBrand')->call('skipMail')->call('confirmSms', false)->call('finish');

    $this->actingAs(User::query()->sole())->get('/admin')
        ->assertRedirect(route('filament.admin.auth.multi-factor-authentication.set-up-required'));
});
