@extends('layouts.flow')

{{-- App PIN (DESIGN.md §11). No prototype screen: the layout of "Enter the code" (flow layout, numeric fields, banner). --}}
@section('title', __('identity.pin.title'))
@section('help', \Modules\Identity\Http\Controllers\AppPinController::HELP_KEY)

@section('flow-head')
    <x-ui.icon-button icon="chev-l" :href="route('identity.security')" :label="__('core.ui.top_bar.back')" />
@endsection

@section('content')
    @if ($errors->any())
        <x-ui.error-summary :errors="$errors" />
    @endif
    <div class="stack s-sm">
        <h1 class="h1" tabindex="-1">{{ __('identity.pin.title') }}</h1>
        <p class="lead">{{ __('identity.pin.body') }}</p>
    </div>
    <form method="post" action="{{ route('identity.pin.update') }}" id="pin-form" class="stack s-lg" novalidate>
        @csrf
        @if ($hasPin)
            <x-ui.field id="current" :label="__('identity.pin.current')" :error="$errors->first('current') ?: null">
                <x-ui.input type="password" inputmode="numeric" autocomplete="off" maxlength="6" required />
            </x-ui.field>
        @endif
        <x-ui.field id="pin" :label="__('identity.pin.new')" :error="$errors->first('pin') ?: null">
            <x-ui.input type="password" inputmode="numeric" autocomplete="off" maxlength="6" required />
        </x-ui.field>
        <x-ui.field id="confirm" :label="__('identity.pin.confirm')" :error="$errors->first('confirm') ?: null">
            <x-ui.input type="password" inputmode="numeric" autocomplete="off" maxlength="6" required />
        </x-ui.field>
    </form>
    <x-ui.banner variant="info">{{ __('identity.pin.never_share') }}</x-ui.banner>
    @if ($hasPin)
        <form method="post" action="{{ route('identity.pin.destroy') }}" class="stack s-md" novalidate>
            @csrf
            <h2 class="h3">{{ __('identity.pin.turn_off') }}</h2>
            <x-ui.field id="off_current" :label="__('identity.pin.current')" :hint="__('identity.pin.turn_off_body')" :error="$errors->first('off_current') ?: null">
                <x-ui.input type="password" inputmode="numeric" autocomplete="off" maxlength="6" required />
            </x-ui.field>
            <x-ui.button type="submit" variant="outline">{{ __('identity.pin.turn_off') }}</x-ui.button>
        </form>
    @endif
@endsection

@section('footer')
    <x-ui.button type="submit" form="pin-form">{{ __('identity.pin.save') }}</x-ui.button>
@endsection
