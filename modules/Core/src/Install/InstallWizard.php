<?php

declare(strict_types=1);

namespace Modules\Core\Install;

use App\Support\Phone\PhoneNumber;
use App\Support\Phone\Rules\PhoneNumberRule;
use App\Support\Security\NamedLimiter;
use Filament\Facades\Filament;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use LogicException;
use Modules\Core\Install\Steps\Brand;
use Modules\Core\Install\Steps\Environment;
use Modules\Core\Install\Steps\Finish;
use Modules\Core\Install\Steps\Mail;
use Modules\Core\Install\Steps\Owner;
use Modules\Core\Install\Steps\Sms;
use Modules\Core\Install\Steps\Token;
use Modules\Core\Settings\Schema;
use Modules\Identity\Models\User;
use Modules\Identity\Support\Roles;

/**
 * The installer (PLT-01): setup code, server check, owner account, brand, email,
 * text messages, finish. Progress is kept in the (encrypted) session, so a reload or going back
 * keeps it; the browser's copy of the step is never trusted. Every action counts
 * against the `install` limiter. Once setup has finished this answers 404.
 */
final class InstallWizard extends Component
{
    public const string HELP_KEY = 'core.install.wizard';

    public const array STEPS = ['token', 'environment', 'owner', 'brand', 'mail', 'sms', 'finish'];

    private const string SESSION = 'core.install';

    /** Error keys from the step classes => the fields on this form. */
    private const array OWNER_FIELDS = ['name' => 'ownerName', 'email' => 'ownerEmail', 'password' => 'password'];

    private const array BRAND_FIELDS = [
        'name' => 'brandName', 'short_name' => 'shortName', 'code' => 'code',
        'support_email' => 'supportEmail', 'locale' => 'locale',
    ];

    private const array SMS_FIELDS = [
        'provider' => 'smsProvider', 'api_key' => 'smsApiKey', 'sender_id' => 'smsSenderId', 'base_url' => 'smsBaseUrl',
    ];

    #[Locked]
    public string $step = 'token';

    /** @var list<array{key: string, status: string, message: string}> */
    #[Locked]
    public array $checks = [];

    #[Locked]
    public string $suggestedCode = '';

    public string $token = '';

    public string $ownerName = '';

    public string $ownerEmail = '';

    public string $password = '';

    public string $password_confirmation = '';

    public string $brandName = '';

    public string $shortName = '';

    public string $code = '';

    public string $supportEmail = '';

    public string $locale = '';

    /** termii or later */
    public string $smsProvider = 'termii';

    /** Never filled from the server: it is emptied as soon as it is sent. */
    public string $smsApiKey = '';

    public string $smsSenderId = '';

    public string $smsBaseUrl = '';

    public string $smsTestPhone = '';

    public function boot(InstallState $state): void
    {
        abort_if($state->installed(), 404);
    }

    public function mount(): void
    {
        $this->locale = (string) (setting('core.default_locale') ?? 'en');
        $this->step = self::STEPS[$this->reached()];

        $owner = $this->owner();
        if ($owner instanceof User) {
            $this->ownerName = (string) $owner->name;
            $this->ownerEmail = (string) $owner->email;
        }

        if ($this->step === 'environment') {
            $this->checks = app(Environment::class)->run();
        }
        if ($this->step === 'sms') {
            $this->fillSms();
        }
    }

    public function submitToken(Token $token): void
    {
        $given = $this->token;
        $this->token = '';

        if (! $this->onStep('token') || ! $this->allowed()) {
            return;
        }
        if (! $token->configured()) {
            return;
        }
        $result = $token->check($given);
        if ($result !== Token::OK) {
            $this->addError('token', __($result === Token::LOCKED ? 'core.install.token.locked' : 'core.install.token.wrong'));

            return;
        }

        session()->regenerate();
        session()->put(self::SESSION, ['token' => $token->fingerprint()]);
        $this->step = 'environment';
        $this->checks = app(Environment::class)->run();
        $this->progress('environment', Environment::passes($this->checks));
    }

    public function checkAgain(): void
    {
        if (! $this->onStep('environment') || ! $this->allowed() || ! $this->authorised()) {
            return;
        }

        $this->checks = app(Environment::class)->run();
        $this->progress('environment', Environment::passes($this->checks));
    }

    public function next(): void
    {
        if (! $this->onStep('environment') || ! $this->allowed() || ! $this->authorised()) {
            return;
        }

        if ($this->state('environment') !== true) {
            $this->addError('form', __('core.install.environment.blocked'));

            return;
        }

        $this->step = 'owner';
    }

    public function saveOwner(Owner $owner): void
    {
        $input = [
            'name' => $this->ownerName,
            'email' => $this->ownerEmail,
            'password' => $this->password,
            'password_confirmation' => $this->password_confirmation,
        ];
        $this->reset('password', 'password_confirmation');

        if (! $this->onStep('owner') || ! $this->allowed() || ! $this->authorised()) {
            return;
        }

        try {
            $user = $owner->save($input);
        } catch (ValidationException $e) {
            $this->showErrors($e, self::OWNER_FIELDS);

            return;
        }

        $this->progress('owner', $user->id);
        $this->ownerName = (string) $user->name;
        $this->ownerEmail = (string) $user->email;
        $this->step = 'brand';
    }

