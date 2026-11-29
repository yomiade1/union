@extends('layouts.flow')

{{-- App PIN prompt (DESIGN.md §11). No prototype screen: the layout of "Enter the code" (flow layout, one numeric field, banner). --}}
@section('title', __('identity.unlock.title'))
@section('help', \Modules\Identity\Http\Controllers\UnlockController::HELP_KEY)

@section('content')
    @if ($errors->any())
        <x-ui.error-summary :errors="$errors" />
    @endif
    <div class="stack s-sm">
        <h1 class="h1" tabindex="-1">{{ __('identity.unlock.title') }}</h1>
    </div>
    @if ($locked !== null && ! $errors->has('pin'))
        <x-ui.banner variant="warning">{{ $locked }}</x-ui.banner>
    @endif
    <form method="post" action="{{ route('identity.unlock.store') }}" id="unlock-form" novalidate>
        @csrf
        <x-ui.field id="pin" :label="__('identity.unlock.label')" :error="$errors->first('pin') ?: null">
            <x-ui.input type="password" inputmode="numeric" autocomplete="off" maxlength="6" required autofocus />
        </x-ui.field>
    </form>
    <form method="post" action="{{ route('identity.unlock.forgot') }}">
        @csrf
        <button type="submit" class="link linkrow">{{ __('identity.unlock.forgot') }}</button>
    </form>
    <x-ui.banner variant="info">{{ __('identity.pin.never_share') }}</x-ui.banner>
@endsection

@section('footer')
    <x-ui.button type="submit" form="unlock-form">{{ __('identity.unlock.button') }}</x-ui.button>
@endsection
