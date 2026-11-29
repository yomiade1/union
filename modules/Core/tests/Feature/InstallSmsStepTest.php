<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Modules\Core\Install\InstallWizard;
use Modules\Core\Jobs\SchedulerHeartbeat;

const SMS_STEP_CODE = 'a-setup-code-for-the-sms-step-12345678';

beforeEach(function () {
    $this->notInstalled();
    config(['platform.install_token' => SMS_STEP_CODE]);
    Cache::forever(SchedulerHeartbeat::KEY, now()->getTimestamp());
    Notification::fake();
});

/** A wizard on the mail step: setup code, server check, owner and brand done. */
function smsStepAtMail(): Testable
{
    return Livewire::test(InstallWizard::class)
        ->set('token', SMS_STEP_CODE)->call('submitToken')->assertSet('step', 'environment')
        ->call('next')->assertSet('step', 'owner')
        ->set('ownerName', 'Ada Obi')->set('ownerEmail', 'ada@example.test')
        ->set('password', 'correct-horse-42')->set('password_confirmation', 'correct-horse-42')
        ->call('saveOwner')->assertSet('step', 'brand')
        ->set('brandName', 'Lagos Market Workers')->set('shortName', 'LMW')
        ->set('supportEmail', 'help@example.test')->set('locale', 'en')
        ->call('saveBrand')->assertHasNoErrors()->assertSet('step', 'mail');
}

function smsStep(): Testable
{
    return smsStepAtMail()->call('skipMail')->assertSet('step', 'sms');
}

it('comes after the mail step', function () {
    smsStepAtMail()->call('sendTestMail')->call('confirmMail')->assertSet('step', 'sms')
        ->assertSee(__('core.install.sms.body'))
        ->assertSee('data-help="core.install.wizard.sms"', false);

    // A reload stays on the SMS step until it is done.
    Livewire::test(InstallWizard::class)->assertSet('step', 'sms');
});

it('saves the Termii details as settings, with the API key encrypted and not in the session', function () {
    smsStep()
        ->set('smsProvider', 'termii')
        ->set('smsApiKey', 'live-key-0123456789')
        ->set('smsSenderId', 'LMWunion')
        ->set('smsBaseUrl', 'https://v3.api.termii.com')
        ->call('saveSms')
        ->assertHasNoErrors()
        ->assertSet('step', 'sms')
        ->assertSet('smsApiKey', '')
        ->assertSee(__('core.install.sms.send'));

    expect(setting('messaging.sms.driver'))->toBe('termii')
        ->and(setting('messaging.sms.sender_id'))->toBe('LMWunion')
        ->and(setting('messaging.sms.termii.base_url'))->toBe('https://v3.api.termii.com')
        ->and(setting('messaging.sms.termii.api_key'))->toBe('live-key-0123456789')
        ->and((string) DB::table('settings')->where('key', 'messaging.sms.termii.api_key')->value('value'))->not->toContain('live-key-0123456789')
        ->and(json_encode(session()->all()))->not->toContain('live-key-0123456789');

    // A saved key need not be typed again.
    Livewire::test(InstallWizard::class)->assertSet('step', 'sms')->assertSet('smsSenderId', 'LMWunion')->assertSet('smsApiKey', '')
        ->set('smsProvider', 'termii')->set('smsSenderId', 'LMW')->call('saveSms')->assertHasNoErrors();
    expect(setting('messaging.sms.sender_id'))->toBe('LMW')
        ->and(setting('messaging.sms.termii.api_key'))->toBe('live-key-0123456789');
});

it('needs an API key the first time', function () {
    smsStep()->set('smsProvider', 'termii')->set('smsSenderId', 'LMW')->set('smsBaseUrl', 'https://v3.api.termii.com')
        ->call('saveSms')->assertHasErrors(['smsApiKey'])->assertSet('step', 'sms');

    expect(setting('messaging.sms.driver'))->toBe('fake');
});

it('shows a field error for a bad sender ID', function (string $senderId) {
    smsStep()->set('smsProvider', 'termii')->set('smsApiKey', 'key-1')->set('smsSenderId', $senderId)
        ->set('smsBaseUrl', 'https://v3.api.termii.com')
        ->call('saveSms')->assertHasErrors(['smsSenderId'])->assertSet('step', 'sms');

    expect(setting('messaging.sms.driver'))->toBe('fake')
        ->and(setting('messaging.sms.termii.api_key'))->toBeNull();
})->with(['', 'ab', 'twelve-chars', 'LMW_union']);

it('sends the test message to the typed number through the fake driver', function () {
    smsStep()->set('smsTestPhone', '0803 412 7756')->call('sendSmsTest')
        ->assertHasNoErrors()
        ->assertSee(__('core.install.sms.sent', ['phone' => '0803 412 7756']))
        ->assertSee(__('core.install.sms.yes'));

    $this->fakeSms()->assertSentTo('+2348034127756', fn ($message): bool => $message->text === __('messaging.sms.test')
        && str_contains($message->text, 'Lagos Market Workers'));
});

it('refuses a test number that is not a mobile number', function () {
    smsStep()->set('smsTestPhone', '0201 234 5678')->call('sendSmsTest')->assertHasErrors(['smsTestPhone'])
        ->set('smsTestPhone', '12')->call('sendSmsTest')->assertHasErrors(['smsTestPhone']);

    $this->fakeSms()->assertNothingSent();
});

it('shows the failed message when the test does not go', function () {
    $this->fakeSms()->failNext('http_401');

    smsStep()->set('smsTestPhone', '0803 412 7756')->call('sendSmsTest')
        ->assertHasErrors(['form'])
        ->assertSee(__('core.install.sms.failed'))
        ->assertDontSee(__('core.install.sms.yes'));
});

it('refuses a fourth test send', function () {
    $wizard = smsStep()->set('smsTestPhone', '0803 412 7756');
    foreach (range(1, 3) as $try) {
        $wizard->call('sendSmsTest')->assertHasNoErrors();
    }

    $wizard->call('sendSmsTest')->assertHasErrors(['form'])->assertSee(__('core.install.sms.test_limit'));
    $this->fakeSms()->assertSentCount(3);
});

it('clears test_skipped when the owner got the message', function () {
    $wizard = smsStep()->call('confirmSms', true)->assertSet('step', 'sms');

    $wizard->set('smsTestPhone', '0803 412 7756')->call('sendSmsTest')
        ->call('confirmSms', true)
        ->assertSet('step', 'finish');

    expect(setting('messaging.sms.test_skipped'))->toBeFalse();
});

it('sets test_skipped with Skip for now, before or after a test', function () {
    smsStep()->assertSee(__('core.install.sms.skip'))->call('confirmSms', false)->assertSet('step', 'finish');
    expect(setting('messaging.sms.test_skipped'))->toBeTrue();
});

it('sets test_skipped with Skip for now after a test send', function () {
    smsStep()->set('smsTestPhone', '0803 412 7756')->call('sendSmsTest')
        ->assertSee(__('core.install.sms.skip'))
        ->call('confirmSms', false)->assertSet('step', 'finish');
    expect(setting('messaging.sms.test_skipped'))->toBeTrue();
});

it('goes to Finish with Set up later', function () {
    smsStep()->set('smsProvider', 'later')->call('saveSms')->assertHasNoErrors()->assertSet('step', 'finish')
        ->call('back')->assertSet('step', 'sms')->call('back')->assertSet('step', 'mail');

    expect(setting('messaging.sms.driver'))->toBe('fake')
        ->and(setting('messaging.sms.test_skipped'))->toBeTrue();
});