    /** Suggests a code from the name until the owner types their own. */
    public function updatedBrandName(): void
    {
        $suggestion = Brand::suggestCode($this->brandName);
        if ($this->code === '' || $this->code === $this->suggestedCode) {
            $this->code = $suggestion;
        }
        $this->suggestedCode = $suggestion;
    }

    public function saveBrand(Brand $brand): void
    {
        if (! $this->onStep('brand') || ! $this->allowed() || ! $this->authorised()) {
            return;
        }

        try {
            $brand->save([
                'name' => $this->brandName,
                'short_name' => $this->shortName,
                'code' => $this->code,
                'support_email' => $this->supportEmail,
                'locale' => $this->locale,
            ]);
        } catch (ValidationException $e) {
            $this->showErrors($e, self::BRAND_FIELDS);

            return;
        }

        $this->progress('brand', true);
        $this->step = 'mail';
    }

    public function sendTestMail(Mail $mail): void
    {
        $owner = $this->owner();
        if (! $this->onStep('mail') || ! $this->allowed() || ! $this->authorised() || ! $owner instanceof User) {
            return;
        }

        if (! $mail->sendTest($owner)) {
            $this->addError('form', __('core.install.mail.send_failed'));

            return;
        }

        $this->progress('mail', 'sent');
    }

    public function confirmMail(): void
    {
        if (! $this->onStep('mail') || ! $this->allowed() || ! $this->authorised() || $this->state('mail') === null) {
            return;
        }

        $this->progress('mail', 'confirmed');
        $this->toSms();
    }

    public function skipMail(): void
    {
        if (! $this->onStep('mail') || ! $this->allowed() || ! $this->authorised()) {
            return;
        }

        $this->progress('mail', 'skipped');
        $this->toSms();
    }

    public function saveSms(Sms $sms): void
    {
        $apiKey = $this->smsApiKey;
        $this->smsApiKey = '';

        if (! $this->onStep('sms') || ! $this->allowed() || ! $this->authorised()) {
            return;
        }

        try {
            $sms->save($this->smsProvider, $apiKey, $this->smsSenderId, $this->smsBaseUrl);
        } catch (ValidationException $e) {
            $this->showErrors($e, self::SMS_FIELDS);

            return;
        }

        if ($this->smsProvider !== 'termii') {
            $this->progress('sms', 'skipped');
            $this->step = 'finish';

            return;
        }

        $this->progress('sms', 'saved');
        $this->fillSms();
    }

    public function sendSmsTest(Sms $sms): void
    {
        if (! $this->onStep('sms') || ! $this->allowed() || ! $this->authorised()) {
            return;
        }

        $validator = validator(['phone' => $this->smsTestPhone], ['phone' => ['required', 'string', new PhoneNumberRule(regions: [])]], [], [
            'phone' => __('core.install.sms.test_phone'),
        ]);
        if ($validator->fails()) {
            foreach ($validator->errors()->get('phone') as $message) {
                $this->addError('smsTestPhone', $message);
            }

            return;
        }

        $result = $sms->sendTest(PhoneNumber::parse($this->smsTestPhone));
        if (! $result->sent) {
            $this->addError('form', __($result->error === Sms::TEST_LIMIT ? 'core.install.sms.test_limit' : 'core.install.sms.failed'));

            return;
        }

        $this->progress('sms', 'sent');
    }

    /** "Yes, it came" (only after a test was sent) or "Skip for now". Both go to Finish. */
    public function confirmSms(bool $received): void
    {
        if (! $this->onStep('sms') || ! $this->allowed() || ! $this->authorised()) {
            return;
        }
        if ($received && $this->state('sms') !== 'sent') {
            return;
        }

        app(Sms::class)->confirm($received);
        $this->progress('sms', $received ? 'confirmed' : 'skipped');
        $this->step = 'finish';
    }

    public function finish(Finish $finish): void
    {
        $owner = $this->owner();
        if (! $this->onStep('finish') || ! $this->allowed() || ! $this->authorised() || ! $owner instanceof User) {
            return;
        }

        try {
            $finish->complete($owner, $this->state('mail') === 'confirmed');
        } catch (ValidationException $e) {
            $this->showErrors($e, []);

            return;
        } catch (LogicException) {
            $this->restart();

            return;
        }

        session()->forget(self::SESSION);
        session()->regenerate(true);

        $this->redirect(Filament::getPanel('admin')?->getLoginUrl() ?? url('/admin/login'));
    }

    public function back(): void
    {
        // The setup code is not asked for again: the first step to go back to is the server check.
        $index = array_search($this->step, self::STEPS, true);
        if (! is_int($index) || $index < 2 || ! $this->allowed() || ! $this->authorised()) {
            return;
        }

        $this->resetErrorBag();
        $this->step = self::STEPS[$index - 1];
        if ($this->step === 'brand') {
            $this->fillBrand();
        }
        if ($this->step === 'sms') {
            $this->fillSms();
        }
        if ($this->step === 'environment' && $this->checks === []) {
            $this->checks = app(Environment::class)->run();
            $this->progress('environment', Environment::passes($this->checks));
        }
    }

