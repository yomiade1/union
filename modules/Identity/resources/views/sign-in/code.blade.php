@extends('layouts.flow')

{{-- Prototype "Enter the code" (docs/design/passbook-prototype.html, SCREENS.code). Works without JavaScript; the countdown is an extra. --}}
@section('title', __('identity.code.title'))
@section('help', \Modules\Identity\Http\Controllers\SignIn\CodeController::HELP_KEY)

@section('flow-head')
    <x-ui.icon-button icon="chev-l" :href="route('identity.sign_in')" :label="__('core.ui.top_bar.back')" />
    <x-ui.stepper :current="1" :total="3" />
@endsection

@section('content')
    @if ($errors->any())
        <x-ui.error-summary :errors="$errors" />
    @endif
    <div class="stack s-sm">
        <h1 class="h1" tabindex="-1">{{ __('identity.code.title') }}</h1>
        <p class="lead">{{ __('identity.code.sent_to', ['phone' => phone_display($phone->e164())]) }} <a class="link" href="{{ route('identity.sign_in') }}">{{ __('identity.code.change') }}</a></p>
    </div>
    <form method="post" action="{{ route('identity.sign_in.code.store') }}" id="code-form" novalidate>
        @csrf
        <x-ui.field id="code" :label="__('identity.code.label', ['length' => $length])" :error="$errors->first('code') ?: null">
            <x-ui.code-input :length="$length" required />
        </x-ui.field>
    </form>
    <div class="stack s-sm">
        @if ($resendAt !== null && $resendAt->isFuture())
            @php($left = (int) max(0, now()->diffInSeconds($resendAt)))
            <p class="muted" x-data="countdown" data-until="{{ $resendAt->toIso8601String() }}" data-template="{{ __('identity.code.resend_in', ['time' => ':time']) }}" x-text="text">{{ __('identity.code.resend_in', ['time' => intdiv($left, 60).':'.str_pad((string) ($left % 60), 2, '0', STR_PAD_LEFT)]) }}</p>
        @endif
        <form method="post" action="{{ route('identity.sign_in.code.resend') }}">
            @csrf
            <button type="submit" class="link linkrow">{{ __('identity.code.resend') }}</button>
        </form>
        @if ($whatsApp)
            <form method="post" action="{{ route('identity.sign_in.code.whatsapp') }}">
                @csrf
                <button type="submit" class="link linkrow">{{ __('identity.code.by_whatsapp') }}</button>
            </form>
        @endif
    </div>
    <x-ui.banner variant="info">{{ __('identity.code.never_call') }}</x-ui.banner>
@endsection

@section('footer')
    <x-ui.button type="submit" form="code-form">{{ __('identity.code.button') }}</x-ui.button>
@endsection
