@extends('layouts.auth')

@section('title', __('identity.invitation.title'))
@section('help', 'identity.invitation.accept')

@section('content')
    <div class="stack s-sm">
        <h1 class="h1" tabindex="-1">{{ __('identity.invitation.heading', ['brand' => brand('name')]) }}</h1>
        <p class="muted">{{ __('identity.invitation.intro', ['name' => $user->name]) }}</p>
    </div>

    @if ($errors->any())
        <x-ui.error-summary :errors="$errors" :title="__('identity.invitation.error_summary')" />
    @endif

    <form method="post" action="{{ $action }}" class="stack">
        @csrf
        <x-ui.field id="email" :label="__('identity.invitation.email')">
            <x-ui.input type="email" :value="$user->email" readonly autocomplete="username" name="" />
        </x-ui.field>
        <x-ui.field id="password" :label="__('identity.invitation.password')" :hint="__('identity.invitation.password_hint')">
            <x-ui.input type="password" required autocomplete="new-password" />
        </x-ui.field>
        <x-ui.field id="password_confirmation" :label="__('identity.invitation.password_confirmation')">
            <x-ui.input type="password" required autocomplete="new-password" />
        </x-ui.field>
        <x-ui.button type="submit">{{ __('identity.invitation.submit') }}</x-ui.button>
    </form>
@endsection