    public function render(): View
    {
        $token = app(Token::class);
        $index = (int) array_search($this->step, self::STEPS, true);
        $owner = $this->owner();
        $mailState = $this->state('mail');
        $smsState = $this->state('sms');

        return view('core::install.wizard', [
            'index' => $index,
            'total' => count(self::STEPS),
            'configured' => $token->configured(),
            'locked' => $token->locked(),
            'passes' => Environment::passes($this->checks),
            'locales' => array_combine(Schema::LOCALES, array_map(fn (string $code): string => __('core.locales.'.$code), Schema::LOCALES)),
            'mail' => $this->step === 'mail' ? app(Mail::class)->describe() : null,
            'mailState' => is_string($mailState) ? $mailState : null,
            'ownerEmail' => $owner?->email,
            'sms' => $this->step === 'sms' ? app(Sms::class)->describe() : null,
            'smsState' => is_string($smsState) ? $smsState : null,
            'smsProviders' => array_combine(Sms::PROVIDERS, array_map(fn (string $provider): string => __('core.install.sms.providers.'.$provider), Sms::PROVIDERS)),
            'smsSentTo' => $smsState === 'sent' ? PhoneNumber::tryParse($this->smsTestPhone)?->display() : null,
            'summary' => $this->step === 'finish' && $owner instanceof User
                ? app(Finish::class)->summary($owner, $mailState === 'confirmed')
                : null,
        ]);
    }

    /**
     * How far this session has got: the index of the first step not done yet.
     */
    private function reached(): int
    {
        if (! app(Token::class)->matchesFingerprint($this->state('token'))) {
            return 0;
        }

        $done = [
            'environment' => $this->state('environment') === true,
            'owner' => $this->owner() instanceof User,
            'brand' => $this->state('brand') === true,
            'mail' => in_array($this->state('mail'), ['confirmed', 'skipped'], true),
            'sms' => in_array($this->state('sms'), ['confirmed', 'skipped'], true),
        ];

        $index = 1;
        foreach ($done as $isDone) {
            if (! $isDone) {
                break;
            }
            $index++;
        }

        return $index;
    }

    /** The current step is one this session may be on. */
    private function onStep(string $step): bool
    {
        $index = array_search($step, self::STEPS, true);

        return $this->step === $step && is_int($index) && $index <= $this->reached();
    }

    /** Counts one attempt against the `install` limiter. */
    private function allowed(): bool
    {
        $this->resetErrorBag();

        $wait = app(NamedLimiter::class)->attempt('install', request());
        if ($wait === null) {
            return true;
        }

        $this->addError('form', trans_choice('core.errors.too_many_tries', max(1, (int) ceil($wait / 60))));

        return false;
    }

    /** The session still holds a right setup code; otherwise back to step 1. */
    private function authorised(): bool
    {
        if (app(Token::class)->matchesFingerprint($this->state('token'))) {
            return true;
        }

        $this->restart();
        $this->addError('token', __('core.install.errors.expired'));

        return false;
    }

    private function restart(): void
    {
        session()->forget(self::SESSION);
        $this->step = 'token';
        $this->checks = [];
    }

    private function owner(): ?User
    {
        $id = $this->state('owner');
        if (! is_int($id)) {
            return null;
        }

        $user = User::role(Roles::OWNER, Roles::GUARD)->whereKey($id)->first();

        return $user instanceof User ? $user : null;
    }

    private function toSms(): void
    {
        $this->step = 'sms';
        $this->fillSms();
    }

    /** Fills the SMS fields from the saved settings. The API key is never filled. */
    private function fillSms(): void
    {
        $saved = app(Sms::class)->describe();
        if ($this->smsSenderId === '' && $saved['sender_id'] !== null) {
            $this->smsSenderId = $saved['sender_id'];
        }
        if ($this->smsBaseUrl === '') {
            $this->smsBaseUrl = $saved['base_url'];
        }
    }

    private function fillBrand(): void
    {
        foreach (['brandName' => 'name', 'shortName' => 'short_name', 'code' => 'code', 'supportEmail' => 'support_email'] as $property => $key) {
            $value = $this->state('brand') === true ? brand($key) : null;
            if ($this->{$property} === '' && is_string($value)) {
                $this->{$property} = $value;
            }
        }
    }

    private function state(string $key): mixed
    {
        $state = session(self::SESSION);

        return is_array($state) ? ($state[$key] ?? null) : null;
    }

    private function progress(string $key, mixed $value): void
    {
        $state = session(self::SESSION);
        $state = is_array($state) ? $state : [];
        $state[$key] = $value;
        session()->put(self::SESSION, $state);
    }

    /**
     * @param  array<string, string>  $fields  error key => form field
     */
    private function showErrors(ValidationException $e, array $fields): void
    {
        foreach ($e->errors() as $key => $messages) {
            foreach ($messages as $message) {
                $this->addError($fields[$key] ?? 'form', $message);
            }
        }
    }
}
