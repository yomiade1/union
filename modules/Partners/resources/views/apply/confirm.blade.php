@extends('layouts.auth')

{{-- "Check your email and phone" (S4.06, PTR-01): two code forms like the sign-in code screen. Works without JavaScript. --}}
@section('title', __('partners.confirm.title'))
@section('help', \Modules\Partners\Http\Controllers\Apply\ConfirmController::HELP_KEY)

@section('content')
    @php
        $emailError = $errors->first('email_code') ?: ($sendErrors['email_code'] ?? null);
        $phoneError = $errors->first('phone_code') ?: ($sendErrors['phone_code'] ?? null);
    @endphp
    @if ($emailError !== null || $phoneError !== null)
        <x-ui.error-summary :errors="array_filter(['email_code' => $emailError, 'phone_code' => $phoneError])" />
    @endif
    <div class="stack s-sm">
        <h1 class="h1" tabindex="-1">{{ __('partners.confirm.title') }}</h1>
        <p class="lead">{{ __('partners.confirm.lead') }}</p>
    </div>
    @if (session('status'))
        <x-ui.banner variant="info">{{ session('status') }}</x-ui.banner>
    @endif

    <section class="stack s-md" aria-labelledby="confirm-email-title">
        <h2 class="h3" id="confirm-email-title">{{ __('partners.confirm.email_title') }}</h2>
        @if ($emailConfirmed)
            <x-ui.banner variant="success">{{ __('partners.confirm.email_done') }}</x-ui.banner>
        @else
            <p>{{ __('partners.confirm.email_sent', ['email' => $maskedEmail, 'length' => $length]) }}</p>
            <form method="post" action="{{ route('partners.confirm.email') }}" class="stack s-md" novalidate>
                @csrf
                <x-ui.field id="email_code" name="code" :label="__('partners.confirm.code_label', ['length' => $length])" :error="$emailError">
                    <x-ui.code-input :length="$length" required />
                </x-ui.field>
                <x-ui.button type="submit">{{ __('partners.confirm.email_button') }}</x-ui.button>
            </form>
            <form method="post" action="{{ route('partners.confirm.email.send') }}">
                @csrf
                <button type="submit" class="link linkrow">{{ __('partners.confirm.resend') }}</button>
            </form>
        @endif
    </section>

    @if ($phonePartner !== null)
        <section class="stack s-md" aria-labelledby="confirm-phone-title">
            <h2 class="h3" id="confirm-phone-title">{{ __('partners.confirm.phone_title') }}</h2>
            @if ($phoneConfirmed)
                <x-ui.banner variant="success">{{ __('partners.confirm.phone_done') }}</x-ui.banner>
            @else
                <p>{{ __('partners.confirm.phone_sent', ['phone' => $maskedPhone, 'length' => $length]) }}</p>
                <form method="post" action="{{ route('partners.confirm.phone') }}" class="stack s-md" novalidate>
                    @csrf
                    <x-ui.field id="phone_code" name="code" :label="__('partners.confirm.code_label', ['length' => $length])" :error="$phoneError">
                        <x-ui.code-input :length="$length" required />
                    </x-ui.field>
                    <x-ui.button type="submit">{{ __('partners.confirm.phone_button') }}</x-ui.button>
                </form>
                <form method="post" action="{{ route('partners.confirm.phone.send') }}">
                    @csrf
                    <button type="submit" class="link linkrow">{{ __('partners.confirm.resend') }}</button>
                </form>
            @endif
        </section>
    @endif

    <x-ui.banner variant="info">{{ __('identity.code.never_call') }}</x-ui.banner>
@endsection
