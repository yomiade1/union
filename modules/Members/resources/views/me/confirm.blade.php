@extends('layouts.flow')

{{-- "Check it's you" (S3.20): a text-message code before downloads and data requests. Same code screen pattern as sign-in (SCREENS.code). --}}
@section('title', __('members.confirm.title'))
@section('help', \Modules\Members\Http\Controllers\ConfirmController::HELP_KEY)

@section('flow-head')
    <x-ui.icon-button icon="chev-l" :href="url('/app/me/data')" :label="__('core.ui.top_bar.back')" />
@endsection

@section('content')
    @if ($errors->any())
        <x-ui.error-summary :errors="$errors" />
    @endif
    <div class="stack s-sm">
        <h1 class="h1" tabindex="-1">{{ __('members.confirm.title') }}</h1>
        <p class="lead">{{ __('members.confirm.body', ['phone' => $phone !== null ? phone_display($phone) : '']) }}</p>
    </div>
    @if ($sent)
        <form method="post" action="{{ route('members.confirm.check') }}" id="code-form" novalidate>
            @csrf
            <input type="hidden" name="back" value="{{ $back }}">
            <x-ui.field id="code" :label="__('members.confirm.label', ['length' => $length])" :error="$errors->first('code') ?: null">
                <x-ui.code-input :length="$length" required />
            </x-ui.field>
        </form>
    @endif
    <form method="post" action="{{ route('members.confirm.send') }}" id="send-form">
        @csrf
        <input type="hidden" name="back" value="{{ $back }}">
        @if ($sent)
            <button type="submit" class="link linkrow">{{ __('members.confirm.resend') }}</button>
        @endif
    </form>
    <x-ui.banner variant="info">{{ __('identity.code.never_call') }}</x-ui.banner>
@endsection

@section('footer')
    @if ($sent)
        <x-ui.button type="submit" form="code-form">{{ __('members.confirm.button') }}</x-ui.button>
    @else
        <x-ui.button type="submit" form="send-form">{{ __('members.confirm.send') }}</x-ui.button>
    @endif
@endsection
