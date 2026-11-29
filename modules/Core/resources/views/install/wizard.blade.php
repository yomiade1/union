{{-- The installer (InstallWizard). One step at a time; the step and progress live on the server. --}}
<div class="stack s-lg" data-help="{{ \Modules\Core\Install\InstallWizard::HELP_KEY }}.{{ $step }}">
    <div class="stack s-sm">
        <x-ui.stepper :current="$index + 1" :total="$total" />
        <h1 class="h1" tabindex="-1">{{ __('core.install.steps.'.$step) }}</h1>
    </div>

    @if ($errors->any())
        <x-ui.error-summary :errors="$errors->getBag('default')" :title="__('core.install.error_summary')" />
    @endif

    @if ($step === 'token')
        @if (! $configured)
            <x-ui.banner variant="danger" :title="__('core.install.token.missing_title')">
                <p>{{ __('core.install.token.missing') }}</p>
            </x-ui.banner>
        @elseif ($locked)
            <x-ui.banner variant="danger">
                <p>{{ __('core.install.token.locked') }}</p>
            </x-ui.banner>
        @else
            <p class="muted">{{ __('core.install.token.intro') }}</p>
            <form wire:submit="submitToken" class="stack">
                <x-ui.field id="token" :label="__('core.install.token.label')" :hint="__('core.install.token.hint')">
                    <x-ui.input type="password" wire:model="token" required autocomplete="off" />
                </x-ui.field>
                <x-ui.button type="submit">{{ __('core.install.token.submit') }}</x-ui.button>
            </form>
        @endif
    @elseif ($step === 'environment')
        <p class="muted">{{ __('core.install.environment.intro') }}</p>
        <x-ui.list>
            @foreach ($checks as $check)
                <x-ui.list-item :title="__('core.install.environment.checks.'.$check['key'])" :meta="$check['message']" data-check="{{ $check['key'] }}">
                    <x-slot:trail>
                        @if ($check['status'] === 'ok')
                            <x-ui.badge variant="success" icon="check">{{ __('core.health.statuses.ok') }}</x-ui.badge>
                        @elseif ($check['status'] === 'warning')
                            <x-ui.badge variant="warning" icon="alert">{{ __('core.health.statuses.warning') }}</x-ui.badge>
                        @else
                            <x-ui.badge variant="danger" icon="alert">{{ __('core.health.statuses.failed') }}</x-ui.badge>
                        @endif
                    </x-slot:trail>
                </x-ui.list-item>
            @endforeach
        </x-ui.list>
        <div class="stack s-sm">
            <x-ui.button wire:click="next" :disabled="! $passes" :why="$passes ? null : __('core.install.environment.blocked')">{{ __('core.install.next') }}</x-ui.button>
            <x-ui.button variant="outline" wire:click="checkAgain">{{ __('core.install.environment.again') }}</x-ui.button>
        </div>
    @elseif ($step === 'owner')
        <p class="muted">{{ __('core.install.owner.intro') }}</p>
        <form wire:submit="saveOwner" class="stack">
            <x-ui.field id="ownerName" :label="__('core.install.owner.name')">
                <x-ui.input wire:model="ownerName" required autocomplete="name" />
            </x-ui.field>
            <x-ui.field id="ownerEmail" :label="__('core.install.owner.email')">
                <x-ui.input type="email" wire:model="ownerEmail" required autocomplete="username" />
            </x-ui.field>
            <x-ui.field id="password" :label="__('core.install.owner.password')" :hint="__('core.install.owner.password_hint')">
                <x-ui.input type="password" wire:model="password" required autocomplete="new-password" />
            </x-ui.field>
            <x-ui.field id="password_confirmation" :label="__('core.install.owner.password_confirmation')">
                <x-ui.input type="password" wire:model="password_confirmation" required autocomplete="new-password" />
            </x-ui.field>
            <x-ui.button type="submit">{{ __('core.install.owner.submit') }}</x-ui.button>
            <x-ui.button variant="ghost" wire:click="back">{{ __('core.install.back') }}</x-ui.button>
        </form>
    @elseif ($step === 'brand')
        <p class="muted">{{ __('core.install.brand.intro') }}</p>
        <form wire:submit="saveBrand" class="stack">
            <x-ui.field id="brandName" :label="__('core.install.brand.name')" :hint="__('core.install.brand.name_hint')">
                <x-ui.input wire:model.live.blur="brandName" required maxlength="40" autocomplete="organization" />
            </x-ui.field>
            <x-ui.field id="shortName" :label="__('core.install.brand.short_name')" :hint="__('core.install.brand.short_name_hint')">
                <x-ui.input wire:model="shortName" required maxlength="12" />
            </x-ui.field>
            <x-ui.field id="code" :label="__('core.install.brand.code')" :hint="__('core.install.brand.code_hint')">
                <x-ui.input wire:model="code" required maxlength="4" />
            </x-ui.field>
            <x-ui.field id="supportEmail" :label="__('core.install.brand.support_email')" :hint="__('core.install.brand.support_email_hint')">
                <x-ui.input type="email" wire:model="supportEmail" required autocomplete="email" />
            </x-ui.field>
            <x-ui.field id="locale" :label="__('core.install.brand.locale')">
                <x-ui.select wire:model="locale" :options="$locales" :selected="$locale" />
            </x-ui.field>
            <x-ui.button type="submit">{{ __('core.install.brand.submit') }}</x-ui.button>
            <x-ui.button variant="ghost" wire:click="back">{{ __('core.install.back') }}</x-ui.button>
        </form>
    @elseif ($step === 'mail')
        <p class="muted">{{ __('core.install.mail.intro') }}</p>
        <x-ui.key-value :items="[
            __('core.install.mail.mailer') => $mail['mailer'] ?? '',
            __('core.install.mail.host') => $mail['host'] ?? __('core.install.mail.not_set'),
            __('core.install.mail.from') => $mail['from'] ?? __('core.install.mail.not_set'),
        ]" />
        @if ($mailState === 'sent' || $mailState === 'confirmed')
            <x-ui.banner variant="info">
                <p>{{ __('core.install.mail.sent', ['email' => $ownerEmail]) }}</p>
            </x-ui.banner>
            <div class="stack s-sm">
                <x-ui.button wire:click="confirmMail">{{ __('core.install.mail.confirm') }}</x-ui.button>
                <x-ui.button variant="outline" wire:click="sendTestMail">{{ __('core.install.mail.send_again') }}</x-ui.button>
            </div>
        @else
            <x-ui.button wire:click="sendTestMail">{{ __('core.install.mail.send') }}</x-ui.button>
        @endif
        <div class="stack s-sm">
            <p class="small muted">{{ __('core.install.mail.skip_warning') }}</p>
            <x-ui.button variant="ghost" wire:click="skipMail">{{ __('core.install.mail.skip') }}</x-ui.button>
            <x-ui.button variant="ghost" wire:click="back">{{ __('core.install.back') }}</x-ui.button>
        </div>
    @elseif ($step === 'sms' && $sms !== null)
        <p class="muted">{{ __('core.install.sms.body') }}</p>
        <form wire:submit="saveSms" class="stack">
            <x-ui.field id="smsProvider" :label="__('core.install.sms.provider')">
                <x-ui.select wire:model.live="smsProvider" :options="$smsProviders" :selected="$smsProvider" />
            </x-ui.field>
            @if ($smsProvider === 'termii')
                <x-ui.field id="smsApiKey" :label="__('core.install.sms.api_key')" :hint="$sms['api_key_set'] ? __('core.install.sms.api_key_saved') : null">
                    <x-ui.input type="password" wire:model="smsApiKey" autocomplete="off" :required="! $sms['api_key_set']" />
                </x-ui.field>
                <x-ui.field id="smsSenderId" :label="__('core.install.sms.sender_id')" :hint="__('core.install.sms.sender_id_hint')">
                    <x-ui.input wire:model="smsSenderId" required maxlength="11" autocomplete="off" />
                </x-ui.field>
                <x-ui.field id="smsBaseUrl" :label="__('core.install.sms.base_url')" :hint="__('core.install.sms.base_url_hint')">
                    <x-ui.input type="url" wire:model="smsBaseUrl" required autocomplete="off" />
                </x-ui.field>
            @endif
            <x-ui.button type="submit">{{ __('core.install.sms.save') }}</x-ui.button>
        </form>
        @if ($sms['provider'] === 'termii' && $sms['api_key_set'] && $smsProvider === 'termii')
            @if ($smsState === 'saved')
                <x-ui.banner variant="info">
                    <p>{{ __('core.install.sms.saved') }}</p>
                </x-ui.banner>
            @endif
            <form wire:submit="sendSmsTest" class="stack">
                <x-ui.field id="smsTestPhone" :label="__('core.install.sms.test_phone')">
                    <x-ui.input type="tel" wire:model="smsTestPhone" required autocomplete="tel" inputmode="tel" />
                </x-ui.field>
                <x-ui.button type="submit" variant="outline">{{ __('core.install.sms.send') }}</x-ui.button>
            </form>
        @endif
        @if ($smsState === 'sent' && $smsSentTo !== null)
            <x-ui.banner variant="info">
                <p>{{ __('core.install.sms.sent', ['phone' => $smsSentTo]) }}</p>
            </x-ui.banner>
            <x-ui.button wire:click="confirmSms(true)">{{ __('core.install.sms.yes') }}</x-ui.button>
        @endif
        <div class="stack s-sm">
            <p class="small muted">{{ __('core.install.sms.later') }}</p>
            <x-ui.button variant="ghost" wire:click="confirmSms(false)">{{ __('core.install.sms.skip') }}</x-ui.button>
            <x-ui.button variant="ghost" wire:click="back">{{ __('core.install.back') }}</x-ui.button>
        </div>
    @elseif ($step === 'finish' && $summary !== null)
        <p class="muted">{{ __('core.install.finish.intro') }}</p>
        <x-ui.key-value :items="[
            __('core.install.finish.owner') => $summary['owner'].' ('.$summary['email'].')',
            __('core.install.finish.name') => $summary['name'],
            __('core.install.finish.mail') => $summary['mail'],
        ]" />
        <p>{{ __('core.install.finish.next') }}</p>
        <div class="stack s-sm">
            <x-ui.button wire:click="finish">{{ __('core.install.finish.submit') }}</x-ui.button>
            <x-ui.button variant="ghost" wire:click="back">{{ __('core.install.back') }}</x-ui.button>
        </div>
    @endif
</div>
